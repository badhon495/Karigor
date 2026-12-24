<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'address',
        'car_model',
        'car_license',
        'car_engine',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** One spelling for each number, so it can be searched and is unique. */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (string $value) => Appointment::normalizePhone($value));
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    /** Booked while logged in, or without logging in but with this phone number and email. Appointment::isOwnedBy() must match. */
    public function allAppointments(): Builder
    {
        return Appointment::where(fn (Builder $q) => $q
            ->where('user_id', $this->id)
            ->when($this->phone, fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q
                ->whereNull('user_id')->where('phone', $this->phone)->where('email', $this->email))));
    }

    /** What the forms fill in. Accounts from before sign-up asked for details have no phone, so those use the last booking. */
    public function knownDetails(): array
    {
        $fields = ['name', 'phone', 'email', 'address', 'car_model', 'car_license', 'car_engine'];
        $last = $this->phone === null ? $this->appointments()->latest('id')->first($fields)?->only($fields) : null;

        return array_filter($last ?? []) + $this->only($fields);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
