<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Mechanic extends Model
{
    /** What customers ask for => name, the signs of it, and the specialties that handle it. */
    public const SERVICES = [
        'engine' => ['Engine repair', 'Loses power, knocks or overheats.', '/engine/i'],
        'brakes' => ['Brakes', 'Squeals, grinds or pulls to one side.', '/brake|suspension/i'],
        'electrical' => ['Electrical systems', 'Flat battery, dim lights or will not start.', '/electric/i'],
        'service' => ['Oil change', 'Regular service, or a check before a long trip.', '/\boil\b|service/i'],
        'diagnostics' => ['Diagnostics', 'A warning light is on and you don’t know why.', '/diagnos/i'],
        'cooling' => ['Air conditioning', 'Weak cooling, leaks or a bad smell.', '/air con|\bac\b/i'],
    ];

    protected $fillable = ['name', 'specialty', 'experience', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function photo()
    {
        return $this->hasOne(MechanicPhoto::class);
    }

    /** Set only for a specialty an admin added. */
    public function added()
    {
        return $this->belongsTo(Specialty::class, 'specialty', 'name');
    }

    /** Keys of the services this mechanic's specialty covers. One that an admin added, or that fits none, is also a service of its own. */
    public function services(): array
    {
        $known = array_keys(array_filter(self::SERVICES, fn ($s) => preg_match($s[2], (string) $this->specialty)));

        return $this->specialty && (! $known || $this->added) ? [...$known, 'other-'.Str::slug($this->specialty)] : $known;
    }

    /** What customers can ask for: the services above, then any other specialty these mechanics have. */
    public static function offered(Collection $mechanics): array
    {
        return self::SERVICES + $mechanics->filter(fn ($m) => $m->specialty)->sortBy('specialty', SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn ($m) => [Arr::last($m->services()) => [$m->specialty, (string) $m->added?->description]])->all();
    }

    /** Choices for the admin form: every specialty in use, plus the services no mechanic covers yet. */
    public static function specialties(): Collection
    {
        $mechanics = self::whereNotNull('specialty')->with('added')->get(['id', 'specialty']);
        // An added one, such as "Engine tuning", does not stand in for the standard "Engine repair".
        $covered = $mechanics->whereNull('added')->flatMap->services()->all();

        return $mechanics->pluck('specialty')
            ->merge(array_column(array_diff_key(self::SERVICES, array_flip($covered)), 0))
            ->unique(fn ($s) => mb_strtolower($s))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Every active mechanic with their open and booked slots for one date. $ignoreId is an appointment being moved. */
    public static function board(string $date, ?int $ignoreId = null): Collection
    {
        $booked = Appointment::where('appointment_date', $date)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['mechanic_id', 'time_slot'])->groupBy('mechanic_id');
        $off = DayOff::covering($date)->pluck('mechanic_id');
        $upcoming = array_filter(array_keys(Appointment::TIME_SLOTS), fn ($s) => ! Appointment::slotHasStarted($date, $s));

        return self::where('is_active', true)->with(['photo:mechanic_id,updated_at', 'added'])->orderBy('name')->get()
            ->each(function ($m) use ($booked, $off, $upcoming) {
                $m->is_off = $off->contains(fn ($id) => $id === null || (int) $id === $m->id);
                $m->booked_slots = $booked->get($m->id, collect())->pluck('time_slot')->all();
                $m->open_slots = $m->is_off || count($m->booked_slots) >= Appointment::MAX_PER_DAY
                    ? []
                    : array_values(array_diff($upcoming, $m->booked_slots));
            });
    }
}
