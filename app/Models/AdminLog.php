<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AdminLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['admin_name', 'action'];

    /** The name is copied, so the log still reads well after an admin is deleted. */
    public static function record(string $action): void
    {
        self::create([
            'admin_name' => Admin::find(session('admin_id'))->name ?? 'Unknown',
            'action' => Str::limit($action, 490),
        ]);
    }
}
