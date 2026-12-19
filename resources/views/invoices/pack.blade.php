@extends('layouts.app')
@section('title', __('Billing documents').' · '.$inv->number)
@section('content')
@php
  $ok = fn ($b) => $b ? '<span class="badge green">'.e(__('Ready')).'</span>' : '<span class="badge amber">'.e(__('Missing')).'</span>';
  $fileList = function ($group) use ($files) { return $files->get($group, collect()); };
@endphp
<div class="page-head"><div class="grow"><h1>{{ __('Billing documents') }}</h1>
  <div class="sub"><a class="mono" href="{{ route('invoices.show', $inv) }}">{{ $inv->number }}</a> · {{ $inv->customer->name }} @if($inv->salesOrder)· PO {{ $inv->salesOrder->customer_po_no }}@endif</div></div></div>
<form method="GET" action="{{ route('invoices.pack.print', $inv) }}" target="_blank">
<div class="card" style="margin-bottom:16px"><div class="card-head"><h2>{{ __('Documents to print') }}</h2><span class="muted small">{{ __('Ticked documents print together, each on its own page.') }}</span></div>
  <div class="table-wrap"><table class="table"><tbody>
    <tr><td style="width:32px"><input type="checkbox" name="docs[]" value="invoice" checked aria-label="Invoice"></td><td><strong>Invoice</strong> {{ $inv->number }}</td><td>{!! $ok(true) !!}</td><td><a href="{{ route('invoices.print', $inv) }}" target="_blank">{{ __('Open document') }}</a></td></tr>
    <tr><td><input type="checkbox" name="docs[]" value="kuitansi" @checked($kuitansiDefault) aria-label="Kuitansi"></td><td><strong>{{ __('Kuitansi') }}</strong> <span class="muted small">{{ __('usually for government customers') }}</span></td><td>{!! $ok(true) !!}</td><td></td></tr>
    <tr><td><input type="checkbox" name="docs[]" value="letter" checked aria-label="{{ __('Payment request letter') }}"></td><td><strong>{{ __('Payment request letter') }}</strong> <span class="muted small">{{ __('with bank account details') }}</span></td><td>{!! $ok(\App\Models\Setting::get('bank_account_no')) !!}</td><td>@if(! \App\Models\Setting::get('bank_account_no'))<span class="small muted">{{ __('Fill bank account in Settings') }}</span>@endif</td></tr>
    @foreach($dos as $d)
      <tr><td><input type="checkbox" name="docs[]" value="do:{{ $d->id }}" checked aria-label="DO"></td><td><strong>DO</strong> {{ $d->number }} · {{ $d->date->format('d M Y') }}</td><td>{!! $ok(true) !!} @if($d->status === 'signed')<span class="badge green">{{ __('Signed') }}</span>@endif</td><td><a href="{{ route('delivery.show', $d) }}">{{ __('Open document') }}</a></td></tr>
      @if($d->sj_number)<tr><td><input type="checkbox" name="docs[]" value="sj:{{ $d->id }}" aria-label="{{ __('Surat jalan') }}"></td><td><strong>{{ __('Surat jalan') }}</strong> {{ $d->sj_number }}</td><td>{!! $ok(true) !!}</td><td></td></tr>@endif
    @endforeach
    @if($dos->isEmpty())<tr><td></td><td><strong>DO</strong></td><td>{!! $ok(false) !!}</td><td class="small muted">{{ __('No DO for this invoice yet.') }}</td></tr>@endif
    @if($inv->project_id)
      @forelse($basts as $b)
        <tr><td><input type="checkbox" name="docs[]" value="bast:{{ $b->id }}" checked aria-label="BAST"></td><td><strong>BAST</strong> {{ $b->number }}</td><td>{!! $ok($b->status === 'signed') !!}</td><td><a href="{{ route('bast.show', $b) }}">{{ __('Open document') }}</a></td></tr>
      @empty
        <tr><td></td><td><strong>BAST</strong> <span class="muted small">{{ __('optional, only with installation / services') }}</span></td><td><span class="badge">{{ __('None') }}</span></td><td></td></tr>
      @endforelse
    @endif
  </tbody></table></div>
  <div class="card-body"><button class="btn primary">{{ __('Print ticked documents') }}</button></div>
</div>
</form>
<div class="card"><div class="card-head"><h2>{{ __('Files to attach') }}</h2><span class="muted small">{{ __('Download and send together with the printed documents.') }}</span></div>
  <div class="table-wrap"><table class="table"><tbody>
    @foreach(['faktur' => __('Faktur pajak (PDF from Coretax)'), 'po' => __('Customer PO (copy)'), 'do' => __('Signed DO (scan)'), 'bast' => __('Signed BAST (scan)'), 'other' => __('Other documents (e.g. bank account letter)')] as $g => $label)
      @continue($g === 'bast' && ! $inv->project_id)
      <tr><td style="width:40%"><strong>{{ $label }}</strong>@if($g === 'faktur' && $inv->faktur_no)<div class="mono small">{{ $inv->faktur_no }}</div>@endif</td>
        <td>@forelse($fileList($g) as $f)<div><a href="{{ route('attachments.show', $f['a']) }}" target="_blank">{{ $f['a']->original_name }}</a></div>@empty{!! $g === 'other' ? '<span class="muted">-</span>' : $ok(false) !!}@endforelse</td>
        <td>@if(in_array($g, ['faktur', 'other']))
          <form method="POST" action="{{ route('invoices.files', $inv) }}" enctype="multipart/form-data" class="filters">@csrf
            <input type="hidden" name="category" value="{{ $g === 'faktur' ? 'faktur_pajak' : 'other' }}">
            <input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png" aria-label="{{ __('File') }}"><button class="btn small">{{ __('Upload') }}</button>
          </form>
        @elseif($g === 'po' && $inv->salesOrder)<a class="small" href="{{ route('orders.show', $inv->salesOrder) }}">{{ __('Upload on the customer PO page') }}</a>
        @elseif($g === 'do' && $dos->isNotEmpty())<span class="small muted">{{ __('Upload on the DO page when signed') }}</span>
        @elseif($g === 'bast' && $basts->isNotEmpty())<span class="small muted">{{ __('Upload on the BAST page when signed') }}</span>@endif</td></tr>
    @endforeach
  </tbody></table></div>
</div>
@endsection
