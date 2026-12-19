<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /** key => validation rule */
    private const RULES = [
        'company_npwp' => 'nullable|string|max:30',
        'company_address' => 'nullable|string|max:500',
        'bank_name' => 'nullable|string|max:100',
        'bank_account_no' => 'nullable|string|max:50',
        'bank_account_name' => 'nullable|string|max:255',
        'bank_branch' => 'nullable|string|max:100',
        'bank_swift' => 'nullable|string|max:20',
        'ppn_rate' => 'required|numeric|min:0|max:100',
        'pph23_rate' => 'required|numeric|min:0|max:100',
        'pph22_rate' => 'required|numeric|min:0|max:100',
        'meterai_threshold' => 'required|integer|min:0',
        'supplier_po_approval_threshold' => 'required|integer|min:0',
        'cost_average_months' => 'required|integer|min:1|max:36',
        'min_margin_pct' => 'required|numeric|min:0|max:100',
        'margin_drop_alert_points' => 'required|numeric|min:0|max:100',
        'support_pct' => 'required|numeric|min:0|max:100',
        'cost_of_money_pct_month' => 'required|numeric|min:0|max:100',
        'doc_number_start' => 'required|integer|min:1',
        'doc_number_padding' => 'required|integer|min:1|max:5',
        'password_min_length' => 'required|integer|min:6|max:64',
        'lockout_attempts' => 'required|integer|min:3|max:50',
        'lockout_minutes' => 'required|integer|min:1|max:1440',
        'eta_reminder_days_before' => 'required|integer|min:0|max:30',
        'reminders_email_enabled' => 'required|in:0,1',
        'reminders_whatsapp_enabled' => 'required|in:0,1',
        'whatsapp_template_digest' => 'required|string|max:100',
    ];

    public function edit()
    {
        $values = collect(self::RULES)->mapWithKeys(fn ($r, $k) => [$k => Setting::get($k)]);

        return view('settings.edit', ['values' => $values, 'keys' => array_keys(self::RULES)]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(self::RULES);
        foreach ($data as $key => $value) {
            Setting::put($key, $value);
        }

        return back()->with('status', __('Settings saved.'));
    }
}
