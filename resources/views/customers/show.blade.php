@extends('layouts.app')
@section('title', $customer->name)
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ $customer->name }}</h1><div class="sub mono">{{ $customer->code }} @if($customer->customer_group) · {{ $customer->customer_group }} @endif</div></div>
  @can('customers.manage')<div class="actions"><a class="btn" href="{{ route('customers.edit', $customer) }}">{{ __('Edit') }}</a></div>@endcan
</div>
<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Bill-to') }}</h2></div><div class="card-body"><dl class="props">
    <dt>{{ __('NPWP') }}</dt><dd class="mono">{{ $customer->npwp ?? '-' }}</dd>
    <dt>{{ __('ID TKU') }}</dt><dd class="mono">{{ $customer->id_tku ?? '-' }}</dd>
    <dt>{{ __('Bill-to address') }}</dt><dd>{!! nl2br(e($customer->billing_address ?: '-')) !!}</dd>
    <dt>{{ __('NPWP address (DJP)') }}</dt><dd class="muted">{!! nl2br(e($customer->tax_address ?: '-')) !!}</dd>
    <dt>{{ __('Payment term') }}</dt><dd>{{ $customer->payment_term_days ? __('Net :d days', ['d' => $customer->payment_term_days]) : __('Cash / DP') }}</dd>
    <dt>{{ __('Account manager') }}</dt><dd>{{ $customer->sales?->name ?? '-' }}</dd>
    <dt>{{ __('Tax flags') }}</dt><dd>
      @if($customer->withholds_pph23)<span class="badge">PPh 23</span>@endif
      @if($customer->is_wapu)<span class="badge amber">WAPU</span>@endif
      @if($customer->withholds_pph22)<span class="badge">PPh 22</span>@endif
      @if($customer->invoice_per_do)<span class="badge blue">{{ __('Invoice per DO') }}</span>@endif
    </dd>
    <dt>{{ __('Contact') }}</dt><dd>{{ $customer->email }} {{ $customer->phone }}</dd>
  </dl></div></div>
  <div class="card"><div class="card-head"><h2 class="grow">{{ __('Deliver-to sites') }}</h2></div>
    <div class="table-wrap"><table class="table"><tbody>
      @forelse($customer->sites as $site)
        <tr><td><strong>{{ $site->name }}</strong> @unless($site->is_active)<span class="badge">{{ __('Inactive') }}</span>@endunless
          <div class="small">{{ $site->address }}@if($site->city), {{ $site->city }}@endif</div>
          <div class="muted small">{{ $site->pic_name }} {{ $site->pic_phone }}</div>
          @can('customers.manage')
          <details class="panel" style="margin-top:8px"><summary>{{ __('Edit') }}</summary>
            <form method="POST" action="{{ route('customers.sites.update', [$customer, $site]) }}" class="form-grid">@csrf @method('PUT')
              @include('customers.site-fields', ['site' => $site])
              <div class="full"><x-check name="is_active" :label="__('Active')" :checked="$site->is_active"/></div>
              <div class="full"><button class="btn small primary">{{ __('Save') }}</button></div>
            </form>
          </details>
          @endcan
        </td></tr>
      @empty
        <tr><td class="empty">{{ __('No delivery sites yet.') }}</td></tr>
      @endforelse
    </tbody></table></div>
    @can('customers.manage')
    <div class="card-body"><details class="panel"><summary>{{ __('Add delivery site') }}</summary>
      <form method="POST" action="{{ route('customers.sites.store', $customer) }}" class="form-grid">@csrf
        @include('customers.site-fields', ['site' => new \App\Models\CustomerSite])
        <div class="full"><button class="btn small primary">{{ __('Add') }}</button></div>
      </form>
    </details></div>
    @endcan
  </div>
</div>
@include('partials.notes', ['model' => $customer, 'type' => 'customer'])
@can('customers.merge')
<div class="card"><div class="card-body"><details class="panel"><summary>{{ __('Merge duplicate customer') }}</summary>
  <p class="muted small">{{ __('Use this when this customer is a duplicate of another one. All quotations, orders, invoices, payments, projects and files move to the chosen customer, its empty tax and contact fields are filled from this one, and this customer is removed.') }}</p>
  <form method="POST" action="{{ route('customers.merge', $customer) }}" class="inline-form" style="display:flex;gap:8px;align-items:end" onsubmit="return confirm(this.dataset.msg)" data-msg="{{ __('Merge :name into the chosen customer? This cannot be undone.', ['name' => $customer->name]) }}">@csrf
    <div class="field grow"><label for="merge-into">{{ __('Move everything to') }}</label>
      <select id="merge-into" name="into" required><option value="">-</option>@foreach(\App\Models\Customer::whereKeyNot($customer->id)->orderBy('name')->get(['id', 'name', 'npwp']) as $c)<option value="{{ $c->id }}">{{ $c->name }}@if($c->npwp) · {{ $c->npwp }}@endif</option>@endforeach</select></div>
    <button class="btn">{{ __('Merge') }}</button>
  </form>
</details></div></div>
@endcan
@endsection
