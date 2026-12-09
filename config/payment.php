<?php

return [
    'default_gateway' => env('PAYMENT_DEFAULT_GATEWAY', 'stripe'),
    'gateways' => [
        'stripe' => [
            'label' => 'Stripe',
            'currencies' => ['USD', 'EUR', 'GBP'],
            'publishable_key' => env('STRIPE_KEY'),
            'secret_key' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        ],
        'paypal' => [
            'label' => 'PayPal',
            'currencies' => ['USD', 'EUR', 'GBP'],
            'client_id' => env('PAYPAL_CLIENT_ID'),
            'secret' => env('PAYPAL_SECRET'),
            'mode' => env('PAYPAL_MODE', 'sandbox'),
        ],
        'mollie' => [
            'label' => 'Mollie',
            'currencies' => ['EUR', 'GBP', 'USD'],
            'api_key' => env('MOLLIE_API_KEY'),
        ],
    ],
    'currencies' => [
        'USD' => ['name' => 'US Dollar', 'symbol' => '$', 'decimals' => 2],
        'EUR' => ['name' => 'Euro', 'symbol' => '€', 'decimals' => 2],
        'GBP' => ['name' => 'British Pound', 'symbol' => '£', 'decimals' => 2],
        'SAR' => ['name' => 'Saudi Riyal', 'symbol' => 'ر.س', 'decimals' => 2],
        'AED' => ['name' => 'UAE Dirham', 'symbol' => 'د.إ', 'decimals' => 2],
        'EGP' => ['name' => 'Egyptian Pound', 'symbol' => 'ج.م', 'decimals' => 2],
        'JOD' => ['name' => 'Jordanian Dinar', 'symbol' => 'د.أ', 'decimals' => 3],
    ],
];
