<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Leave for one mechanic, or a day the workshop is closed when mechanic_id is null. */
class DayOff extends Model
{
    protected $table = 'days_off';

    protected $fillable = ['mechanic_id', 'starts_on', 'ends_on', 'reason'];

    public function mechanic()
    {
        return $this->belongsTo(Mechanic::class);
    }

    public function scopeCovering($query, string $date): void
    {
        $query->where('starts_on', '<=', $date)->where('ends_on', '>=', $date);
    }

    public static function closure(string $date): ?self
    {
        return self::covering($date)->whereNull('mechanic_id')->first();
    }

    public static function covers(string $date, int $mechanicId): bool
    {
        return self::covering($date)->where(fn ($q) => $q->whereNull('mechanic_id')->orWhere('mechanic_id', $mechanicId))->exists();
    }
}
