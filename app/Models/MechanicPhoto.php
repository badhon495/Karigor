<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MechanicPhoto extends Model
{
    protected $primaryKey = 'mechanic_id';

    public $incrementing = false;

    protected $fillable = ['type', 'data'];
}
