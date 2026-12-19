@extends('layouts.app')
@section('title', $bast->number)
@section('content')
@php $p = $bast->project; $canSign = auth()->user()->isSuperuser() || $p->pm_user_id === auth()->id(); @endphp
<div class="page-head">
  <div class="grow"><h1>BAST <span class="mono">{{ $bast->number }}</span> @include('partials.doc-status', ['status' => $bast->status])</h1>
    <div class="sub"><a class="mono" href="{{ route('projects.show', $p) }}">{{ $p->code }}</a> · {{ $p->name }} · {{ $p->customer->name }} · {{ $bast->date->format('d M Y') }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('bast.print', $bast) }}" target="_blank">{{ __('Print / PDF') }}</a></div>
</div>
<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Scope of work') }}</h2></div><div class="card-body">
    @forelse($bast->scope_items ?? [] as $item)<div>✓ {{ $item }}</div>@empty<span class="muted">-</span>@endforelse
    <div class="muted small" style="margin-top:8px">{{ $bast->site }} · {{ $bast->type_of_work }} · {{ $bast->customer_signer_name }} {{ $bast->customer_signer_title }}</div>
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Signed BAST') }}</h2></div><div class="card-body stack">
    @if($bast->status === 'signed')<div class="alert info">{{ __('Signed :date. Warranty of the delivered units starts on this date.', ['date' => $bast->signed_date->format('d M Y')]) }}</div>@endif
    @foreach($bast->attachments as $a)<div><a href="{{ route('attachments.show', $a) }}" target="_blank">{{ $a->original_name }}</a></div>@endforeach
    @if($canSign && $bast->status !== 'cancelled')
    <form method="POST" action="{{ route('bast.sign', $bast) }}" enctype="multipart/form-data" class="form-grid">@csrf
      <x-field name="signed_date" type="date" :label="__('Signed on')" :value="$bast->signed_date?->toDateString() ?? now()->toDateString()" required/>
      <x-field name="file" type="file" :label="__('Signed BAST scan')"/>
      <div><button class="btn small primary">{{ __('Mark as signed') }}</button></div>
    </form>
    @endif
  </div></div>
</div>
@include('partials.notes', ['model' => $bast, 'type' => 'bast'])
@endsection
