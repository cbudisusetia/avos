<html><head><meta charset="utf-8"></head><body>
<table border="1">
  <tr><th colspan="{{ count($head) }}">{{ config('avos.company.name') }} · {{ $title }} · {{ now()->format('d/m/Y H:i') }}</th></tr>
  <tr>@foreach($head as $h)<th>{{ $h }}</th>@endforeach</tr>
  @foreach($rows as $r)<tr>@foreach($r as $c)<td @if(is_string($c) && preg_match('/^\d{6,}$/', $c)) style="mso-number-format:'\@'" @endif>{{ $c }}</td>@endforeach</tr>@endforeach
</table>
</body></html>
