@extends('layouts.app')
@section('title', $d['account'] ?? $row->file_name)
@section('content')
@php
  $statuses = ['active' => __('Active (not delivered yet)'), 'implementation' => __('Implementation running'), 'bast_signed' => __('BAST signed (done, waiting for payment)'), 'closed' => __('Closed')];
  $editable = $row->status === 'pending';
  $margin = ($d['sell_total'] ?? 0) - ($d['cost_total'] ?? 0);
@endphp
<div class="page-head">
  <div class="grow"><h1>{{ $d['account'] ?? '-' }}</h1><div class="sub">{{ $row->file_name }} · {{ __('AM') }}: {{ $d['am'] ?? '-' }} · {{ __('Payment terms') }}: {{ $d['terms'] ?? '-' }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('imports.show', $row->batch) }}">{{ __('Back') }}</a>
    @if(! empty($d['project_id']))
      <form method="POST" action="{{ route('imports.undo-project', $row) }}" style="display:inline" onsubmit="return confirm(this.dataset.msg)" data-msg="{{ __('Undo this project import? The project and its customer POs are removed so you can import again with the right settings.') }}">@csrf<button class="btn">{{ __('Undo this project import') }}</button></form>
      <a class="btn primary" href="{{ route('projects.show', $d['project_id']) }}">{{ __('Open project') }}</a>
    @endif</div>
</div>
@foreach($row->warnings ?? [] as $w)<div class="alert warning">{{ __($w) }}</div>@endforeach

<div class="grid grid-4" style="margin-bottom:16px">
  <div class="card stat"><div class="label">{{ __('Selling price excl. PPN') }}</div><div class="value" style="font-size:18px">{{ idr($d['sell_total'] ?? 0) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Cost excl. PPN') }}</div><div class="value" style="font-size:18px">{{ idr($d['cost_total'] ?? 0) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Gross margin') }}</div><div class="value" style="font-size:18px">{{ idr($margin) }}</div>@if(($d['sell_total'] ?? 0) > 0)<div class="muted small">{{ number_format($margin / $d['sell_total'] * 100, 1, ',', '.') }}%</div>@endif</div>
  <div class="card stat"><div class="label">{{ __('Invoices named in the file') }}</div><div class="value mono" style="font-size:14px">{!! collect($d['invoice_numbers'] ?? [])->map(fn ($n) => e($n))->implode('<br>') ?: '-' !!}</div></div>
</div>

<form method="POST" action="{{ route('imports.options', $row) }}" class="card" style="margin-bottom:16px">@csrf
  <div class="card-head"><h2>{{ __('Import settings') }}</h2></div>
  <fieldset @disabled(! $editable) style="border:0;padding:0;margin:0">
  <div class="card-body form-grid">
    <x-field name="name" :label="__('Project name')" :value="$o['name'] ?? ''" required/>
    <x-field name="status" type="select" :label="__('Status')" :value="$o['status'] ?? 'active'" :options="$statuses" required/>
    <x-field name="customer" :label="__('Customer (billed)')" :value="$o['customer'] ?? ''" required/>
    <x-field name="end_user" :label="__('End user (if sold through a reseller or contractor)')" :value="$o['end_user'] ?? ''"/>
    <x-field name="bast_date" type="date" :label="__('BAST date')" :value="$o['bast_date'] ?? ''"/>
    <x-field name="dp_pct" type="number" :label="__('Down payment %')" :value="$o['dp_pct'] ?? 0"/>
    <x-field name="trigger" type="select" :label="__('Payment due after')" :value="$o['trigger'] ?? 'do'" :options="['do' => 'DO', 'bast' => 'BAST']" required/>
    <x-field name="days" type="number" :label="__('Days after DO / BAST')" :value="$o['days'] ?? 0"/>
    <x-field name="extra_invoices" :label="__('Related invoices (besides those named in the file)')" :value="$o['extra_invoices'] ?? ''" placeholder="20/INV-AVT/XII/2026"/>
  </div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Group in file') }}</th><th>{{ __('Customer PO no.') }}</th><th>{{ __('PO date') }}</th><th>{{ __('Customer for this PO') }}<div class="muted small" style="text-transform:none;font-weight:400">{{ __('empty = project customer') }}</div></th><th class="num">{{ __('Lines') }}</th><th class="num">{{ __('Total') }}</th></tr></thead>
    <tbody>
    @foreach($o['groups'] ?? [] as $g => $go)
      @php $gl = collect($d['lines'] ?? [])->filter(fn ($l) => (string) ($l['group'] ?? '') === (string) $g); @endphp
      <tr>
        <td>{{ $g ?: __('(whole file)') }}</td>
        <td><input name="groups[{{ $loop->index }}][po_no]" value="{{ $go['po_no'] }}" required aria-label="{{ __('Customer PO no.') }}"></td>
        <td><input type="date" name="groups[{{ $loop->index }}][po_date]" value="{{ $go['po_date'] }}" aria-label="{{ __('PO date') }}"></td>
        <td><input name="groups[{{ $loop->index }}][customer]" value="{{ $go['customer'] }}" aria-label="{{ __('Customer for this PO') }}"></td>
        <td class="num">{{ $gl->count() }}</td>
        <td class="num nowrap">{{ idr($gl->sum(fn ($l) => $l['qty'] * $l['unit_price'])) }}</td>
      </tr>
    @endforeach
    </tbody>
  </table></div>
  </fieldset>
  @if($editable)
  <div class="card-body actions" style="border-top:1px solid var(--border)">
    <button class="btn">{{ __('Save') }}</button>
    <button class="btn primary" name="import" value="1">{{ __('Save and import project') }}</button>
    <span class="muted small">{{ __('Customers and end users not yet in AVOS are created and flagged for checking. Invoices named in the file are linked to the project if they were imported.') }}</span>
  </div>
  @endif
</form>

<div class="card" style="margin-bottom:16px"><div class="card-head"><h2>{{ __('Lines') }}</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Group in file') }}</th><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit cost') }}</th><th class="num">{{ __('Unit price') }}</th><th>{{ __('Supplier') }}</th></tr></thead>
    <tbody>
    @foreach($d['lines'] ?? [] as $l)
      <tr>
        <td class="small">{{ $l['group'] }}</td>
        <td class="mono">{{ $l['part_no'] ?? '-' }}@if($l['section'] === 'service')<div><span class="badge">{{ __('Service') }}</span></div>@endif</td>
        <td class="small" style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($l['description'], 160) }}</td>
        <td class="num">{{ qty($l['qty']) }}</td>
        <td class="num nowrap">{{ idr($l['unit_cost']) }}</td>
        <td class="num nowrap">{{ idr($l['unit_price']) }}</td>
        <td class="small">{{ $l['supplier'] }}<div class="muted">{{ $l['supplier_terms'] }}</div></td>
      </tr>
    @endforeach
    </tbody>
  </table></div>
</div>
@if(! empty($d['overheads']))
<div class="card"><div class="card-head"><h2>{{ __('Project costs (overheads)') }}</h2></div>
  <div class="table-wrap"><table class="table"><tbody>
  @foreach($d['overheads'] as $oh)<tr><td>{{ $oh['description'] }}</td><td class="num">{{ idr($oh['estimate']) }}</td></tr>@endforeach
  </tbody></table></div>
</div>
@endif
@endsection
