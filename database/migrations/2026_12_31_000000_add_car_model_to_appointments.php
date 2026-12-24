<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            // Empty for bookings made before the form asked for it.
            $table->string('car_model', 60)->nullable();
            $table->string('address', 191)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('appointments')->whereNull('address')->update(['address' => '']);
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('car_model');
            $table->string('address', 191)->nullable(false)->change();
        });
    }
};
