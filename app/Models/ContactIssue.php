<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactIssue extends Model
{
    protected $fillable = ['user_name', 'phone', 'problem_type', 'problem_description', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
