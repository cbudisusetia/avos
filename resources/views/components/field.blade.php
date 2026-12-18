@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'required' => false, 'options' => null, 'placeholder' => null, 'class' => ''])
@php
  $key = str_replace(['[', ']'], ['.', ''], $name);
  $current = old($key, $value);
  $id = 'f_'.str_replace(['[', ']', '.'], '_', $name);
@endphp
<div class="field {{ $class }} @error($key) has-error @enderror">
  <label for="{{ $id }}">{{ $label }}@if($required) <span aria-hidden="true" style="color:var(--red)">*</span>@endif</label>
  @if($type === 'textarea')
    <textarea id="{{ $id }}" name="{{ $name }}" @if($required) required @endif placeholder="{{ $placeholder }}" {{ $attributes }}>{{ $current }}</textarea>
  @elseif($type === 'select')
    <select id="{{ $id }}" name="{{ $name }}" @if($required) required @endif {{ $attributes }}>
      @unless($required)<option value="">-</option>@endunless
      @foreach($options as $optValue => $optLabel)
        <option value="{{ $optValue }}" @selected((string) $current === (string) $optValue)>{{ $optLabel }}</option>
      @endforeach
    </select>
  @else
    <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $current }}" @if($required) required @endif placeholder="{{ $placeholder }}" {{ $attributes }}>
  @endif
  @if($hint)<div class="hint">{{ $hint }}</div>@endif
  @error($key)<div class="error">{{ $message }}</div>@enderror
</div>
