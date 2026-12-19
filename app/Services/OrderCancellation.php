<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\PurchaseOrderLine;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer PO cancellation (Chris's rule: superuser approval, 30% penalty on indent items).
 * Indent items = undelivered qty on lines that have a supplier PO line ordered for them.
 */
class OrderCancellation
{
    public function __construct(private BillingService $billing) {}

    /** Suggested penalty and the base it comes from. */
    public function suggest(SalesOrder $order): array
    {
        $indentLineIds = PurchaseOrderLine::whereIn('sales_order_line_id', $order->lines->pluck('id'))
            ->whereHas('purchaseOrder', fn ($q) => $q->whereNotIn('status', ['cancelled', 'rejected']))->pluck('sales_order_line_id')->unique();
        $base = $order->lines->whereIn('id', $indentLineIds)->sum(fn ($l) => (float) $l->line_total / max(0.01, (float) $l->qty) * max(0, $l->qtyOutstanding()));
        $pct = (float) \App\Models\Setting::get('cancel_penalty_pct', 30);

        return ['base' => round($base, 2), 'pct' => $pct, 'penalty' => round($base * $pct / 100), 'indent_lines' => $indentLineIds->count()];
    }

    public function request(SalesOrder $order, string $reason, float $penalty, bool $withPpn, User $user): void
    {
        if (in_array($order->status, ['cancelled', 'invoiced', 'closed'], true) || $order->cancel_status === 'pending') {
            throw ValidationException::withMessages(['cancel' => __('This order cannot be cancelled now.')]);
        }
        DB::transaction(function () use ($order, $reason, $penalty, $withPpn, $user) {
            $order->update(['cancel_status' => 'pending', 'cancel_reason' => $reason, 'cancel_penalty' => $penalty, 'cancel_penalty_ppn' => $withPpn, 'cancel_requested_by' => $user->id]);
            if ($user->isSuperuser()) {
                $this->apply($order, $user);
            } else {
                ApprovalRequest::create(['type' => 'order_cancel', 'approvable_type' => $order->getMorphClass(), 'approvable_id' => $order->id,
                    'requested_by' => $user->id, 'status' => 'pending', 'reason' => $reason.($penalty > 0 ? ' · '.__('Penalty :amt', ['amt' => idr($penalty)]) : '')]);
            }
        });
    }

    public function decide(SalesOrder $order, bool $approve, ?string $note, User $user): void
    {
        abort_unless($order->cancel_status === 'pending', 422);
        DB::transaction(function () use ($order, $approve, $note, $user) {
            ApprovalRequest::where('approvable_type', $order->getMorphClass())->where('approvable_id', $order->id)->where('type', 'order_cancel')->where('status', 'pending')
                ->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
            $approve ? $this->apply($order, $user) : $order->update(['cancel_status' => 'rejected']);
        });
    }

    private function apply(SalesOrder $order, User $user): void
    {
        $lineIds = $order->lines()->pluck('id');
        foreach (StockUnit::whereIn('reserved_sales_order_line_id', $lineIds)->where('status', 'reserved')->get() as $u) {
            $u->update(['status' => 'in_stock', 'reserved_sales_order_line_id' => null]);
            StockMovement::create(['product_id' => $u->product_id, 'stock_unit_id' => $u->id, 'type' => 'unreserve', 'qty' => 0, 'from_status' => 'reserved', 'to_status' => 'in_stock',
                'reference_type' => $order->getMorphClass(), 'reference_id' => $order->id, 'user_id' => $user->id, 'note' => __('Customer PO :po cancelled', ['po' => $order->customer_po_no])]);
        }
        StockUnit::whereIn('reserved_sales_order_line_id', $lineIds)->update(['reserved_sales_order_line_id' => null]);
        $order->paymentTerms()->whereIn('status', ['pending', 'triggered'])->update(['status' => 'cancelled']);
        $invoice = (float) $order->cancel_penalty > 0
            ? $this->billing->penaltyInvoice($order, (float) $order->cancel_penalty, (bool) $order->cancel_penalty_ppn, now()->toDateString(), $user) : null;
        $order->update(['status' => 'cancelled', 'cancel_status' => 'approved', 'cancelled_at' => now(), 'penalty_invoice_id' => $invoice?->id]);
    }
}
