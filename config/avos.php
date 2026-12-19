<?php

/*
| AVOS (Avitek Operations Suite) business settings.
| Values under "defaults" can be overridden in the Settings screen (settings table).
*/

return [
    // Superusers must turn on two-step sign-in (authenticator app) before using AVOS.
    'require_2fa_superuser' => env('AVOS_REQUIRE_2FA_SUPERUSER', true),

    'company' => [
        'name' => 'PT Avion Visi Teknologi',
        'short' => 'Avitek',
        'doc_suffix' => 'AVT',
    ],

    'defaults' => [
        'ppn_rate' => 11,
        'pph23_rate' => 2,
        'pph22_rate' => 1.5,
        'meterai_threshold' => 5000000,
        'supplier_po_approval_threshold' => 1000000,
        'cost_average_months' => 6,
        'min_margin_pct' => 10,
        'margin_drop_alert_points' => 5,
        'support_pct' => 1.5,
        'cost_of_money_pct_month' => 1,
        'doc_number_start' => 1,
        'doc_number_padding' => 2,
        'password_min_length' => 6,
        'lockout_attempts' => 10,
        'lockout_minutes' => 15,
        'eta_reminder_days_before' => 3,
        'reminders_email_enabled' => 1,
        'reminders_whatsapp_enabled' => 0,
        'whatsapp_template_digest' => 'avos_daily_reminder',
        'company_npwp' => '1000000001344707',
        'company_address' => "District 8, Treasury Tower Lantai 6 Unit F\nJl. Jend. Sudirman Kav. 52-53, SCBD Lot 28\nJakarta Selatan 12190",
        'bank_name' => 'Bank Mandiri',
        'bank_branch' => 'Jakarta Sunter Permai',
        'bank_account_no' => '1200014655778',
        'bank_account_name' => 'PT Avion Visi Teknologi',
        'bank_swift' => 'BMRIIDJA',
    ],

    // WhatsApp Cloud API (Meta). Keep driver "log" until Meta Business is verified
    // and the utility template is approved in WhatsApp Manager.
    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'log'), // log | cloud_api
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v23.0'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'id'),
    ],

    'document_types' => ['QUO', 'PO', 'DO', 'PI', 'INV', 'BAST', 'GEN', 'RET', 'SJ'],

    /*
    | Permission map: permission => roles allowed. Superuser is always allowed.
    | Checked on the server for every request (middleware "can:" + User::canDo()).
    */
    'permissions' => [
        'users.manage' => [],
        'settings.manage' => [],
        'audit.view' => [],
        'approvals.decide' => [],

        'customers.view' => ['operations', 'sales', 'project_manager'],
        'customers.manage' => ['operations', 'sales'],
        'customers.tax' => ['operations'],
        'customers.merge' => [], // superuser only
        'suppliers.view' => ['operations', 'sales'],
        'suppliers.manage' => ['operations'],
        'products.view' => ['operations', 'sales', 'warehouse', 'project_manager'],
        'products.manage' => ['operations'],
        'products.cost' => ['operations', 'sales'], // warehouse never sees prices
        'brands.manage' => ['operations'],
        'warehouses.manage' => [],

        'stock.browse' => ['warehouse', 'operations'], // full stock list + serial search
        'stock.receive' => ['warehouse', 'operations'],
        'stock.adjust' => ['warehouse'],

        'quotations.manage' => ['sales'],
        'orders.manage' => ['sales', 'operations'],
        'projects.manage' => ['sales'],
        'purchasing.manage' => ['operations'],
        'imports.manage' => ['operations'],
        'delivery.manage' => ['operations', 'warehouse', 'project_manager'],
        'invoices.manage' => ['operations'],
        'payments.manage' => ['operations'],
        'faktur.export' => ['operations'],
        'service.manage' => ['operations', 'sales', 'project_manager'],
        'demo.manage' => ['sales', 'warehouse'],
        'fees.view_names' => [],
        'commission.view_all' => [],
    ],

    'roles' => [
        'superuser' => ['en' => 'Superuser', 'id' => 'Superuser'],
        'operations' => ['en' => 'Operations', 'id' => 'Operasional'],
        'sales' => ['en' => 'Sales', 'id' => 'Sales'],
        'warehouse' => ['en' => 'Warehouse', 'id' => 'Gudang'],
        'project_manager' => ['en' => 'Project manager', 'id' => 'Manajer proyek'],
    ],

    'product_categories' => [
        // code => [group, en, id, serial default, pph23 default]
        'hardware' => ['product', 'Hardware', 'Perangkat keras', true, false],
        'material' => ['product', 'Material', 'Material', false, false],
        'software_license' => ['product', 'Software license', 'Lisensi software', false, false],
        'professional_service' => ['service', 'Professional service / installation', 'Jasa profesional / instalasi', false, true],
        'maintenance' => ['service', 'Maintenance / managed service', 'Maintenance / managed service', false, true],
        'warranty_support' => ['service', 'Warranty / support', 'Garansi / support', false, true],
    ],
];
