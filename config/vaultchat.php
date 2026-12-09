<?php

// VaultChat domain constants. All business thresholds are centralized here so
// no magic numbers leak into services, controllers, or components.
return [

    // Organization-scoped AES-256-CBC key for message bodies at rest.
    // Accepts a "base64:..." value or a raw 32-byte string.
    'encryption_key' => env('VAULTCHAT_ENCRYPTION_KEY'),

    // Hard caps enforced server-side (and reflected in the UI).
    'limits' => [
        'channel_members' => 200,
        'pins_per_channel' => 50,
        'message_chars' => 5000,
        'attachment_bytes' => 25 * 1024 * 1024, // 25 MB
        'csv_import_rows' => 1000,
        'export_messages' => 50000,
        'search_result_limit' => 200,
    ],

    // Authentication and account policy.
    'auth' => [
        'password_min_length' => 12,
        'password_history' => 5,            // generations of reuse prohibited
        'password_expiry_days' => 90,
        'max_failed_attempts' => 5,
        'lockout_minutes' => 30,
        'bcrypt_cost' => 12,
    ],

    // Messaging behavior.
    'messages' => [
        'edit_window_minutes' => 5,
        'tombstone_text' => 'message deleted',
        'delivery_max_attempts' => 3,
    ],

    // Presence / real-time timing constants.
    'presence' => [
        'inactivity_minutes' => 15,         // online -> away/offline threshold
        'sse_poll_fallback_seconds' => 3,
        'typing_ttl_seconds' => 6,
    ],

    // Retention policy: allowed windows in days; null means indefinite.
    'retention' => [
        'allowed_days' => [30, 90, 365],
        'indefinite' => null,
        'default_days' => 365,
    ],

    // Risk scanner actions.
    'risk' => [
        'action_flag' => 'flag',
        'action_suppress' => 'suppress',
    ],
];
