<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A specialty an admin added, with the text customers see. The standard ones are in Mechanic::SERVICES. */
class Specialty extends Model
{
    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['name', 'description'];
}
