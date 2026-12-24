<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** A phone number or connection that cannot book online. */
class Block extends Model
{
    /** Addresses pass to other people, so a connection is not blocked forever. */
    public const CONNECTION_DAYS = 30;

    protected $fillable = ['type', 'value', 'note', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function scopeActive($query): void
    {
        $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public static function covers(string $phone, ?string $source): bool
    {
        return self::active()->whereIn('value', array_filter([$phone, $source]))->exists();
    }

    /**
     * Recognises a connection without storing its address. Null for an internal address: that is a proxy
     * in front of everybody, so limiting it would lock out every customer.
     */
    public static function connection(Request $request): ?string
    {
        $ip = (string) $request->ip();
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return null;
        }

        // One home or phone gets a whole IPv6 /64, so only its first half counts.
        $bytes = inet_pton($ip);

        return substr(hash_hmac('sha256', strlen($bytes) === 16 ? substr($bytes, 0, 8) : $bytes, config('app.key')), 0, 16);
    }
}
