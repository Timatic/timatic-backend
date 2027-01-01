<?php

return [
    'tenant_slug' => env('TENANT_SLUG'),
    'tenant_name' => env('TENANT_NAME'),
    'working_hours' => [
        'start' => '08:00',
        'end' => '18:00',
        'days' => [1, 2, 3, 4, 5],
    ],
    'entries_locked_after_days' => (int) env('ENTRIES_LOCKED_AFTER_DAYS', 10),
    'months_are_closed' => (bool) env('MONTHS_ARE_CLOSED', true),
    'month-end_closing_day_of_month' => 6,
    'extended_closing_day_of_month' => 15,
    'feature' => [
        'align_periods_to_month_start' => env('ALIGN_PERIODS_TO_MONTH_START', true),
        'budget_portal' => (bool) env('BUDGET_PORTAL_ENABLED', false),
    ],
    'account_management_mail_address' => env('ACCOUNT_MANAGEMENT_MAIL_ADDRESS'),
    'preferred_timezone' => 'Europe/Amsterdam',
    'default_hourly_rate' => env('DEFAULT_HOURLY_RATE'),
    'description_is_optional_with_ticket' => (bool) env('DESCRIPTION_IS_OPTIONAL_WITH_TICKET', false),
    'dev_api_key' => env('DEV_API_KEY'),
];
