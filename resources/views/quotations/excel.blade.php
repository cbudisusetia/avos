<html><head><meta charset="utf-8"></head><body>
<table border="1">
  <tr><th colspan="8">{{ config('avos.company.name') }} - QUOTATION {{ $q->displayNumber() }}</th></tr>
  <tr><td colspan="8">{{ $q->customer->name }} · {{ $q->date->format('d/m/Y') }} · {{ $q->subject }}</td></tr>
  <tr><th>No</th><th>Brand</th><th>Part number</th><th>Description</th><th>Qty</th><th>UOM</th><th>Unit price</th><th>Amount</th></tr>
  @foreach($q->lines as $i => $l)
  <tr><td>{{ $i + 1 }}</td><td>{{ $l->brand }}</td><td style="mso-number-format:'\@'">{{ $l->part_no }}</td><td>{{ $l->description }}</td><td>{{ +$l->qty }}</td><td>{{ $l->uom }}</td><td>{{ +$l->unit_price }}</td><td>{{ +$l->line_total }}</td></tr>
  @endforeach
  <tr><td colspan="7">Subtotal</td><td>{{ +$q->subtotal_product + $q->subtotal_service }}</td></tr>
  @if($q->discount_amount > 0)<tr><td colspan="7">Discount</td><td>-{{ +$q->discount_amount }}</td></tr>@endif
  <tr><td colspan="7">PPN</td><td>{{ +$q->ppn }}</td></tr>
  <tr><td colspan="7"><b>Grand total</b></td><td><b>{{ +$q->total }}</b></td></tr>
</table>
</body></html>
