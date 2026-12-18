@extends('layouts.app')
@section('title', __('Coretax export'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Coretax export') }}</h1><div class="sub">{{ __('Faktur keluaran as XML for import in Coretax (DPP nilai lain 11/12, PPN 12%). Compare with the latest DJP template before the first upload.') }}</div></div></div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="month" name="month" value="{{ $month }}" aria-label="{{ __('Month') }}">
    <select name="show" aria-label="{{ __('Show') }}"><option value="">{{ __('Not exported yet') }}</option><option value="all" @selected(request('show') === 'all')>{{ __('All in month') }}</option></select>
    <button class="btn small">{{ __('Show') }}</button>
  </form></div>
  <form method="POST" action="{{ route('coretax.download') }}">@csrf
  <div class="table-wrap"><table class="table">
    <thead><tr><th></th><th>{{ __('Invoice') }}</th><th>{{ __('Date') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Code') }}</th><th class="num">DPP</th><th class="num">PPN</th><th>{{ __('Exported') }}</th><th>{{ __('Check') }}</th></tr></thead>
    <tbody>
    @forelse($invoices as $inv)
      @php $problems = $export->problems($inv); @endphp
      <tr>
        <td><input type="checkbox" name="ids[]" value="{{ $inv->id }}" @checked(! $problems && ! $inv->faktur_exported_at) aria-label="{{ $inv->number }}"></td>
        <td class="mono"><a href="{{ route('invoices.show', $inv) }}">{{ $inv->number }}</a></td>
        <td class="nowrap">{{ $inv->date->format('d M Y') }}</td>
        <td>{{ $inv->customer->name }}</td>
        <td>{{ $inv->faktur_code }}</td>
        <td class="num">{{ idr($inv->dpp) }}</td>
        <td class="num">{{ idr($inv->ppn) }}</td>
        <td class="small">{{ $inv->faktur_exported_at?->format('d M Y H:i') ?? '-' }}</td>
        <td class="small">@foreach($problems as $p)<div style="color:var(--red)">{{ $p }}</div>@endforeach @if(! $problems)<span class="badge green">OK</span>@endif</td>
      </tr>
    @empty
      <tr><td colspan="9" class="empty">{{ __('No invoices with faktur for this month.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if($invoices->isNotEmpty())<div class="card-body"><button class="btn primary">{{ __('Download XML for selected') }}</button></div>@endif
  </form>
</div>
@endsection
