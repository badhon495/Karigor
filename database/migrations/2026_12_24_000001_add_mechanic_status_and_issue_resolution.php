<?php

use App\Models\Appointment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mechanics', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
        Schema::table('contact_issues', fn (Blueprint $table) => $table->timestamp('resolved_at')->nullable());

        // Phone numbers used to be stored as typed. Tracking now compares digits only.
        DB::table('appointments')->select('id', 'phone')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $phone = Appointment::normalizePhone($row->phone);
                if ($phone !== '' && $phone !== $row->phone) {
                    DB::table('appointments')->where('id', $row->id)->update(['phone' => $phone]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('mechanics', fn (Blueprint $table) => $table->dropColumn('is_active'));
        Schema::table('contact_issues', fn (Blueprint $table) => $table->dropColumn('resolved_at'));
    }
};
