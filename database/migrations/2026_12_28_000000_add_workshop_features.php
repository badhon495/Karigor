<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('status', 20)->default('booked');
            $table->string('work_done', 500)->nullable();
            $table->unsignedInteger('price')->nullable();
            $table->timestamp('reminded_at')->nullable();
        });

        // No mechanic means the whole workshop is closed.
        Schema::create('days_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mechanic_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->index();
            $table->string('reason', 100)->nullable();
            $table->timestamps();
        });

        // In the database, because many hosts erase uploaded files on every deploy.
        Schema::create('mechanic_photos', function (Blueprint $table) {
            $table->foreignId('mechanic_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->mediumText('data');
            $table->timestamps();
        });

        Schema::create('admin_logs', function (Blueprint $table) {
            $table->id();
            $table->string('admin_name', 191);
            $table->string('action', 500);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_logs');
        Schema::dropIfExists('mechanic_photos');
        Schema::dropIfExists('days_off');
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn(['status', 'work_done', 'price', 'reminded_at']));
    }
};
