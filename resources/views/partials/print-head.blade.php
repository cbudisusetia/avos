<div class="head">
  <div>
    <div class="co">{{ config('avos.company.name') }}</div>
    <div>{{ \App\Models\Setting::get('company_address') }}</div>
    @if(\App\Models\Setting::get('company_npwp'))<div>NPWP: {{ \App\Models\Setting::get('company_npwp') }}</div>@endif
  </div>
  <div><div class="title">{{ $title }}</div><div style="text-align:right;font-weight:700">{{ $number }}</div><div style="text-align:right">{{ $date->format('d F Y') }}</div></div>
</div>
