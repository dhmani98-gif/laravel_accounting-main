<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('MOYASAR_ENABLED', false),
    'publishable_key' => env('MOYASAR_PUBLISHABLE_KEY', ''),
    'secret_key' => env('MOYASAR_SECRET_KEY', ''),
    'webhook_secret' => env('MOYASAR_WEBHOOK_SECRET', ''),
    'base_url' => rtrim((string) env('MOYASAR_BASE_URL', 'https://api.moyasar.com/v1'), '/'),
    'timeout' => (int) env('MOYASAR_TIMEOUT', 20),
];
