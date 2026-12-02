<?php

return [
    // Ed25519 (sodium). `php artisan focus:gen-keys` bilan yarating
    'lock_secret_key' => env('LOCK_SIGNING_SECRET_KEY'),
    'lock_public_key' => env('LOCK_SIGNING_PUBLIC_KEY'),

    'token_ttl_days' => (int) env('API_TOKEN_TTL_DAYS', 30),

    // Expo Push Service (mobil ilova Expo'da)
    'expo_push_url' => env('EXPO_PUSH_URL', 'https://exp.host/--/api/v2/push/send'),
    'expo_access_token' => env('EXPO_ACCESS_TOKEN'),

    'qr_slot_seconds' => 20,

    // Demo to'lov (Click/Payme imitatsiyasi). Haqiqiy merchant ulanganda BILLING_DEMO=false qiling.
    'billing_demo' => (bool) env('BILLING_DEMO', true),

    'defaults' => [
        'late_after_min' => 10,
        'lesson_start_window_min' => 15,
        'lock_hard_cap_min' => 240,
        'lock_grace_min' => 15,
        'max_whitelist_contacts' => 10,
        'photo_retention_days' => 90,
    ],

    'emergency_numbers' => ['101', '102', '103', '112'],
];
