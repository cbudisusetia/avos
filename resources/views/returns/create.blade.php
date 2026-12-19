@extends('layouts.app')
@section('title', __('New return'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Return from :do', ['do' => $do->number]) }}</h1><div class="sub">{{ $do->customer->name }} · {{ $do->date->format('d M Y') }}</div></div></div>
<form method="POST" action="{{ route('returns.store') }}" class="stack" style="max-width:1100px">@csrf
  <input type="hidden" name="delivery_order_id" value="{{ $do->id }}">
  <div class="card"><div class="card-body form-grid">
    <x-field name="date" type="date" :label="__('Return date')" :value="today()->toDateString()" required/>
    <x-field name="resolution" type="select" :label="__('Resolution')" required :value="old('resolution', 'rma')" :options="array_filter(['rma' => __('RMA: take in for repair / claim at principal'), 'replace' => __('Replace now with a unit from stock'), 'restock' => __('Back to stock (no credit)'), 'credit' => auth()->user()->can('invoices.manage') ? __('Back to stock + credit on invoice (nota retur)') : null])"/>
    <x-field name="reason" type="textarea" class="full" :label="__('Reason')" required placeholder="{{ __('Faulty on arrival, wrong item, customer cancelled...') }}"/>
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Units at the customer from this DO') }}</h2></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Serial no.') }}</th><th class="num">{{ __('Delivered') }}</th><th class="num">{{ __('Return qty') }}</th><th>{{ __('Condition') }}</th><th>{{ __('Replacement (if replaced now)') }}</th></tr></thead>
      <tbody>
      @forelse($units as $u)
        <tr>
          <td class="mono">{{ $u->product->part_no }}<div class="muted small">{{ $u->product->name }}</div></td>
          <td class="mono">{{ $u->serial_no ?? '-' }}</td>
          <td class="num">{{ qty($u->qty) }}</td>
          <td class="num"><input type="number" name="items[{{ $u->id }}]" min="0" max="{{ +$u->qty }}" step="any" value="{{ old('items.'.$u->id, 0) }}" style="width:80px" aria-label="{{ __('Return qty') }}"></td>
          <td><input type="text" name="condition[{{ $u->id }}]" value="{{ old('condition.'.$u->id) }}" placeholder="{{ __('No power, dead pixel...') }}" aria-label="{{ __('Condition') }}"></td>
          <td><select name="replacement[{{ $u->id }}]" aria-label="{{ __('Replacement') }}"><option value=""></option>
            @foreach($stock[$u->product_id] ?? [] as $s)<option value="{{ $s->id }}">{{ $s->serial_no ? 'SN '.$s->serial_no : __('Lot qty :n', ['n' => qty($s->qty)]) }}</option>@endforeach
          </select></td>
        </tr>
      @empty
        <tr><td colspan="6" class="empty">{{ __('No units from this DO are at the customer.') }}</td></tr>
      @endforelse
      </tbody>
    </table></div>
  </div>
  @can('invoices.manage')
  <div class="card"><div class="card-head"><h2>{{ __('Credit (nota retur)') }}</h2><span class="muted small">{{ __('Only for the credit resolution. Leave the amounts empty to use the selling price of the returned qty and the invoice PPN rate.') }}</span></div><div class="card-body form-grid">
    <x-field name="invoice_id" type="select" :label="__('Invoice to credit')" :options="$invoices->mapWithKeys(fn ($i) => [$i->id => $i->number.' · '.idr($i->total)])"/>
    <div></div>
    <x-field name="credit_amount" type="number" step="any" min="0" :label="__('Credit DPP / price (IDR)')"/>
    <x-field name="credit_ppn" type="number" step="any" min="0" :label="__('Credit PPN (IDR)')"/>
  </div></div>
  @endcan
  <x-field name="notes" type="textarea" :label="__('Notes')"/>
  <div class="actions"><button class="btn primary">{{ __('Save return') }}</button><a class="btn" href="{{ route('delivery.show', $do) }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
