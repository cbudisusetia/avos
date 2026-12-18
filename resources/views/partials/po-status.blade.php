@php
$map = ['draft' => '', 'pending_approval' => 'amber', 'rejected' => 'red', 'approved' => 'blue', 'sent' => 'blue', 'partial' => 'amber', 'received' => 'green', 'closed' => 'green', 'cancelled' => 'red'];
$labels = ['draft' => __('Draft'), 'pending_approval' => __('Waiting approval'), 'rejected' => __('Rejected'), 'approved' => __('Approved'), 'sent' => __('Sent'), 'partial' => __('Partly received'), 'received' => __('Received'), 'closed' => __('Closed'), 'cancelled' => __('Cancelled')];
@endphp
<span class="badge {{ $map[$status] ?? '' }}">{{ $labels[$status] ?? $status }}</span>
