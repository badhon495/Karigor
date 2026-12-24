<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empty means the standard two.
        Schema::table('admins', fn (Blueprint $table) => $table->string('header_tabs', 100)->nullable());
    }

    public function down(): void
    {
        Schema::table('admins', fn (Blueprint $table) => $table->dropColumn('header_tabs'));
    }
};
