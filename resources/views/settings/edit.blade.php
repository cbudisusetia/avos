@extends('layouts.app')
@section('title', __('Settings'))
@section('content')
@php
$groups = [
  __('Company') => ['company_npwp', 'company_address', 'bank_name', 'bank_branch', 'bank_account_no', 'bank_account_name', 'bank_swift'],
  __('Tax') => ['ppn_rate', 'pph23_rate', 'pph22_rate', 'meterai_threshold'],
  __('Approvals and margin') => ['supplier_po_approval_threshold', 'min_margin_pct', 'margin_drop_alert_points', 'cost_average_months', 'support_pct', 'cost_of_money_pct_month'],
  __('Document numbers') => ['doc_number_start', 'doc_number_padding'],
  __('Sign-in security') => ['password_min_length', 'lockout_attempts', 'lockout_minutes'],
  __('Reminders') => ['eta_reminder_days_before', 'reminders_email_enabled', 'reminders_whatsapp_enabled', 'whatsapp_template_digest'],
];
$labels = [
  'company_npwp' => __('Avitek NPWP'), 'company_address' => __('Company address'), 'bank_name' => __('Bank'), 'bank_branch' => __('Branch'), 'bank_swift' => __('SWIFT code'), 'bank_account_no' => __('Account number'), 'bank_account_name' => __('Account name'),
  'ppn_rate' => __('PPN %'), 'pph23_rate' => __('PPh 23 %'), 'pph22_rate' => __('PPh 22 %'), 'meterai_threshold' => __('Meterai needed above (IDR)'),
  'supplier_po_approval_threshold' => __('Supplier PO approval above (IDR)'), 'min_margin_pct' => __('Minimum margin % (amber warning)'), 'margin_drop_alert_points' => __('Alert when actual margin drops (points)'),
  'cost_average_months' => __('Average cost period (months)'), 'support_pct' => __('Post-sales support % of PO'), 'cost_of_money_pct_month' => __('Cost of money % per month'),
  'doc_number_start' => __('Running number starts at'), 'doc_number_padding' => __('Digits (zero padding)'),
  'password_min_length' => __('Minimum password length'), 'lockout_attempts' => __('Lock after failed attempts'), 'lockout_minutes' => __('Lock duration (minutes)'),
  'eta_reminder_days_before' => __('ETA reminder days before'),
  'reminders_email_enabled' => __('Send reminder emails (1 = on, 0 = off)'), 'reminders_whatsapp_enabled' => __('Send WhatsApp summary (1 = on, 0 = off)'), 'whatsapp_template_digest' => __('WhatsApp template name'),
];
@endphp
<div class="page-head"><div class="grow"><h1>{{ __('Settings') }}</h1><div class="sub">{{ __('Changes are logged in the audit log.') }}</div></div></div>
<form method="POST" action="{{ route('settings.update') }}" class="stack" style="max-width:900px">
  @csrf @method('PUT')
  @foreach($groups as $title => $keys)
    <div class="card"><div class="card-head"><h2>{{ $title }}</h2></div><div class="card-body form-grid">
      @foreach($keys as $key)
        <x-field :name="$key" :label="$labels[$key]" :value="$values[$key]" :type="$key === 'company_address' ? 'textarea' : (in_array($key, ['company_npwp', 'bank_name', 'bank_branch', 'bank_account_no', 'bank_account_name', 'bank_swift', 'whatsapp_template_digest']) ? 'text' : 'number')" step="any"/>
      @endforeach
    </div></div>
  @endforeach
  <div class="actions"><button class="btn primary">{{ __('Save settings') }}</button></div>
</form>
@endsection
