@php
$map = ['in_stock' => 'green', 'reserved' => 'blue', 'demo' => 'amber', 'loaned' => 'amber', 'in_service' => 'red', 'delivered' => '', 'written_off' => ''];
$labels = ['in_stock' => __('In warehouse'), 'reserved' => __('Reserved'), 'demo' => __('Demo'), 'loaned' => __('On loan'), 'in_service' => __('In service'), 'delivered' => __('Delivered'), 'written_off' => __('Written off')];
@endphp
<span class="badge {{ $map[$status] ?? '' }}">{{ $labels[$status] ?? $status }}</span>
