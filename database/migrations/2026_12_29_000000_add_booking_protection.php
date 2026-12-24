<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A keyed hash of the visitor's address, never the address itself.
        Schema::table('appointments', fn (Blueprint $table) => $table->string('source', 16)->nullable()->index());

        Schema::create('blocks', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('value', 191)->unique();
            $table->string('note', 191);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocks');
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn('source');
        });
    }
};
