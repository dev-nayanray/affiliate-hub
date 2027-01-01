<?php

use App\Adapters\AwinAdapter;
use App\Adapters\CjAdapter;
use App\Adapters\CsvAdapter;
use App\Adapters\ImpactAdapter;

return [
    // Currency every report is shown in. Amounts are always kept in the original currency too.
    'reporting_currency' => env('HUB_REPORTING_CURRENCY', 'USD'),

    // Keys for encrypting network credentials. Keep them OUT of the database and the repo.
    // Format: HUB_CREDENTIAL_KEYS="1:base64:xxxx,2:base64:yyyy" (highest version is used to encrypt).
    'credential_keys' => env('HUB_CREDENTIAL_KEYS'),

    // Adapters available per connection driver.
    'drivers' => [
        'awin' => AwinAdapter::class,
        'impact' => ImpactAdapter::class,
        'cj' => CjAdapter::class,
        'csv' => CsvAdapter::class,
    ],

    // Health thresholds.
    'health' => [
        'stale_after_hours' => (int) env('HUB_STALE_AFTER_HOURS', 36),
        'token_warning_days' => 14,
    ],

    'alerts' => [
        'mail_to' => env('HUB_ALERT_MAIL_TO'),
        'telegram_bot_token' => env('HUB_TELEGRAM_BOT_TOKEN'),
        'telegram_chat_id' => env('HUB_TELEGRAM_CHAT_ID'),
    ],

    // Error logs older than this are deleted by hub:prune.
    'error_log_days' => 30,
];
