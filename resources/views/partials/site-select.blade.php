@php $siteNow = (string) old('site_id', $current); @endphp
    <div class="field @error('site_id') has-error @enderror">
      <label for="f_site_id">{{ $label }}</label>
      <select id="f_site_id" name="site_id" data-filter-by="{{ $filterBy }}" data-toggle-new="#new-site">
        <option value="">-</option>
        @foreach($customers as $c) @continue(! empty($onlyCustomer) && $c->id != $onlyCustomer) @foreach($c->sites as $s)
          <option value="{{ $s->id }}" data-parent="{{ $c->id }}" @selected($siteNow === (string) $s->id)>{{ $s->name }}@if($s->city) · {{ $s->city }}@endif</option>
        @endforeach @endforeach
        <option value="new" @selected($siteNow === 'new')>+ {{ __('New delivery site') }}</option>
      </select>
      <div class="hint">{{ __('Delivery sites of the chosen customer. Pick "+ New delivery site" to add one here.') }}</div>
      @error('site_id')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div id="new-site" class="full form-grid" @if($siteNow !== 'new') hidden @endif>
      <x-field name="new_site_name" :label="__('New site name')" :placeholder="__('e.g. Bali office')"/>
      <x-field name="new_site_address" type="textarea" :label="__('New site address')"/>
    </div>
