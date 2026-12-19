@extends('layouts.app')
@section('title', __('New correction'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('New stock correction') }}</h1><div class="sub">{{ __('Serial products: list the missing and found serial numbers. Other products: enter the counted qty in the warehouse (free, reserved and demo units together).') }}</div></div></div>
<form method="POST" action="{{ route('stock-adjustments.store') }}" class="stack" style="max-width:1100px">@csrf
  <div class="card"><div class="card-body form-grid">
    <x-field name="date" type="date" :label="__('Count date')" :value="today()->toDateString()" required/>
    <x-field name="reason" :label="__('Reason')" required placeholder="{{ __('Stock opname December 2026') }}"/>
  </div></div>
  <div class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th class="num">{{ __('Counted qty (non-serial)') }}</th><th>{{ __('Missing serials') }}</th><th>{{ __('Found serials (not in AVOS)') }}</th></tr></thead>
    <tbody>
    @for($i = 0; $i < 10; $i++)
      <tr>
        <td><input type="text" name="rows[{{ $i }}][part_no]" value="{{ old("rows.$i.part_no") }}" list="parts" aria-label="{{ __('Part no.') }}" style="width:100%"></td>
        <td class="num"><input type="number" step="any" min="0" name="rows[{{ $i }}][counted]" value="{{ old("rows.$i.counted") }}" style="width:100px" aria-label="{{ __('Counted qty') }}"></td>
        <td><textarea name="rows[{{ $i }}][missing]" rows="1" aria-label="{{ __('Missing serials') }}">{{ old("rows.$i.missing") }}</textarea></td>
        <td><textarea name="rows[{{ $i }}][found]" rows="1" aria-label="{{ __('Found serials') }}">{{ old("rows.$i.found") }}</textarea></td>
      </tr>
    @endfor
    </tbody>
  </table></div>
  <div class="card-body muted small">{{ __('Separate several serial numbers with a space, comma or new line. Empty rows are ignored.') }}</div></div>
  <datalist id="parts">@foreach($products as $p)<option value="{{ $p->part_no }}">{{ $p->name }}{{ $p->is_serial_tracked ? ' (SN)' : '' }}</option>@endforeach</datalist>
  <x-field name="notes" type="textarea" :label="__('Notes')"/>
  <div class="actions"><button class="btn primary">{{ auth()->user()->isSuperuser() ? __('Correct stock') : __('Send for approval') }}</button><a class="btn" href="{{ route('stock-adjustments.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
