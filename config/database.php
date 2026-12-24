<?php

// Only what differs from Laravel's defaults. A postgres:// DATABASE_URL here also switches the driver to PostgreSQL.
return [
    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DATABASE_URL'),
            'database' => database_path('database.sqlite'),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            // Without these, two bookings at the same moment fail with "database is locked" instead of waiting.
            'busy_timeout' => 5000,
            'transaction_mode' => 'IMMEDIATE',
        ],
    ],
];
