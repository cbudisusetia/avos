<?php

namespace App\Services;

use App\Mail\ReminderMail;
use App\Models\Invoice;
use App\Models\PurchaseOrderLine;
use App\Models\ReminderLog;
use App\Models\ServiceVisit;
use App\Models\Setting;
use App\Models\StockUnit;
use App\Models\SupplierInvoice;
use App\Models\TaxWithholding;
use App\Models\User;
use App\Services\Messaging\WhatsAppDriver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Daily reminders (run from cron via "php artisan avos:reminders").
 * Each item is sent once per stage and recipient (reminder_logs). Each
 * person gets one email, and one WhatsApp summary, per day.
 */
class ReminderService
{
    public function __construct(private WhatsAppDriver $whatsapp) {}

    /** @return array{items:int, emails:int, whatsapp:int} */
    public function run(?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $perUser = [];
        foreach ($this->collect($today) as $item) {
            foreach ($item['to'] as $user) {
                $perUser[$user->id]['user'] = $user;
                $perUser[$user->id]['items'][] = $item;
            }
        }

        $emails = $wa = $count = 0;
        $emailOn = (bool) Setting::get('reminders_email_enabled', true);
        $waOn = (bool) Setting::get('reminders_whatsapp_enabled', false);
        foreach ($perUser as $row) {
            /** @var User $user */
            $user = $row['user'];
            $fresh = array_values(array_filter($row['items'], fn ($it) => $this->firstTime($it, 'email', $user)));
            if (! $fresh) {
                continue;
            }
            $count += count($fresh);
            usort($fresh, fn ($a, $b) => $b['urgent'] <=> $a['urgent']);
            if ($emailOn && $user->notify_email && $user->email) {
                try {
                    app()->setLocale($user->locale ?: config('app.locale'));
                    Mail::to($user->email)->send(new ReminderMail($user->name, $fresh));
                    $emails++;
                } catch (\Throwable $e) {
                    Log::error('Reminder email failed', ['user' => $user->id, 'error' => $e->getMessage()]);
                }
            }
            foreach ($fresh as $it) {
                $this->log($it, 'email', $user);
            }
            if ($waOn && $user->notify_whatsapp && $user->whatsapp && $this->firstTime(['type' => 'daily_digest', 'model' => $user, 'stage' => $today->toDateString()], 'whatsapp', $user)) {
                $first = $fresh[0];
                $ok = $this->whatsapp->sendTemplate($user->whatsapp, Setting::get('whatsapp_template_digest', 'avos_daily_reminder'), [
                    $user->name, count($fresh), \Illuminate\Support\Str::limit($first['label'].': '.$first['title'], 120), route('dashboard'),
                ]);
                if ($ok) {
                    $this->log(['type' => 'daily_digest', 'model' => $user, 'stage' => $today->toDateString()], 'whatsapp', $user);
                    $wa++;
                }
            }
        }
        app()->setLocale(config('app.locale'));

        return ['items' => $count, 'emails' => $emails, 'whatsapp' => $wa];
    }

    /** Everything due today, as items with their recipients. */
    public function collect(Carbon $today): Collection
    {
        $items = collect();
        $ops = User::active()->withRole('operations')->get();
        $supers = User::active()->withRole('superuser')->get();
        $opsOrSupers = $ops->isNotEmpty() ? $ops : $supers;

        // Customer invoices: 3 days before, on the due date, then 7/14/30 days overdue.
        foreach (Invoice::with(['customer', 'sales'])->where('type', 'invoice')->whereIn('status', ['issued', 'partial'])->whereDate('due_date', '<=', $today->copy()->addDays(3))->get() as $inv) {
            $days = (int) $inv->due_date->diffInDays($today, false); // >0 overdue
            $stage = match (true) { $days === -3 => 'd-3', $days === 0 => 'd0', $days >= 30 => 'd+30', $days >= 14 => 'd+14', $days >= 7 => 'd+7', default => null };
            if (! $stage) {
                continue;
            }
            $to = $opsOrSupers->concat(array_filter([$inv->sales]))->concat($days >= 14 ? $supers : collect())->unique('id');
            $items->push($this->item('invoice_due', $inv, $stage, $to, $days > 0 ? __('Overdue :n d', ['n' => $days]) : ($days === 0 ? __('Due today') : __('Due in 3 days')),
                $inv->number.' · '.$inv->customer->name, __('Balance :amt, due :date', ['amt' => idr($inv->balance()), 'date' => $inv->due_date->format('d M Y')]), route('invoices.show', $inv), $days > 0));
        }

        // Supplier invoices: 7 and 3 days before, on the due date, and 7 days late.
        foreach (SupplierInvoice::with('supplier')->whereIn('status', ['unpaid', 'partial'])->whereDate('due_date', '<=', $today->copy()->addDays(7))->get() as $si) {
            $days = (int) $si->due_date->diffInDays($today, false);
            $stage = match ($days) { -7 => 'd-7', -3 => 'd-3', 0 => 'd0', 7 => 'd+7', default => null };
            if (! $stage) {
                continue;
            }
            $items->push($this->item('supplier_due', $si, $stage, $opsOrSupers->concat($days > 0 ? $supers : collect())->unique('id'), $days > 0 ? __('Supplier late :n d', ['n' => $days]) : __('Pay supplier'),
                $si->number.' · '.$si->supplier->name, __('Balance :amt, due :date', ['amt' => idr((float) $si->total - (float) $si->dp_deducted - (float) $si->paid_amount), 'date' => $si->due_date->format('d M Y')]), route('supplier-invoices.index'), $days > 0));
        }

        // ETA of indent items: N days before and the day after (not yet received).
        $before = (int) Setting::get('eta_reminder_days_before', 3);
        foreach (PurchaseOrderLine::with(['purchaseOrder.supplier', 'product'])->whereNotNull('eta')->whereColumn('qty_received', '<', 'qty')
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['approved', 'sent', 'partial']))->get() as $line) {
            $days = (int) $line->eta->diffInDays($today, false);
            $stage = $days === -$before ? 'd-'.$before : ($days === 1 ? 'd+1' : null);
            if (! $stage) {
                continue;
            }
            $sales = $line->sales_order_line_id ? optional(\App\Models\SalesOrderLine::find($line->sales_order_line_id)?->salesOrder)->sales : null;
            $items->push($this->item('eta', $line, $stage, $opsOrSupers->concat(array_filter([$sales]))->unique('id'), $days > 0 ? __('ETA passed') : __('ETA in :n days', ['n' => $before]),
                ($line->product?->part_no ?? $line->description).' · '.($line->purchaseOrder->number ?? '#'.$line->purchase_order_id),
                $line->purchaseOrder->supplier->name.' · ETA '.$line->eta->format('d M Y'), route('purchase-orders.show', $line->purchase_order_id), $days > 0));
        }

        // Warranty ending in 60 and 30 days: renewal chance for sales.
        foreach (StockUnit::with(['product', 'customer.sales', 'project'])->where('status', 'delivered')->whereNotNull('warranty_end')
            ->whereDate('warranty_end', '>=', $today)->whereDate('warranty_end', '<=', $today->copy()->addDays(60))->get() as $unit) {
            $days = (int) $today->diffInDays($unit->warranty_end, false);
            $stage = match ($days) { 60 => 'd-60', 30 => 'd-30', default => null };
            if (! $stage) {
                continue;
            }
            $to = collect(array_filter([$unit->customer?->sales]))->whenEmpty(fn () => $supers);
            $items->push($this->item('warranty_end', $unit, $stage, $to, __('Warranty ends in :n d', ['n' => $days]),
                $unit->product->part_no.' SN '.$unit->serial_no.' · '.$unit->customer?->name, ($unit->project?->code ? $unit->project->code.' · ' : '').__('Ends :date', ['date' => $unit->warranty_end->format('d M Y')]), null, false));
        }

        // Preventive visits a week ahead and on the day.
        foreach (ServiceVisit::with('contract.customer', 'contract.project.pm')->where('status', 'scheduled')->whereDate('scheduled_date', '>=', $today)->whereDate('scheduled_date', '<=', $today->copy()->addDays(7))->get() as $v) {
            $days = (int) $today->diffInDays($v->scheduled_date, false);
            $stage = match ($days) { 7 => 'd-7', 0 => 'd0', default => null };
            if (! $stage) {
                continue;
            }
            $to = collect(array_filter([$v->contract->project?->pm, $v->contract->sales_user_id ? User::find($v->contract->sales_user_id) : null]))->concat($opsOrSupers)->unique('id');
            $items->push($this->item('service_visit', $v, $stage, $to, $days === 0 ? __('Visit today') : __('Visit in 7 days'),
                $v->contract->name.' · '.$v->contract->customer->name, $v->scheduled_date->format('d M Y'), route('service.show', $v->contract), false));
        }

        // Bukti potong still missing 30 days after the invoice.
        foreach (TaxWithholding::with('invoice.customer')->where('status', 'awaiting')->whereHas('invoice', fn ($q) => $q->whereNotIn('status', ['cancelled'])->whereDate('date', '<=', $today->copy()->subDays(30)))->get() as $w) {
            $items->push($this->item('bukti_potong', $w, 'month-'.$today->format('Y-m'), $opsOrSupers, __('Bukti potong missing'),
                $w->invoice->number.' · '.$w->invoice->customer->name, strtoupper($w->tax_type).' '.idr($w->amount), route('invoices.show', $w->invoice), false));
        }

        // Demo loans: 2 days before the return date, the day after, then every Monday while still out.
        $wh = User::active()->withRole('warehouse')->get();
        foreach (\App\Models\DemoLoan::with('sales')->whereIn('status', ['out', 'partially_returned'])->whereDate('planned_return_date', '<=', $today->copy()->addDays(2))->get() as $loan) {
            $days = (int) $loan->planned_return_date->diffInDays($today, false); // >0 late
            $stage = match (true) { $days === -2 => 'd-2', $days === 1 => 'd+1', $days > 1 && $today->isMonday() => 'week-'.$today->format('o-W'), default => null };
            if (! $stage) {
                continue;
            }
            $items->push($this->item('demo_return', $loan, $stage, collect(array_filter([$loan->sales]))->concat($wh)->whenEmpty(fn () => $opsOrSupers)->unique('id'),
                $days > 0 ? __('Demo late :n d', ['n' => $days]) : __('Demo back in 2 days'),
                $loan->number.' · '.($loan->borrower_company ?: $loan->borrower_name), __('Return by :date', ['date' => $loan->planned_return_date->format('d M Y')]), route('demo.show', $loan), $days > 0));
        }

        // Goods to replace (used spare/backup/borrowed units): every Monday until settled.
        if ($today->isMonday()) {
            $wh = User::active()->withRole('warehouse')->get();
            foreach (\App\Models\StockDebt::open()->with('product')->get() as $d) {
                $items->push($this->item('stock_debt', $d, 'week-'.$today->format('o-W'), $opsOrSupers->concat($wh)->unique('id'), __('Must be replaced'),
                    $d->product->part_no.' · '.$d->product->name, __('Qty :n', ['n' => +$d->qty]).($d->note ? ' · '.$d->note : ''), route('stock.index').'#replace', false));
            }
        }

        return $items;
    }

    private function item(string $type, Model $model, string $stage, Collection $to, string $label, string $title, string $detail, ?string $url, bool $urgent): array
    {
        return compact('type', 'model', 'stage', 'to', 'label', 'title', 'detail', 'url', 'urgent');
    }

    private function firstTime(array $it, string $channel, User $user): bool
    {
        return ! ReminderLog::where(['type' => $it['type'], 'remindable_type' => $it['model']->getMorphClass(), 'remindable_id' => $it['model']->getKey(),
            'stage' => $it['stage'], 'channel' => $channel, 'recipient' => (string) $user->id])->exists();
    }

    private function log(array $it, string $channel, User $user): void
    {
        ReminderLog::firstOrCreate(['type' => $it['type'], 'remindable_type' => $it['model']->getMorphClass(), 'remindable_id' => $it['model']->getKey(),
            'stage' => $it['stage'], 'channel' => $channel, 'recipient' => (string) $user->id]);
    }
}
