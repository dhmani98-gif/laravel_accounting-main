<?php

declare(strict_types=1);

return [
    'currency' => env('SAAS_CURRENCY', 'SAR'),
    'vat_rate' => (float) env('SAAS_VAT_RATE', 15.0),
    'trial_days' => (int) env('SAAS_TRIAL_DAYS', 14),
    'grace_period_days' => (int) env('SAAS_GRACE_PERIOD_DAYS', 5),
    'default_trial_plan' => env('SAAS_DEFAULT_TRIAL_PLAN', 'growth'),

    // Active UI languages shown in the product language switcher (Saudi/GCC focus)
    'ui_locales' => ['ar', 'en'],

    // Product module toggles (keep the SaaS focused and easy to support)
    'modules' => [
        'hr_enabled' => (bool) env('SAAS_MODULE_HR', false),
        'us_germany_tax_enabled' => (bool) env('SAAS_MODULE_US_DE_TAX', false),
    ],
];
