<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentTerm;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proforma invoices (PI-AVT), invoices (INV-AVT) and customer payments.
 * End customers get one invoice per customer PO (after the last DO) unless
 * the customer is set to "invoice per DO". DP invoices are deducted later.
 */
class BillingService
{
    public function __construct(private DocumentNumber $numbers) {}

    /** PI for a payment term (DP or full), or for the whole order. */
    public function proforma(SalesOrder $order, ?PaymentTerm $term, string $date, User $user): Invoice
    {
        $order->loadMissing('lines', 'customer');
        $factor = $term && $term->percent ? (float) $term->percent / 100 : 1.0;
        $lines = $factor >= 0.9999 ? $this->orderLines($order, fn ($l) => (float) $l->qty)
            : $this->summaryLines($order, $factor, $term->label);

        return $this->make($order, 'proforma', $term?->is_down_payment ? 'down_payment' : 'regular', $lines, [
            'date' => $date, 'due_date' => Carbon::parse($date)->addDays($term?->offset_days ?? 0)->toDateString(),
            'payment_term_id' => $term?->id, 'discount_amount' => $factor >= 0.9999 ? (float) $order->discount_amount : 0,
        ], $user);
    }

    /** Turn a PI into an invoice (same lines; payments carry over). */
    public function fromProforma(Invoice $pi, string $date, User $user, bool $issueFaktur = true): Invoice
    {
        if (! $pi->isProforma() || in_array($pi->status, ['cancelled', 'converted'], true)) {
            throw ValidationException::withMessages(['status' => __('This PI cannot be converted.')]);
        }

        return DB::transaction(function () use ($pi, $date, $user, $issueFaktur) {
            $lines = $pi->lines->map(fn ($l) => $l->only(['sales_order_line_id', 'product_id', 'item_group', 'part_no', 'description', 'qty', 'uom', 'unit_price', 'discount_amount', 'line_total', 'pph23_applicable']))->all();
            $inv = $this->make($pi->salesOrder, 'invoice', $pi->kind, $lines, [
                'date' => $date, 'proforma_id' => $pi->id, 'payment_term_id' => $pi->payment_term_id,
                'discount_amount' => (float) $pi->discount_amount, 'dp_deduction' => (float) $pi->dp_deduction, 'issue_faktur' => $issueFaktur,
            ], $user, countQty: $pi->kind !== 'down_payment');
            $inv->update(['paid_amount' => $pi->paid_amount]);
            $this->refreshStatus($inv);
            $pi->update(['status' => 'converted']);

            return $inv;
        });
    }

    /** Invoice for what has been delivered (and services), less earlier DP invoices. */
    public function invoiceOrder(SalesOrder $order, string $date, User $user, ?DeliveryOrder $do = null, bool $allowPartial = false): Invoice
    {
        $order->loadMissing('lines', 'customer');
        if ($do) {
            $qtyFor = function ($l) use ($do) {
                $doLine = $do->lines->firstWhere('sales_order_line_id', $l->id);

                return $l->item_group === 'product' ? (float) ($doLine?->qty ?? 0) : 0.0;
            };
        } else {
            $pendingDelivery = $order->lines->where('item_group', 'product')->contains(fn ($l) => $l->qtyOutstanding() > 0);
            if ($pendingDelivery && ! $order->customer->invoice_per_do && ! $allowPartial) {
                throw ValidationException::withMessages(['order' => __('This customer is invoiced once per customer PO. Deliver everything first, or a superuser can allow a partial invoice.')]);
            }
            if ($allowPartial && ! $user->isSuperuser()) {
                throw ValidationException::withMessages(['order' => __('Only a superuser can allow a partial invoice.')]);
            }
            $qtyFor = fn ($l) => $l->item_group === 'product' ? (float) $l->qty_delivered - (float) $l->qty_invoiced : (float) $l->qty - (float) $l->qty_invoiced;
        }
        $lines = $this->orderLines($order, $qtyFor);
        if (! $lines) {
            throw ValidationException::withMessages(['order' => __('Nothing left to invoice on this order.')]);
        }

        // Deduct DP invoices not yet deducted.
        $dpTotal = (float) $order->invoices()->where('type', 'invoice')->where('kind', 'down_payment')->where('status', '!=', 'cancelled')->sum('dpp');
        $deducted = (float) $order->invoices()->where('type', 'invoice')->where('kind', '!=', 'down_payment')->where('status', '!=', 'cancelled')->sum('dp_deduction');
        $gross = collect($lines)->sum('line_total');
        $orderGross = (float) $order->subtotal_product + (float) $order->subtotal_service;
        $discount = $orderGross > 0 ? round((float) $order->discount_amount * $gross / $orderGross, 2) : 0;
        $dp = min(max($dpTotal - $deducted, 0), $gross - $discount);

        $remainingAfter = $order->lines->contains(fn ($l) => ($l->item_group === 'product' ? (float) $l->qty : (float) $l->qty) - (float) $l->qty_invoiced - collect($lines)->where('sales_order_line_id', $l->id)->sum('qty') > 0);

        return $this->make($order, 'invoice', $remainingAfter ? 'regular' : 'final', $lines, [
            'date' => $date, 'delivery_order_id' => $do?->id, 'discount_amount' => $discount, 'dp_deduction' => $dp,
        ], $user);
    }

    private function orderLines(SalesOrder $order, callable $qtyFor): array
    {
        $out = [];
        foreach ($order->lines as $l) {
            $q = round($qtyFor($l), 2);
            if ($q <= 0) {
                continue;
            }
            $disc = (float) $l->qty > 0 ? round((float) $l->discount_amount * $q / (float) $l->qty, 2) : 0;
            $out[] = [
                'sales_order_line_id' => $l->id, 'product_id' => $l->product_id, 'item_group' => $l->item_group, 'part_no' => $l->part_no,
                'description' => $l->description, 'qty' => $q, 'uom' => $l->uom, 'unit_price' => (float) $l->unit_price,
                'discount_amount' => $disc, 'line_total' => round($q * (float) $l->unit_price - $disc, 2), 'pph23_applicable' => (bool) $l->pph23_applicable,
            ];
        }

        return $out;
    }

    private function summaryLines(SalesOrder $order, float $factor, string $label): array
    {
        $orderGross = (float) $order->subtotal_product + (float) $order->subtotal_service;
        $net = fn ($part) => $orderGross > 0 ? $part - (float) $order->discount_amount * $part / $orderGross : 0;
        $out = [];
        foreach (['product' => (float) $order->subtotal_product, 'service' => (float) $order->subtotal_service] as $group => $part) {
            if ($part <= 0) {
                continue;
            }
            $amount = round($net($part) * $factor, 2);
            $out[] = [
                'item_group' => $group, 'description' => $label.' · '.($group === 'product' ? __('Products') : __('Services')).' · PO '.$order->customer_po_no,
                'qty' => 1, 'uom' => 'Lot', 'unit_price' => $amount, 'discount_amount' => 0, 'line_total' => $amount, 'pph23_applicable' => $group === 'service',
            ];
        }

        return $out;
    }

    private function make(SalesOrder $order, string $type, string $kind, array $lines, array $attrs, User $user, bool $countQty = true): Invoice
    {
        return DB::transaction(function () use ($order, $type, $kind, $lines, $attrs, $user, $countQty) {
            $c = $order->customer;
            $date = Carbon::parse($attrs['date']);
            $product = collect($lines)->where('item_group', 'product')->sum('line_total');
            $service = collect($lines)->where('item_group', 'service')->sum('line_total');
            $discount = (float) ($attrs['discount_amount'] ?? 0);
            $dp = (float) ($attrs['dp_deduction'] ?? 0);
            $gross = $product + $service;
            $dpp = round($gross - $discount - $dp, 2);
            $share = fn ($part) => $gross > 0 ? $dpp * $part / $gross : 0;
            $noPpn = (bool) ($attrs['no_ppn'] ?? false);
            $rate = $noPpn ? 0 : (float) Setting::get('ppn_rate', 11);
            $ppn = round($dpp * $rate / 100);
            $total = $dpp + $ppn;
            $isInvoice = $type === 'invoice';
            $pph23 = $kind !== 'penalty' && $c->withholds_pph23 ? round($share($service) * (float) Setting::get('pph23_rate', 2) / 100) : 0;
            $pph22 = $kind !== 'penalty' && $c->withholds_pph22 ? round($share($product) * (float) Setting::get('pph22_rate', 1.5) / 100) : 0;
            $wapuPpn = $c->is_wapu ? $ppn : 0;

            $inv = Invoice::create([
                'type' => $type, 'kind' => $kind, 'customer_id' => $c->id, 'sales_order_id' => $order->id, 'project_id' => $order->project_id,
                'payment_term_id' => $attrs['payment_term_id'] ?? null, 'proforma_id' => $attrs['proforma_id'] ?? null,
                'delivery_order_id' => $attrs['delivery_order_id'] ?? null, 'sales_user_id' => $order->sales_user_id,
                'date' => $date, 'due_date' => $attrs['due_date'] ?? $date->copy()->addDays((int) $c->payment_term_days),
                'status' => 'issued', 'bill_to' => $order->bill_to ?? $c->billToSnapshot(),
                'subtotal_product' => $product, 'subtotal_service' => $service, 'discount_amount' => $discount, 'dp_deduction' => $dp,
                'dpp' => $dpp, 'dpp_other' => round($dpp * 11 / 12, 2), 'ppn_rate' => $rate, 'ppn' => $ppn, 'total' => $total,
                'pph23' => $pph23, 'pph22' => $pph22, 'ppn_collected_by_customer' => $wapuPpn,
                'expected_payment' => $total - $pph23 - $pph22 - $wapuPpn,
                'meterai_needed' => $isInvoice && $total > (float) Setting::get('meterai_threshold', 5000000),
                'issue_faktur' => $isInvoice && ! $noPpn ? ($attrs['issue_faktur'] ?? true) : false,
                'faktur_code' => $isInvoice ? ($c->is_wapu ? '03' : '04') : null,
                'created_by' => $user->id,
            ]);
            foreach (array_values($lines) as $i => $l) {
                $inv->lines()->create($l + ['sort' => $i]);
                if ($isInvoice && $countQty && ! empty($l['sales_order_line_id'])) {
                    $order->lines->firstWhere('id', $l['sales_order_line_id'])?->increment('qty_invoiced', (float) $l['qty']);
                }
            }
            if ($isInvoice) {
                foreach (['pph23' => $pph23, 'pph22' => $pph22] as $tax => $amount) {
                    if ($amount > 0) {
                        $inv->withholdings()->create(['tax_type' => $tax, 'amount' => $amount]);
                    }
                }
            }
            $inv->update(['number' => $this->numbers->next($isInvoice ? 'INV' : 'PI', $date)]);
            if ($inv->payment_term_id) {
                PaymentTerm::whereKey($inv->payment_term_id)->update(['status' => 'invoiced']);
            }
            if ($isInvoice && ! in_array($kind, ['down_payment', 'penalty'], true)) {
                $order->load('lines');
                $done = $order->lines->every(fn ($l) => (float) $l->qty_invoiced >= (float) $l->qty);
                if ($done) {
                    $order->update(['status' => 'invoiced']);
                }
            }

            return $inv;
        });
    }

    /** One transfer can pay several invoices of the same customer. */
    public function recordPayment(Customer $customer, array $header, array $allocations, User $user): Payment
    {
        $allocations = array_filter($allocations, fn ($a) => (float) ($a['amount'] ?? 0) > 0 || (float) ($a['write_off'] ?? 0) > 0);
        if (! $allocations) {
            throw ValidationException::withMessages(['allocations' => __('Allocate the payment to at least one invoice.')]);
        }
        $sum = array_sum(array_map(fn ($a) => (float) ($a['amount'] ?? 0), $allocations));
        if ($sum > (float) $header['amount'] + 0.01) {
            throw ValidationException::withMessages(['amount' => __('Allocated :a is more than the payment :p.', ['a' => idr($sum), 'p' => idr($header['amount'])])]);
        }

        return DB::transaction(function () use ($customer, $header, $allocations, $user) {
            $payment = Payment::create($header + ['customer_id' => $customer->id, 'created_by' => $user->id]);
            foreach ($allocations as $invoiceId => $a) {
                $inv = Invoice::where('customer_id', $customer->id)->whereNotIn('status', ['cancelled', 'converted'])->lockForUpdate()->findOrFail($invoiceId);
                $amount = (float) ($a['amount'] ?? 0);
                $writeOff = (float) ($a['write_off'] ?? 0);
                if ($amount + $writeOff > $inv->balance() + 0.01) {
                    throw ValidationException::withMessages(["allocations.$invoiceId.amount" => __(':no: more than the balance :b.', ['no' => $inv->number, 'b' => idr($inv->balance())])]);
                }
                $payment->allocations()->create(['invoice_id' => $inv->id, 'amount' => $amount, 'write_off' => $writeOff, 'note' => $a['note'] ?? null]);
                $inv->update(['paid_amount' => (float) $inv->paid_amount + $amount + $writeOff]);
                $this->refreshStatus($inv);
            }

            return $payment;
        });
    }

    /** Cancellation penalty (e.g. 30% of indent items). PPN only when the superuser ticks it; no PPh withheld. */
    public function penaltyInvoice(SalesOrder $order, float $amount, bool $withPpn, string $date, User $user): Invoice
    {
        $line = ['item_group' => 'product', 'description' => __('Cancellation penalty · PO :po', ['po' => $order->customer_po_no]), 'qty' => 1, 'uom' => 'Lot',
            'unit_price' => $amount, 'discount_amount' => 0, 'line_total' => $amount, 'pph23_applicable' => false];

        return $this->make($order, 'invoice', 'penalty', [$line], ['date' => $date, 'no_ppn' => ! $withPpn], $user, false);
    }

    public function refreshStatus(Invoice $inv): void
    {
        $status = $inv->balance() <= 0.5 ? 'paid' : ((float) $inv->paid_amount > 0 ? 'partial' : 'issued');
        $inv->update(['status' => $status]);
        if ($status === 'paid' && $inv->payment_term_id) {
            PaymentTerm::whereKey($inv->payment_term_id)->update(['status' => 'paid']);
        }
    }

    /** Superuser only. Number is kept; quantities return to "not invoiced". */
    public function cancel(Invoice $inv, string $reason): void
    {
        if ((float) $inv->paid_amount > 0 && ! $inv->proforma_id) {
            throw ValidationException::withMessages(['status' => __('This invoice has payments. Reverse them first.')]);
        }
        DB::transaction(function () use ($inv, $reason) {
            if ($inv->type === 'invoice' && $inv->kind !== 'down_payment') {
                foreach ($inv->lines as $l) {
                    $l->sales_order_line_id && \App\Models\SalesOrderLine::whereKey($l->sales_order_line_id)->decrement('qty_invoiced', (float) $l->qty);
                }
                if ($inv->salesOrder?->status === 'invoiced') {
                    $inv->salesOrder->update(['status' => 'delivered']);
                }
            }
            if ($inv->proforma_id) {
                $inv->proforma->update(['status' => (float) $inv->proforma->paid_amount > 0 ? 'partial' : 'issued']);
                $this->refreshStatus($inv->proforma);
            }
            $inv->withholdings()->delete();
            $inv->update(['status' => 'cancelled', 'notes' => trim($inv->notes."\n".__('Cancelled').': '.$reason)]);
        });
    }
}
