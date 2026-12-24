<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Logins now send lowercase emails, so stored ones must match. A clash is left for a person to sort out.
        foreach (['admins', 'users'] as $table) {
            foreach (DB::table($table)->get(['id', 'email']) as $row) {
                $email = mb_strtolower($row->email);
                if ($email !== $row->email && DB::table($table)->where('email', $email)->doesntExist()) {
                    DB::table($table)->where('id', $row->id)->update(['email' => $email]);
                }
            }
        }
    }

    public function down(): void
    {
        // The original capitals are not kept, and lowercase works everywhere.
    }
};
