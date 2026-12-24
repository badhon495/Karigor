<?php

use App\Models\Admin;
use App\Models\Appointment;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// The password comes from ADMIN_PASSWORD when set (deploys), otherwise from a prompt.
Artisan::command('admin:create {email} {name=Admin}', function (string $email, string $name) {
    $email = mb_strtolower($email);
    if (Admin::where('email', $email)->exists()) {
        $this->info("Admin {$email} already exists. Nothing changed.");

        return 0;
    }

    $password = getenv('ADMIN_PASSWORD') ?: $this->secret('Password (at least 8 characters)');

    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 8) {
        $this->error('Give a valid email and a password of at least 8 characters.');

        return 1;
    }

    Admin::create(compact('name', 'email', 'password'));
    $this->info("Admin {$email} created.");

    return 0;
})->purpose('Create an admin account');

// The migration already does this, unless old double bookings were in the way.
Artisan::command('appointments:protect', function () {
    $doubles = Appointment::preventDoubleBookings();
    if ($doubles->isEmpty()) {
        $this->info('The database refuses double bookings.');

        return 0;
    }

    $this->warn('Move or delete the extra appointments at these times, then run this again:');
    $doubles->each(fn ($line) => $this->line($line));

    return 1;
})->purpose('Make the database refuse two appointments with one mechanic at one time');

// Marked once sent, so running it again does not send twice. Same-day bookings just had a confirmation.
Artisan::command('appointments:remind', function () {
    $sent = Appointment::sendEmails(Appointment::with('mechanic')
        ->where('appointment_date', today()->addDay()->toDateString())
        ->where('status', 'booked')->whereNotNull('email')->whereNull('reminded_at')
        ->where('created_at', '<', today())
        ->chronological()->get(), 'reminder');
    Appointment::whereKey($sent->pluck('id'))->update(['reminded_at' => now()]);
    $this->info("Reminders sent for {$sent->count()} appointments.");
})->purpose('Email customers the evening before their appointment');

// Several tries, in case the server was asleep at six.
Schedule::command('appointments:remind')->hourly()->between('18:00', '21:30');
