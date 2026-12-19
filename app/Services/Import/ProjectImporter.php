<?php

namespace App\Services\Import;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Running projects from "AVT Project Costing 3.5" files: one project, one customer PO per site group
 * (e.g. "STM-SO26-018 - SUMBAWA"), lines with estimated cost, overheads as cost lines, and existing
 * invoices named in the file linked to the project.
 */
class ProjectImporter
{
    use Concerns\MatchesCustomers;

    public const STATUSES = ['active', 'implementation', 'bast_signed', 'closed'];

    public function __construct(private ProjectCostingParser $parser, private SalesService $sales) {}

    public function stage(array $files, User $user, string $source = 'upload'): ImportBatch
    {
        $batch = ImportBatch::create(['kind' => 'project', 'source' => $source, 'created_by' => $user->id]);
        $seen = [];
        foreach ($files as $path => $name) {
            $hash = hash_file('sha256', $path);
            try {
                $d = $this->parser->parse($path, $name);
                $reason = match (true) {
                    isset($d['error']) => 'unreadable',
                    isset($seen[$hash]) => 'duplicate_file',
                    Project::where('import_file', $name)->exists() => 'exists',
                    default => null,
                };
                $seen[$hash] = true;
                $batch->rows()->create([
                    'file_name' => $name, 'file_hash' => $hash, 'number' => Str::limit($d['account'] ?? '', 40, '') ?: null,
                    'date' => $d['po_date'] ?? null, 'supplier_name' => Str::limit($d['customer'] ?? '', 250, '') ?: null,
                    'total' => $d['sell_total'] ?? null, 'warnings' => $d['warnings'] ?? [], 'data' => $d + ['options' => $this->defaults($d)],
                    'status' => $reason ? ($reason === 'unreadable' ? 'error' : 'skipped') : 'pending', 'reason' => $reason,
                ]);
            } catch (\Throwable $e) {
                $batch->rows()->create(['file_name' => $name, 'file_hash' => $hash, 'status' => 'error', 'reason' => 'unreadable',
                    'warnings' => [Str::limit($e->getMessage(), 250)]]);
            }
        }

        return $batch;
    }

    /** Settings a person can change on the review page before importing. */
    public function defaults(array $d): array
    {
        $groups = [];
        foreach ($d['groups'] ?: [''] as $g) {
            $po = trim(preg_split('/\s+-\s+/', $g)[0] ?? '');
            $groups[$g] = ['customer' => '', 'po_no' => $po ?: 'COSTING-'.Str::upper(Str::substr(md5($d['file']), 0, 6)), 'po_date' => $d['po_date'] ?? null];
        }
        $t = $d['terms_parsed'] ?? ['dp_pct' => 0, 'trigger' => 'do', 'days' => 0];

        return [
            'name' => Str::limit(trim($d['account'] ?? ''), 250, ''),
            'customer' => $d['customer'] ?? '', 'end_user' => $d['end_user'] ?? '',
            'status' => ! empty($d['invoice_numbers']) && ! empty($d['bast_date']) ? 'bast_signed' : 'active',
            'bast_date' => $d['bast_date'] ?? null,
            'dp_pct' => $t['dp_pct'], 'trigger' => $t['trigger'], 'days' => $t['days'],
            'groups' => $groups,
        ];
    }

    public function saveOptions(ImportRow $row, array $o): void
    {
        $data = $row->data;
        $data['options'] = array_replace_recursive($data['options'] ?? [], $o);
        $row->update(['data' => $data]);
    }

    public function confirm(ImportRow $row, User $user): Project
    {
        if ($row->status === 'imported') {
            throw ValidationException::withMessages(['row' => __('Already imported.')]);
        }
        $d = $row->data;
        $o = $d['options'] ?? $this->defaults($d);
        if (! in_array($o['status'], self::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => __('Invalid status.')]);
        }

        return DB::transaction(function () use ($row, $d, $o, $user) {
            $customer = $this->findOrCreateCustomer($o['customer'] ?: ($d['customer'] ?? ''), [], 'project import');
            $endUser = trim((string) ($o['end_user'] ?? '')) !== '' ? $this->findOrCreateCustomer($o['end_user'], [], 'project import') : null;
            if ($endUser && $customer->type === 'end_user') {
                $customer->update(['type' => 'reseller']);
            }
            $am = $this->user($d['am'] ?? null);
            $done = in_array($o['status'], ['bast_signed', 'closed'], true);
            $start = $o['groups'] ? collect($o['groups'])->pluck('po_date')->filter()->min() : null;
            $start ??= $d['po_date'] ?? $row->created_at->toDateString();

            $notes = collect([
                __('Imported from project costing file :f.', ['f' => $row->file_name]),
                ! empty($d['contact']) ? __('Contact').': '.$d['contact'] : null,
                ! empty($d['terms']) ? __('Payment terms').': '.$d['terms'] : null,
                ! empty($d['am']) && ! $am ? __('Account manager in file: :n (no AVOS user with that name yet).', ['n' => $d['am']]) : null,
                ! empty($d['commission_estimate']) ? __('Sales commission in file: :a', ['a' => number_format($d['commission_estimate'], 0, ',', '.')]) : null,
                ! empty($d['note']) ? $d['note'] : null,
            ])->filter()->implode("\n");

            $project = Project::create([
                'code' => app(\App\Services\DocumentNumber::class)->nextProjectCode(Carbon::parse($start)),
                'name' => $o['name'] ?: $customer->name, 'customer_id' => $customer->id, 'end_user_id' => $endUser?->id,
                'status' => $o['status'], 'est_start_date' => $start, 'est_do_date' => $d['do_date'] ?? null,
                'est_bast_date' => $d['bast_date'] ?? null, 'est_final_payment_date' => $d['final_date'] ?? null,
                'bast_date' => $done ? ($o['bast_date'] ?: ($d['bast_date'] ?? null)) : null,
                'actual_start_date' => $o['status'] !== 'active' ? $start : null,
                'support_pct' => 0, 'cost_of_money_pct_month' => 0, // the costing file's own overhead figures are used instead
                'notes' => $notes, 'import_file' => $row->file_name, 'created_by' => $user->id,
            ]);
            $project->accountManagers()->sync([($am ?? $user)->id => ['share_pct' => 100]]);

            $terms = $this->terms($o);
            $numbers = array_merge($d['invoice_numbers'] ?? [], self::invoiceList($o['extra_invoices'] ?? ''));
            $invoices = Invoice::where('type', 'invoice')->whereIn('number', $numbers)->get();
            $orders = collect();
            foreach ($o['groups'] as $g => $go) {
                $lines = array_values(array_filter($d['lines'], fn ($l) => (string) ($l['group'] ?? '') === (string) $g));
                if (! $lines) {
                    continue;
                }
                $gCustomer = trim((string) ($go['customer'] ?? '')) !== '' ? $this->findOrCreateCustomer($go['customer'], [], 'project import') : $customer;
                $built = $this->sales->buildLines(array_map(fn ($l) => [
                    'product_id' => $this->product($l)?->id, 'brand' => $l['brand'], 'part_no' => $l['part_no'],
                    'item_group' => $l['section'] === 'service' || SupplierPoParser::looksLikeService($l['description'].' '.$l['part_no']) ? 'service' : 'product',
                    'description' => $l['description'], 'qty' => $l['qty'], 'unit_price' => $l['unit_price'],
                    'unit_cost' => $l['unit_cost'], 'cost_basis' => 'costing',
                ], $lines));
                $totals = collect($this->sales->totals($built, 0))->except('cost_total')->all();
                $status = $done ? ($invoices->isNotEmpty() ? 'invoiced' : 'delivered') : 'open';
                $order = $project->salesOrders()->create([
                    'customer_po_no' => Str::limit($go['po_no'] ?: 'COSTING-'.$project->code, 100, ''),
                    'customer_po_date' => $go['po_date'] ?: $start, 'kind' => 'project', 'customer_id' => $gCustomer->id,
                    'end_user_id' => $endUser?->id, 'sales_user_id' => ($am ?? $user)->id, 'status' => $status,
                    'bill_to' => $gCustomer->billToSnapshot(), 'notes' => trim($g.' · '.__('Imported from project costing file :f.', ['f' => $row->file_name]), ' ·'),
                    'created_by' => $user->id,
                ] + $totals);
                foreach ($built as $l) {
                    $order->lines()->create(collect($l)->except(['unit_cost', 'cost_basis', 'availability'])->all() + [
                        'est_unit_cost' => $l['unit_cost'],
                        'qty_delivered' => $done ? $l['qty'] : 0,
                        'qty_invoiced' => $done && $invoices->isNotEmpty() ? $l['qty'] : 0,
                    ]);
                }
                $this->sales->saveTerms($order, $terms, $totals['total']);
                $orders->push($order);
            }

            foreach ($d['overheads'] ?? [] as $oh) {
                if ($oh['category'] === 'fee') {
                    $project->fees()->create(['recipient_name' => __('CB (from costing file)'), 'recipient_type' => 'end_user', 'amount' => $oh['estimate'], 'notes' => __('Fill in the recipient.')]);
                } else {
                    $project->costLines()->create(['category' => $oh['category'], 'description' => $oh['description'], 'estimate' => $oh['estimate'], 'created_by' => $user->id]);
                }
            }
            foreach ($invoices as $inv) {
                // The customer PO billed to the same customer as the invoice, else the first one.
                $order = $orders->firstWhere('customer_id', $inv->customer_id) ?? $orders->first();
                $inv->update(['project_id' => $project->id, 'sales_order_id' => $inv->sales_order_id ?? $order?->id]);
            }

            $data = $row->data;
            $data['project_id'] = $project->id;
            $data['linked_invoices'] = $invoices->pluck('number')->all();
            $row->update(['status' => 'imported', 'decided_by' => $user->id, 'data' => $data]);
            AuditLog::record('project_imported', $project, null, ['file' => $row->file_name], 'Project costing import');

            return $project;
        });
    }

    /** "20/INV-AVT/XII/2026, 21/INV-AVT/XII/2026" typed by the user. */
    public static function invoiceList(string $text): array
    {
        preg_match_all('#\d{1,3}/INV-AVT/[IVXLC]+/\d{4}(?:-[B-Z])?#i', $text, $m);

        return array_values(array_unique(array_map(fn ($n) => preg_replace_callback('#^(\d)/#', fn ($x) => '0'.$x[1].'/', strtoupper($n)), $m[0])));
    }

    /**
     * Take back a project import (wrong customer or terms) while nothing has happened on it yet:
     * no DO, BAST, supplier PO, stock, demo or other document. The file goes back to "to check".
     */
    public function undo(ImportRow $row, User $user): void
    {
        $project = Project::find($row->data['project_id'] ?? 0);
        if ($row->status !== 'imported' || ! $project) {
            throw ValidationException::withMessages(['row' => __('This project import cannot be undone.')]);
        }
        $linked = $row->data['linked_invoices'] ?? [];
        $own = ['sales_orders', 'invoices', 'project_sales', 'cost_lines', 'project_fees'];
        foreach (\Illuminate\Support\Facades\Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            if (! in_array($table, $own, true) && \Illuminate\Support\Facades\Schema::hasColumn($table, 'project_id') && DB::table($table)->where('project_id', $project->id)->exists()) {
                throw ValidationException::withMessages(['row' => __('The project already has other documents (:t); change it on the project page instead.', ['t' => $table])]);
            }
        }
        if (Invoice::where('project_id', $project->id)->whereNotIn('number', $linked)->exists()) {
            throw ValidationException::withMessages(['row' => __('The project already has other documents (:t); change it on the project page instead.', ['t' => 'invoices'])]);
        }

        DB::transaction(function () use ($row, $project, $user) {
            $orderIds = $project->salesOrders()->pluck('id');
            Invoice::where('project_id', $project->id)->update(['project_id' => null]);
            Invoice::whereIn('sales_order_id', $orderIds)->update(['sales_order_id' => null]);
            foreach ($project->salesOrders as $order) {
                $order->paymentTerms()->delete();
                $order->lines()->delete();
                $order->delete();
            }
            $project->costLines()->delete();
            $project->fees()->delete();
            $project->accountManagers()->detach();
            AuditLog::record('project_import_undone', $project, $project->toArray(), null, 'Project import undone: '.$row->file_name);
            $project->delete();
            $data = $row->data;
            unset($data['project_id'], $data['linked_invoices']);
            $row->update(['status' => 'pending', 'decided_by' => $user->id, 'data' => $data]);
        });
    }

    /** DP x% + balance, or one full payment, N days after DO or BAST. */
    private function terms(array $o): array
    {
        $trigger = $o['trigger'] === 'bast' ? 'bast' : 'do';
        $days = (int) ($o['days'] ?? 0);
        $after = $trigger === 'bast' ? 'BAST' : 'DO';
        $when = $days ? __(':d days after :t', ['d' => $days, 't' => $after]) : __('on :t', ['t' => $after]);
        $dp = (float) ($o['dp_pct'] ?? 0);
        if ($dp > 0 && $dp < 100) {
            return [
                ['label' => __('Down payment').' '.+$dp.'%', 'percent' => $dp, 'trigger' => 'order', 'offset_days' => 0, 'is_down_payment' => true],
                ['label' => __('Balance').' '.$when, 'percent' => 100 - $dp, 'trigger' => $trigger, 'offset_days' => $days, 'is_down_payment' => false],
            ];
        }

        return [['label' => __('Full payment').' '.$when, 'percent' => 100, 'trigger' => $trigger, 'offset_days' => $days, 'is_down_payment' => false]];
    }

    private function product(array $l): ?Product
    {
        return $l['part_no'] ? Product::findByPartNo($l['part_no']) : null;
    }

    private function user(?string $name): ?User
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return User::where('name', $name)->first()
            ?? User::where('name', 'like', $name.' %')->first()
            ?? User::where('username', Str::lower($name))->first();
    }
}
