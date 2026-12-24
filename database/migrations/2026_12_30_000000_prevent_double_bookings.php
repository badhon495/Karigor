<?php

use App\Models\Appointment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Skipped, not failed, when old double bookings exist. "appointments:protect" adds it later.
        Appointment::preventDoubleBookings();
    }

    public function down(): void
    {
        if (Schema::hasIndex('appointments', Appointment::ONE_CAR_PER_SLOT, 'unique')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->index(['appointment_date', 'mechanic_id']);
                $table->dropUnique(Appointment::ONE_CAR_PER_SLOT);
            });
        }
    }
};
