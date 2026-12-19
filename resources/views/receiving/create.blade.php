@extends('layouts.app')
@section('title', __('Receive :no', ['no' => $po->number]))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Receive :no', ['no' => $po->number]) }}</h1><div class="sub">{{ $po->supplier->name }}</div></div></div>
<form method="POST" action="{{ route('receiving.store', $po) }}" class="stack">
  @csrf
  <div class="card"><div class="card-body form-grid">
    <x-field name="date" type="date" :label="__('Date received')" :value="now()->toDateString()" required/>
    <x-field name="supplier_do_no" :label="__('Supplier delivery note no.')"/>
    <x-field name="warehouse_id" type="select" :label="__('Warehouse')" :value="$po->warehouse_id" :options="$warehouses->pluck('name', 'id')"/>
    <x-field name="notes" :label="__('Notes')"/>
  </div></div>
  <div class="card"><div class="card-head"><h2 class="grow">{{ __('Items') }}</h2><span class="muted small">{{ __('Scan or type one serial number per line. Partial delivery is fine.') }}</span></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Outstanding') }}</th><th style="width:110px">{{ __('Qty received') }}</th><th style="min-width:260px">{{ __('Serial numbers') }}</th></tr></thead>
      <tbody>
      @foreach($po->lines as $l)
        @continue($l->qtyOutstanding() <= 0)
        <tr>
          @php $owed = \App\Models\StockDebt::open()->where('product_id', $l->product_id)->sum('qty'); @endphp
          <td class="mono">{{ $l->product->part_no }}<div class="muted small">{{ $l->product->brand?->name }}</div>@if($owed > 0)<div><a class="badge red" href="{{ route('stock.index') }}#replace">{{ __('Must be replaced: :n', ['n' => +$owed]) }}</a></div>@endif</td>
          <td>{{ $l->description }}</td>
          <td class="num">{{ qty($l->qtyOutstanding()) }} {{ $l->uom }}</td>
          <td><input type="number" step="any" min="0" max="{{ $l->qtyOutstanding() }}" name="lines[{{ $l->id }}][qty]" value="{{ old("lines.$l->id.qty") }}" aria-label="{{ __('Qty received') }}"></td>
          <td>
            @if($l->product->is_serial_tracked)
              <textarea name="lines[{{ $l->id }}][serials]" rows="3" placeholder="{{ __('One serial per line') }}" aria-label="{{ __('Serial numbers') }}">{{ old("lines.$l->id.serials") }}</textarea>
            @else
              <span class="muted small">{{ __('No serial numbers for this item.') }}</span>
            @endif
            @error("lines.$l->id.serials")<div class="error" style="color:var(--red)">{{ $message }}</div>@enderror
            @error("lines.$l->id.qty")<div class="error" style="color:var(--red)">{{ $message }}</div>@enderror
          </td>
        </tr>
      @endforeach
      </tbody>
    </table></div>
  </div>
  <div class="actions"><button class="btn primary">{{ __('Save receipt') }}</button><a class="btn" href="{{ route('receiving.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
