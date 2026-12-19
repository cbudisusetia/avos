<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quotations (draft -> submitted -> approved -> sent -> won/lost, revisions) and
 * customer POs (sales orders: simple order or project).
 */
class SalesService
{
    public const TERM_TEMPLATES = [
        'full_before_delivery' => [['Full payment before delivery', 100, 'before_delivery', 0, false]],
        'full_on_do' => [['Full payment on DO', 100, 'do', 0, false]],
        'full_do_14' => [['Full payment 14 days after DO', 100, 'do', 14, false]],
        'indent_dp' => [['Down payment', 50, 'order', 0, true], ['Balance before delivery', 50, 'before_delivery', 0, false]],
        'indent_dp_do14' => [['Down payment', 30, 'order', 0, true], ['Balance 14 days after DO', 70, 'do', 14, false]],
        'project_bast' => [['Down payment', 30, 'order', 0, true], ['On delivery', 60, 'do', 14, false], ['After BAST', 10, 'bast', 14, false]],
    ];

    public function __construct(private DocumentNumber $numbers) {}

    /** Normalise lines and compute totals. Each line: product_id?, item_group, category_code?, brand, part_no, description, qty, uom, unit_price, discount_amount, unit_cost, cost_basis, availability. */
    public function buildLines(array $lines): array
    {
        $out = [];
        foreach (array_values($lines) as $i => $l) {
            $product = ! empty($l['product_id']) ? Product::find($l['product_id']) : (! empty($l['part_no']) ? Product::findByPartNo($l['part_no']) : null);
            $group = $l['item_group'] ?? $product?->item_group ?? 'product';
            $qty = (float) $l['qty'];
            $price = (float) $l['unit_price'];
            $disc = (float) ($l['discount_amount'] ?? 0);
            $cost = isset($l['unit_cost']) && $l['unit_cost'] !== '' ? (float) $l['unit_cost'] : null;
            $basis = $l['cost_basis'] ?? null;
            if ($cost === null && $product) {
                $stats = $product->costStats();
                $cost = $stats['avg'];
                $basis = $stats['basis'];
            }
            $out[] = [
                'sort' => $i,
                'product_id' => $product?->id,
                'item_group' => $group,
                'category_code' => $l['category_code'] ?? $product?->category?->code,
                'brand' => ($l['brand'] ?? null) ?: $product?->brand?->name,
                'part_no' => ($l['part_no'] ?? null) ?: $product?->part_no,
                'description' => ($l['description'] ?? null) ?: ($product?->name ?? ''),
                'qty' => $qty,
                'uom' => ($l['uom'] ?? null) ?: ($product?->uom ?? 'Unit'),
                'unit_price' => $price,
                'discount_amount' => $disc,
                'line_total' => round($qty * $price - $disc, 2),
                'unit_cost' => $cost,
                'cost_basis' => $cost === null ? null : ($basis ?? 'manual'),
                'availability' => $l['availability'] ?? null,
                'pph23_applicable' => $group === 'service' || (bool) $product?->pph23_applicable,
            ];
        }

        return $out;
    }

    public function totals(array $lines, float $discount): array
    {
        $prod = $serv = $cost = 0.0;
        foreach ($lines as $l) {
            $l['item_group'] === 'service' ? $serv += $l['line_total'] : $prod += $l['line_total'];
            $cost += (float) ($l['unit_cost'] ?? 0) * (float) $l['qty'];
        }
        $dpp = round($prod + $serv - $discount, 2);
        $ppn = round($dpp * (float) Setting::get('ppn_rate', 11) / 100, 2);

        return [
            'subtotal_product' => round($prod, 2), 'subtotal_service' => round($serv, 2), 'discount_amount' => $discount,
            'dpp' => $dpp, 'ppn' => $ppn, 'total' => $dpp + $ppn, 'cost_total' => round($cost, 2),
        ];
    }

    public function saveQuotation(Quotation $q, array $header, array $lines, array $terms, User $user): Quotation
    {
        if ($q->exists && ! in_array($q->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => __('Only draft quotations can be edited. Make a revision instead.')]);
        }

        return DB::transaction(function () use ($q, $header, $lines, $terms, $user) {
            $built = $this->buildLines($lines);
            $totals = $this->totals($built, (float) ($header['discount_amount'] ?? 0));
            $q->fill($header + $totals);
            $q->sales_user_id ??= $user->id;
            $q->status = 'draft';
            $q->save();
            $q->lines()->delete();
            foreach ($built as $l) {
                $q->lines()->create(collect($l)->except([])->all());
            }
            $this->saveTerms($q, $terms, $totals['total']);

            return $q->fresh(['lines', 'paymentTerms']);
        });
    }

    public function saveTerms(Model $owner, array $terms, float $total): void
    {
        $owner->paymentTerms()->delete();
        foreach (array_values($terms) as $i => $t) {
            if (empty($t['label'])) {
                continue;
            }
            $owner->paymentTerms()->create([
                'seq' => $i + 1,
                'label' => $t['label'],
                'percent' => $t['percent'] ?? null,
                'amount' => isset($t['percent']) && $t['percent'] !== '' ? round($total * (float) $t['percent'] / 100, 2) : ($t['amount'] ?? null),
                'trigger' => $t['trigger'],
                'offset_days' => (int) ($t['offset_days'] ?? 0),
                'fixed_date' => $t['fixed_date'] ?? null,
                'is_down_payment' => ! empty($t['is_down_payment']),
            ]);
        }
    }

    public static function templateTerms(string $key): array
    {
        return array_map(fn ($t) => ['label' => $t[0], 'percent' => $t[1], 'trigger' => $t[2], 'offset_days' => $t[3], 'is_down_payment' => $t[4]], self::TERM_TEMPLATES[$key] ?? []);
    }

    public function submitQuotation(Quotation $q, User $user): Quotation
    {
        if ($q->status !== 'draft') {
            throw ValidationException::withMessages(['status' => __('Only draft quotations can be submitted.')]);
        }
        if ($q->lines()->count() === 0) {
            throw ValidationException::withMessages(['lines' => __('Add at least one line.')]);
        }
        if ($user->isSuperuser()) {
            return $this->approveQuotation($q, $user, 'Approved by superuser on submit');
        }
        $q->update(['status' => 'submitted']);
        ApprovalRequest::create([
            'approvable_type' => $q->getMorphClass(), 'approvable_id' => $q->id, 'type' => 'quotation',
            'requested_by' => $user->id, 'reason' => __('Margin :pct%', ['pct' => $this->marginPct($q)]),
        ]);

        return $q;
    }

    public function marginPct(Quotation|SalesOrder $doc): float
    {
        $revenue = (float) $doc->subtotal_product + (float) $doc->subtotal_service - (float) $doc->discount_amount;
        $cost = $doc instanceof Quotation ? (float) $doc->cost_total : (float) $doc->lines->sum(fn ($l) => (float) $l->est_unit_cost * (float) $l->qty);

        return $revenue > 0 ? round(($revenue - $cost) / $revenue * 100, 1) : 0.0;
    }

    public function approveQuotation(Quotation $q, User $approver, ?string $note = null): Quotation
    {
        return DB::transaction(function () use ($q, $approver, $note) {
            if (! in_array($q->status, ['draft', 'submitted'], true)) {
                throw ValidationException::withMessages(['status' => __('This quotation is not waiting for approval.')]);
            }
            $q->update([
                'status' => 'approved', 'approved_by' => $approver->id, 'approved_at' => now(), 'approval_note' => $note,
                'number' => $q->number ?? $this->numbers->next('QUO', Carbon::parse($q->date)),
            ]);
            if ($q->parent_id) {
                Quotation::whereKey($q->parent_id)->update(['status' => 'superseded']);
            }
            $this->closeRequests($q, 'approved', $approver, $note);

            return $q;
        });
    }

    public function rejectQuotation(Quotation $q, User $approver, string $note): void
    {
        if ($q->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => __('This quotation is not waiting for approval.')]);
        }
        $q->update(['status' => 'rejected', 'approval_note' => $note]);
        $this->closeRequests($q, 'rejected', $approver, $note);
    }

    /** Revision of an approved/sent quotation: copy as a new draft with Rev.N, same number. */
    public function revise(Quotation $q, User $user): Quotation
    {
        if (! in_array($q->status, ['approved', 'sent', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => __('Only approved or sent quotations can be revised.')]);
        }

        return DB::transaction(function () use ($q, $user) {
            $root = $q->parent_id ? Quotation::find($q->parent_id) : $q;
            $rev = $q->replicate(['approved_by', 'approved_at', 'approval_note']);
            $rev->fill(['parent_id' => $root->id, 'revision' => Quotation::where('parent_id', $root->id)->max('revision') + 1, 'status' => 'draft', 'date' => now()->toDateString()]);
            $rev->revision = max($rev->revision, $q->revision + 1);
            $rev->save();
            foreach ($q->lines as $l) {
                $rev->lines()->create($l->replicate(['quotation_id'])->toArray());
            }
            foreach ($q->paymentTerms as $t) {
                $rev->paymentTerms()->create($t->replicate(['termable_id', 'termable_type'])->toArray());
            }
            AuditLog::record('revised', $rev, null, ['from' => $q->id]);

            return $rev;
        });
    }

    /**
     * Customer PO received: create the sales order (simple or project) from a quotation or from typed lines
     * (repeat order). Overdue invoices need a superuser override.
     */
    public function createOrder(array $header, ?Quotation $q, array $lines, array $terms, User $user): SalesOrder
    {
        $customer = Customer::findOrFail($header['customer_id']);
        if ($customer->overdueInvoices()->exists() && empty($header['overdue_override'])) {
            throw ValidationException::withMessages(['customer_id' => __('This customer has overdue invoices. A superuser must tick "override" to continue.')]);
        }
        if (! empty($header['overdue_override']) && ! $user->isSuperuser()) {
            throw ValidationException::withMessages(['overdue_override' => __('Only a superuser can override the overdue warning.')]);
        }

        return DB::transaction(function () use ($header, $q, $lines, $terms, $user, $customer) {
            if ($q) {
                $lines = $q->lines->map(fn ($l) => $l->only(['product_id', 'item_group', 'category_code', 'brand', 'part_no', 'description', 'qty', 'uom', 'unit_price', 'discount_amount', 'unit_cost', 'cost_basis']) + ['quotation_line_id' => $l->id])->all();
                $terms = $terms ?: $q->paymentTerms->map(fn ($t) => $t->only(['label', 'percent', 'trigger', 'offset_days', 'fixed_date', 'is_down_payment']))->all();
                $header['discount_amount'] ??= $q->discount_amount;
                $header['site_id'] ??= $q->site_id;
            }
            $lines = array_values($lines);
            $built = $this->buildLines($lines);
            $totals = collect($this->totals($built, (float) ($header['discount_amount'] ?? 0)))->except('cost_total')->all();

            $project = null;
            if (($header['kind'] ?? 'simple') === 'project') {
                $project = ! empty($header['project_id'])
                    ? Project::findOrFail($header['project_id'])
                    : Project::create([
                        'code' => $this->numbers->nextProjectCode(Carbon::parse($header['est_start_date'] ?? $header['customer_po_date'])),
                        'name' => ($header['project_name'] ?? null) ?: ($q?->subject ?? $customer->name),
                        'customer_id' => $customer->id,
                        'end_user_id' => $header['end_user_id'] ?? null,
                        'site_id' => $header['site_id'] ?? null,
                        'pm_user_id' => $header['pm_user_id'] ?? null,
                        'est_start_date' => $header['est_start_date'] ?? null,
                        'support_pct' => Setting::get('support_pct', 1.5),
                        'cost_of_money_pct_month' => Setting::get('cost_of_money_pct_month', 1),
                        'created_by' => $user->id,
                    ]);
                $salesId = $header['sales_user_id'] ?? $q?->sales_user_id ?? $user->id;
                $project->accountManagers()->syncWithoutDetaching([$salesId => ['share_pct' => 100]]);
            }

            $order = SalesOrder::create([
                'customer_po_no' => $header['customer_po_no'],
                'customer_po_date' => $header['customer_po_date'],
                'kind' => $header['kind'] ?? 'simple',
                'customer_id' => $customer->id,
                'end_user_id' => $header['end_user_id'] ?? null,
                'site_id' => $header['site_id'] ?? null,
                'quotation_id' => $q?->id,
                'project_id' => $project?->id,
                'sales_user_id' => $header['sales_user_id'] ?? $q?->sales_user_id ?? $user->id,
                'bill_to' => $customer->billToSnapshot(),
                'overdue_override' => ! empty($header['overdue_override']),
                'notes' => $header['notes'] ?? null,
                'created_by' => $user->id,
            ] + $totals);

            foreach ($built as $l) {
                $order->lines()->create(collect($l)->except(['unit_cost', 'cost_basis', 'availability'])->all() + [
                    'est_unit_cost' => $l['unit_cost'],
                    'quotation_line_id' => $lines[$l['sort']]['quotation_line_id'] ?? null,
                ]);
            }
            $this->saveTerms($order, $terms, $totals['total']);
            $q?->update(['status' => 'won']);

            return $order->fresh(['lines', 'project']);
        });
    }

    private function closeRequests(Model $m, string $status, User $by, ?string $note): void
    {
        ApprovalRequest::where('approvable_type', $m->getMorphClass())->where('approvable_id', $m->id)->where('status', 'pending')->get()
            ->each(fn ($r) => $r->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]));
    }
}
