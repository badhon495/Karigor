<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empty for accounts made before the form asked for them.
        Schema::table('users', function (Blueprint $table) {
            // Also a login, so no two accounts may share one.
            $table->string('phone', 20)->nullable()->unique();
            $table->string('address', 150)->nullable();
            $table->string('car_model', 60)->nullable();
            $table->string('car_license', 30)->nullable();
            $table->string('car_engine', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'address', 'car_model', 'car_license', 'car_engine']);
        });
    }
};
