@php $triggers = ['order' => __('On order'), 'before_delivery' => __('Before delivery'), 'do' => __('DO issued'), 'bast' => __('BAST signed'), 'fixed_date' => __('Fixed date')]; @endphp
<div class="card"><div class="card-head"><h2 class="grow">{{ __('Payment terms') }}</h2><span class="muted small">{{ __('Must add up to 100%.') }}</span></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Label') }}</th><th style="width:100px">%</th><th>{{ __('Trigger') }}</th><th style="width:110px">{{ __('+ days') }}</th><th>DP</th></tr></thead>
    <tbody>
    @for($i = 0; $i < max(3, count($terms ?? [])); $i++)
      @php $t = old("pterms.$i", $terms[$i] ?? []); @endphp
      <tr>
        <td><input type="text" name="pterms[{{ $i }}][label]" value="{{ $t['label'] ?? '' }}" aria-label="{{ __('Label') }}"></td>
        <td><input type="number" step="any" min="0" max="100" name="pterms[{{ $i }}][percent]" value="{{ isset($t['percent']) ? +$t['percent'] : '' }}" aria-label="%"></td>
        <td><select name="pterms[{{ $i }}][trigger]" aria-label="{{ __('Trigger') }}"><option value="">-</option>@foreach($triggers as $k => $v)<option value="{{ $k }}" @selected(($t['trigger'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></td>
        <td><input type="number" min="0" name="pterms[{{ $i }}][offset_days]" value="{{ $t['offset_days'] ?? 0 }}" aria-label="{{ __('+ days') }}"></td>
        <td><input type="hidden" name="pterms[{{ $i }}][is_down_payment]" value="0"><input type="checkbox" name="pterms[{{ $i }}][is_down_payment]" value="1" @checked(! empty($t['is_down_payment'])) aria-label="DP"></td>
      </tr>
    @endfor
    </tbody>
  </table></div>
  @error('pterms')<div class="card-body"><div class="error" style="color:var(--red)">{{ $message }}</div></div>@enderror
</div>
