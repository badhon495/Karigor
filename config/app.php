<?php

// Only what differs from Laravel's defaults, in vendor/laravel/framework/config. The other settings come from .env.
return [
    'demo' => (bool) env('DEMO_DATA', false),
    'url' => env('APP_URL', env('RENDER_EXTERNAL_URL', 'http://localhost')),
    // Where customers without an account ask for changes.
    'phone' => env('WORKSHOP_PHONE', '01000-000000'),
    'email' => env('WORKSHOP_EMAIL', 'workshop@karigor.example'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Dhaka'),
];
