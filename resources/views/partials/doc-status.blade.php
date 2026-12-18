@php
$map = ['draft' => '', 'submitted' => 'amber', 'approved' => 'blue', 'rejected' => 'red', 'sent' => 'blue', 'won' => 'green', 'lost' => '', 'superseded' => '',
  'open' => 'blue', 'partial_delivered' => 'amber', 'delivered' => 'green', 'invoiced' => 'green', 'closed' => 'green', 'cancelled' => 'red',
  'active' => 'blue', 'implementation' => 'amber', 'bast_signed' => 'green', 'issued' => 'blue', 'signed' => 'green', 'partial' => 'amber', 'paid' => 'green', 'shipped' => 'blue', 'pending_approval' => 'amber', 'converted' => '', 'overdue' => 'red'];
$labels = ['draft' => __('Draft'), 'submitted' => __('Waiting approval'), 'approved' => __('Approved'), 'rejected' => __('Rejected'), 'sent' => __('Sent'), 'won' => __('Won'), 'lost' => __('Lost'), 'superseded' => __('Superseded'),
  'open' => __('Open'), 'partial_delivered' => __('Partly delivered'), 'delivered' => __('Delivered'), 'invoiced' => __('Invoiced'), 'closed' => __('Closed'), 'cancelled' => __('Cancelled'),
  'active' => __('Active'), 'implementation' => __('Implementation'), 'bast_signed' => __('BAST signed'), 'issued' => __('Issued'), 'signed' => __('Signed'), 'partial' => __('Partly paid'), 'paid' => __('Paid'), 'shipped' => __('Shipped'), 'pending_approval' => __('Waiting approval'), 'converted' => __('Converted to invoice'), 'overdue' => __('Overdue')];
@endphp
<span class="badge {{ $map[$status] ?? '' }}">{{ $labels[$status] ?? $status }}</span>
