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
        // Render sets DB_CONNECTION=pgsql with DATABASE_URL; Laravel's default pgsql block reads only DB_URL.
        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DATABASE_URL', env('DB_URL')),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],
    ],
];
