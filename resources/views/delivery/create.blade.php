@extends('layouts.app')
@section('title', __('New delivery order'))
@section('content')
@php $u = auth()->user(); @endphp
<div class="page-head"><div class="grow"><h1>{{ __('New delivery order') }}</h1>
  <div class="sub">{{ $order->customer->name }} · PO <a class="mono" href="{{ route('orders.show', $order) }}">{{ $order->customer_po_no }}</a> @if($order->project)· <span class="mono">{{ $order->project->code }}</span>@endif</div></div></div>
@if(! $pre['ok'])<div class="alert error">{{ __('Payment before delivery is not complete: :paid paid of :req required.', ['paid' => idr($pre['paid']), 'req' => idr($pre['required'])]) }} @unless($u->isSuperuser()) {{ __('Ask a superuser to issue this DO with an override.') }} @endunless</div>@endif
<form method="POST" action="{{ route('delivery.store') }}" class="stack">
  @csrf <input type="hidden" name="sales_order_id" value="{{ $order->id }}">
  <div class="card"><div class="card-body form-grid">
    <x-field name="date" type="date" :label="__('DO date')" :value="now()->toDateString()" required/>
    <x-field name="site_id" type="select" :label="__('Deliver to site')" :value="$order->site_id" :options="$order->customer->sites->pluck('name', 'id')"/>
    <x-field name="method" type="select" :label="__('Method')" value="direct" required :options="['direct' => __('Direct (own driver)'), 'courier' => __('Courier'), 'expedition' => __('Expedition'), 'drop_ship' => __('Drop ship from distributor')]"/>
    <x-field name="courier_ref" :label="__('Courier / receipt no.')"/>
    <x-field name="purchase_order_id" type="select" :label="__('Drop-ship supplier PO')" :options="$dropShipPos->mapWithKeys(fn ($p) => [$p->id => ($p->number ?? '#'.$p->id).' · '.$p->supplier->name])" :hint="__('Only for drop ship: serial numbers come from the distributor.')"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')"/>
  </div></div>
  <div class="card"><div class="card-head"><h2 class="grow">{{ __('Items to deliver') }}</h2><span class="muted small">{{ __('Leave serials empty to pick automatically (reserved first, then oldest stock).') }}</span></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Ordered') }}</th><th class="num">{{ __('Outstanding') }}</th><th class="num">{{ __('Available') }}</th><th style="width:110px">{{ __('Deliver') }}</th><th style="min-width:260px">{{ __('Serial numbers') }}</th></tr></thead>
      <tbody>
      @forelse($lines as $l)
        @php $avail = $available[$l->id]; $serialTracked = $l->product?->is_serial_tracked; @endphp
        <tr>
          <td class="mono">{{ $l->part_no ?? '-' }}</td>
          <td>{{ $l->description }}</td>
          <td class="num">{{ qty($l->qty) }}</td>
          <td class="num">{{ qty($l->qtyOutstanding()) }}</td>
          <td class="num">{{ qty($avail->sum('qty')) }}@if($avail->where('status', 'reserved')->isNotEmpty())<div class="small muted">{{ __(':n reserved', ['n' => qty($avail->where('status', 'reserved')->sum('qty'))]) }}</div>@endif</td>
          <td><input type="number" step="any" min="0" max="{{ +$l->qtyOutstanding() }}" name="lines[{{ $l->id }}][qty]" value="{{ old("lines.{$l->id}.qty", +min($l->qtyOutstanding(), $avail->sum('qty'))) }}" aria-label="{{ __('Deliver') }}"></td>
          <td>@if($serialTracked)<textarea name="lines[{{ $l->id }}][serials]" rows="2" placeholder="{{ $avail->pluck('serial_no')->take(3)->join(', ') }}" aria-label="{{ __('Serial numbers') }}">{{ old("lines.{$l->id}.serials") }}</textarea>@else<span class="muted small">{{ __('No serial') }}</span>@endif
            @error("lines.{$l->id}.qty")<div class="error" style="color:var(--red)">{{ $message }}</div>@enderror
            @error("lines.{$l->id}.serials")<div class="error" style="color:var(--red)">{{ $message }}</div>@enderror</td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">{{ __('Everything on this order has been delivered.') }}</td></tr>
      @endforelse
      </tbody>
    </table></div>
  </div>
  @if(! $pre['ok'] && $u->isSuperuser())<label class="check alert error"><input type="checkbox" name="unpaid_override" value="1"> {{ __('I approve delivery before full payment (override).') }}</label>@endif
  @foreach(['lines', 'unpaid_override', 'purchase_order_id'] as $k)@error($k)<div class="alert error">{{ $message }}</div>@enderror @endforeach
  <div class="actions"><button class="btn primary">{{ __('Issue DO') }}</button><a class="btn" href="{{ route('orders.show', $order) }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
