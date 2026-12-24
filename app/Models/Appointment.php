<?php

namespace App\Models;

use App\Mail\AppointmentUpdate;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class Appointment extends Model
{
    /** Stored label => hour the slot starts. */
    public const TIME_SLOTS = [
        '8:00 – 10:00 AM' => 8,
        '10:00 – 12:00 PM' => 10,
        '1:00 – 3:00 PM' => 13,
        '3:00 – 5:00 PM' => 15,
    ];

    public const MAX_PER_DAY = 4;

    /** Upcoming, over all days: two cars for a whole day. */
    public const MAX_PER_PHONE = 8;

    /** Bookings a day. Not lower, because many mobile customers share one address. */
    public const MAX_PER_CONNECTION = 10;

    /** Kept short, so a mistyped year does not become a booking nobody sees. */
    public const MAX_DAYS_AHEAD = 60;

    /** The columns that together must be unique in the database. */
    public const ONE_CAR_PER_SLOT = ['appointment_date', 'mechanic_id', 'time_slot'];

    public const STATUSES = [
        'booked' => 'Booked',
        'working' => 'In progress',
        'ready' => 'Ready to collect',
        'collected' => 'Collected',
    ];

    protected $attributes = ['status' => 'booked'];

    protected $fillable = [
        'name',
        'address',
        'phone',
        'email',
        'user_id',
        'car_model',
        'car_license',
        'car_engine',
        'mechanic_id',
        'appointment_date',
        'time_slot',
        'problem',
        'status',
        'work_done',
        'price',
        'reminded_at',
        'source',
    ];

    protected function casts(): array
    {
        return ['price' => 'integer', 'reminded_at' => 'datetime'];
    }

    public function mechanic()
    {
        return $this->belongsTo(Mechanic::class);
    }

    /** Digits only, with Bangladesh's +880 written as a leading 0, also when typed +880 0. */
    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/^(00)?8800?/', '0', preg_replace('/\D/', '', $phone));
    }

    protected function phone(): Attribute
    {
        return Attribute::set(fn (string $value) => self::normalizePhone($value));
    }

    protected function carEngine(): Attribute
    {
        return Attribute::set(fn (string $value) => mb_strtoupper($value));
    }

    /** Letters and digits only, so spacing, dashes and case do not matter. */
    private static function plain(string $value): string
    {
        return mb_strtoupper((string) preg_replace('/[^\p{L}\p{M}\p{N}]/u', '', $value));
    }

    public function hasLicense(string $license): bool
    {
        return self::plain($license) !== '' && self::plain($license) === $this->carKey();
    }

    public function carKey(): string
    {
        return self::plain($this->car_license);
    }

    /** Null for filler such as "unknown" or "1500cc", which would make strangers' cars look like one. */
    private static function engineKey(string $engine): ?string
    {
        $key = self::plain($engine);

        return strlen($key) >= 7 && preg_match_all('/\d/', $key) >= 3 ? $key : null;
    }

    /** Whatever the spacing or case. $job's own row always counts, even with a licence like "---". */
    public function isSameCar(self $job): bool
    {
        $engine = self::engineKey($job->car_engine);

        return $this->is($job) || $this->hasLicense($job->car_license) || ($engine !== null && $engine === self::engineKey($this->car_engine));
    }

    /** A car can only be with one mechanic at a time. Call while holding the day lock. */
    public static function carIsBusy(string $date, string $slot, string $license, string $engine, ?int $ignoreId = null): bool
    {
        return self::where('appointment_date', $date)
            ->where('time_slot', $slot)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['id', 'car_license', 'car_engine'])
            ->contains->isSameCar(new self(['car_license' => $license, 'car_engine' => $engine]));
    }

    /** One booking at a time per phone number, so its limit also holds across different days. */
    public static function lockPhone(string $phone, \Closure $change): mixed
    {
        return Cache::lock('phone-'.self::normalizePhone($phone), 15)->block(5, $change);
    }

    /** Runs $change in a transaction, one at a time per day, so checks and saves cannot interleave. */
    public static function lockDay(string $date, \Closure $change): mixed
    {
        return Cache::lock('booking-'.$date, 10)->block(5, fn () => DB::transaction($change));
    }

    /** Moves the appointment and tells the customer. Returns why it cannot move, or null when it did. */
    public function move(string $date, int $mechanicId, string $slot, bool $byCustomer = false): ?string
    {
        $error = self::lockDay($date, function () use ($date, $mechanicId, $slot, $byCustomer) {
            Mechanic::lockForUpdate()->findOrFail($mechanicId);
            // It may have been cancelled since the page was opened.
            $this->refresh();
            $sameDay = $this->appointment_date === $date && $this->mechanic_id === $mechanicId;

            $error = match (true) {
                // The workshop may have started it while this waited for the lock.
                $byCustomer && ! $this->isUpcoming() => 'Work on this car has started. Call the workshop to change it.',
                ! $sameDay && DayOff::covers($date, $mechanicId) => 'That mechanic is not working that day. Choose another day or mechanic.',
                self::carIsBusy($date, $slot, $this->car_license, $this->car_engine, $this->id) => 'This car is with another mechanic at that time. Choose another time.',
                default => self::conflict($mechanicId, $date, $slot, $this->id),
            };
            if (! $error) {
                $this->fill(['appointment_date' => $date, 'mechanic_id' => $mechanicId, 'time_slot' => $slot]);
                if ($this->isDirty('appointment_date')) {
                    $this->reminded_at = null;
                }
                $this->save();
                $this->unsetRelation('mechanic');
            }

            return $error;
        });

        if (! $error && $this->wasChanged() && $this->isUpcoming()) {
            self::emailCustomers(collect([$this]), 'changed');
        }

        return $error;
    }

    /**
     * Makes the database itself refuse two cars for one mechanic at one time. Safe to run again.
     * Returns the double bookings that stand in the way, one line each.
     */
    public static function preventDoubleBookings(): Collection
    {
        if (Schema::hasIndex('appointments', self::ONE_CAR_PER_SLOT, 'unique')) {
            return collect();
        }

        $doubles = DB::table('appointments')->whereNotNull('time_slot')
            ->select(self::ONE_CAR_PER_SLOT)->groupBy(self::ONE_CAR_PER_SLOT)->havingRaw('count(*) > 1')
            ->orderBy('appointment_date')->get()
            ->map(fn ($d) => "{$d->appointment_date}, {$d->time_slot}, ".Mechanic::find($d->mechanic_id)?->name);
        if ($doubles->isNotEmpty()) {
            Log::warning('Double bookings found, so the database cannot prevent new ones yet. Move or delete the extra appointments, then run "php artisan appointments:protect".', $doubles->all());

            return $doubles;
        }

        Schema::table('appointments', function (Blueprint $table) {
            $table->unique(self::ONE_CAR_PER_SLOT);
            // The new index starts with the same columns.
            if (Schema::hasIndex('appointments', ['appointment_date', 'mechanic_id'])) {
                $table->dropIndex(['appointment_date', 'mechanic_id']);
            }
        });

        return $doubles;
    }

    /** Sent after the response, so a slow or broken mail server never affects the booking. */
    public static function emailCustomers(Collection $appointments, string $event): void
    {
        defer(fn () => self::sendEmails($appointments, $event));
    }

    /** One email per address and car, because the email names the car once. Returns the appointments whose email went out. */
    public static function sendEmails(Collection $appointments, string $event): Collection
    {
        return $appointments->whereNotNull('email')->groupBy(fn ($a) => $a->email.' '.$a->carKey())->filter(fn ($theirs) => rescue(function () use ($theirs, $event) {
            Mail::to($theirs->first()->email)->send(new AppointmentUpdate($theirs, $event));

            return true;
        }, false))->flatten(1);
    }

    /** A link to the visit page that works without a login. Signed without the host, so it suits emails too. */
    public static function visitUrl(Collection $appointments, string $route = 'visit'): string
    {
        return URL::signedRoute($route, ['ids' => $appointments->pluck('id')->sort()->implode(',')], absolute: false);
    }

    public function changeUrl(): string
    {
        return route('appointment.change', $this->id, false);
    }

    /** The account that booked it, or one with the same phone number and email if nobody was logged in. User::allAppointments() must match. */
    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === null
            ? $this->email !== null && $this->email === $user->email && $this->phone === $user->phone
            : $this->user_id === $user->id;
    }

    /** Everyone else calls or emails the workshop. */
    public function canBeChangedBy(?User $user): bool
    {
        return $user !== null && $this->isOwnedBy($user) && $this->isUpcoming();
    }

    public static function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.self::lastDate()];
    }

    public static function dateMessages(): array
    {
        return [
            'appointment_date.after_or_equal' => 'Choose today or a later date.',
            'appointment_date.before_or_equal' => 'Bookings open '.self::MAX_DAYS_AHEAD.' days ahead. Choose an earlier date.',
        ];
    }

    public static function lastDate(): string
    {
        return today()->addDays(self::MAX_DAYS_AHEAD)->toDateString();
    }

    /**
     * The requested date if it can be booked, otherwise the next day with a free slot, and the board for it.
     *
     * @return array{0: string, 1: Collection}
     */
    public static function bookableBoard(mixed $date, ?int $ignoreId = null): array
    {
        if (validator(['date' => $date], ['date' => self::dateRules()])->passes()) {
            return [$date, Mechanic::board($date, $ignoreId)];
        }

        // Two weeks is far enough: if all of it is full, today is as good as any day to show.
        $today = today()->toDateString();
        $lastSlot = array_key_last(self::TIME_SLOTS);
        for ($day = today(); $day->lt(today()->addWeeks(2)); $day = $day->addDay()) {
            $date = $day->toDateString();
            if (self::slotHasStarted($date, $lastSlot)) {
                continue;
            }
            $board = Mechanic::board($date, $ignoreId);
            if ($board->contains(fn ($m) => $m->open_slots !== [])) {
                return [$date, $board];
            }
        }

        return [$today, Mechanic::board($today, $ignoreId)];
    }

    /** Cancels those still to come and returns the flash message for the customer. */
    public static function cancel(Collection $appointments): array
    {
        $upcoming = $appointments->filter->isUpcoming()->values();
        if ($upcoming->isEmpty()) {
            return ['error' => 'That appointment can no longer be cancelled here. Call the workshop instead.'];
        }

        self::destroy($upcoming->modelKeys());
        self::emailCustomers($upcoming, 'cancelled');

        return ['success' => $upcoming->count() === 1
            ? 'Appointment cancelled. The time is free for someone else.'
            : $upcoming->count().' appointments cancelled. The times are free for someone else.'];
    }

    public function isUpcoming(): bool
    {
        return $this->status === 'booked' && isset(self::TIME_SLOTS[$this->time_slot]) && ! self::slotHasStarted($this->appointment_date, $this->time_slot);
    }

    /** Still to come, or in the workshop and not collected yet. */
    public function isCurrent(): bool
    {
        return in_array($this->status, ['working', 'ready'])
            || ($this->status === 'booked' && $this->appointment_date >= today()->toDateString());
    }

    /** Other jobs for the same car, found by licence or engine number. */
    public function carHistory(): Collection
    {
        $engine = self::engineKey($this->car_engine);

        return self::with('mechanic')
            ->where(fn ($q) => $q->whereKey($this->id)
                ->when($this->carKey() !== '', fn ($q) => $q->orWhere->likeLicense($this->car_license))
                ->when($engine, fn ($q) => $q->orWhereLike('car_engine', self::spaced($engine))))
            ->chronological('desc')->limit(200)->get()
            ->filter->isSameCar($this)
            ->values();
    }

    /** Any separators may stand between any two characters, so filter the result with hasLicense() or isSameCar(). */
    private static function spaced(string $key): string
    {
        return '%'.implode('%', mb_str_split($key)).'%';
    }

    public function scopeLikeLicense($query, string $license): void
    {
        $query->whereLike('car_license', self::spaced(self::plain($license)));
    }

    /** Not started, today or later. */
    public function scopeToCome($query): void
    {
        $query->where('status', 'booked')->where('appointment_date', '>=', today()->toDateString());
    }

    /** Orders by date, then by time of day. */
    public function scopeChronological($query, string $direction = 'asc'): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $cases = str_repeat('when ? then ? ', count(self::TIME_SLOTS));
        $bindings = collect(self::TIME_SLOTS)->flatMap(fn ($hour, $slot) => [$slot, $hour])->all();

        $query->orderBy('appointment_date', $direction)
            ->orderByRaw("case time_slot {$cases}else 0 end {$direction}", $bindings)
            ->orderBy('id', $direction);
    }

    public static function slotHasStarted(string $date, string $slot): bool
    {
        return Carbon::parse($date)->setTime(self::TIME_SLOTS[$slot], 0)->isPast();
    }

    /**
     * Why this mechanic cannot take the slot, or null if they can.
     * Call inside a transaction that holds a lock on the mechanic row.
     */
    public static function conflict(int $mechanicId, string $date, string $slot, ?int $ignoreId = null): ?string
    {
        $booked = self::where('mechanic_id', $mechanicId)
            ->where('appointment_date', $date)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->pluck('time_slot');

        return match (true) {
            $booked->contains($slot) => 'That time is already taken. Choose another one.',
            $booked->count() >= self::MAX_PER_DAY => 'This mechanic is fully booked for that day. Choose another day or mechanic.',
            default => null,
        };
    }
}
