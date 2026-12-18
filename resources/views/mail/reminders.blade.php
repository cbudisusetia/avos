<!doctype html>
<html><body style="font-family:Arial,sans-serif;color:#0B2545;background:#F7F9FC;padding:20px">
<div style="max-width:640px;margin:auto;background:#fff;border:1px solid #E3E8F0;border-radius:10px;padding:24px">
  <h2 style="margin:0 0 4px;color:#0352CC">AVOS</h2>
  <p style="margin:0 0 16px;color:#55606E">{{ __('Hello :name, these need attention today:', ['name' => $name]) }}</p>
  <table style="width:100%;border-collapse:collapse;font-size:14px">
    @foreach($items as $it)
      <tr><td style="padding:8px;border-top:1px solid #E3E8F0;width:140px;color:{{ $it['urgent'] ? '#C62828' : '#55606E' }}"><strong>{{ $it['label'] }}</strong></td>
        <td style="padding:8px;border-top:1px solid #E3E8F0">@if($it['url'])<a href="{{ $it['url'] }}" style="color:#0352CC">{{ $it['title'] }}</a>@else{{ $it['title'] }}@endif<div style="color:#55606E;font-size:13px">{{ $it['detail'] }}</div></td></tr>
    @endforeach
  </table>
  <p style="margin-top:20px;font-size:12px;color:#55606E">{{ config('avos.company.name') }} · {{ __('Automatic message from AVOS.') }}</p>
</div>
</body></html>
