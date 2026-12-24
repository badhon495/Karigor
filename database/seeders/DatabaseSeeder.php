<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\Appointment;
use App\Models\ContactIssue;
use App\Models\DayOff;
use App\Models\Mechanic;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Made-up data for the demo. Safe to run again: it never changes or deletes
 * anything, and only fills days that have no appointments yet.
 */
class DatabaseSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'demo@karigor.example';

    public const CUSTOMER_EMAIL = 'customer@karigor.example';

    public const PASSWORD = 'karigor-demo';

    private const MECHANICS = [
        ['Abdul Karim', 'Engine repair', 18],
        ['Farhana Yasmin', 'Diagnostics', 6],
        ['Jamal Uddin', 'Brakes and suspension', 15],
        ['Nasrin Sultana', 'Electrical systems', 9],
        ['Rafiqul Islam', 'Oil and regular service', 4],
        ['Shafiq Ahmed', 'Air conditioning', 11],
    ];

    private const PROBLEMS = [
        'Engine repair' => ['Loses power going uphill.', 'Knocking sound when the engine is cold.'],
        'Diagnostics' => ['Check engine light came on yesterday.', 'Uses more fuel than it did last month.'],
        'Brakes and suspension' => ['Brakes squeal at low speed.', 'Car pulls to the left when braking.'],
        'Electrical systems' => ['Battery is flat every morning.', 'Left headlight flickers.'],
        'Oil and regular service' => ['Oil and filter change.', 'Regular service before a long trip.'],
        'Air conditioning' => ['AC blows warm air.', 'Bad smell when the AC starts.'],
    ];

    /** What was done and the charge in taka, one pair for each problem above. */
    private const WORK = [
        'Engine repair' => [['Cleaned the fuel injectors', 3500], ['Replaced the timing chain tensioner', 9800]],
        'Diagnostics' => [['Replaced the oxygen sensor', 5200], ['Cleaned the air flow sensor', 1800]],
        'Brakes and suspension' => [['Replaced the front brake pads', 4200], ['Freed a stuck brake caliper', 2600]],
        'Electrical systems' => [['Replaced the battery', 8500], ['Repaired the headlight wiring', 1200]],
        'Oil and regular service' => [['Changed the oil and filter', 3800], ['Full service, brakes and fluids checked', 6500]],
        'Air conditioning' => [['Fixed a leak and refilled the gas', 4500], ['Replaced the cabin filter', 1500]],
    ];

    private const CUSTOMERS = [
        ['Tanvir Hossain', 'Road 7, Dhanmondi, Dhaka'],
        ['Sadia Rahman', 'Section 10, Mirpur, Dhaka'],
        ['Imran Chowdhury', 'Sector 4, Uttara, Dhaka'],
        ['Mehjabin Akter', 'Block C, Banani, Dhaka'],
        ['Rezaul Haque', 'Station Road, Tongi, Gazipur'],
        ['Nusrat Jahan', 'Green Road, Dhaka'],
        ['Arif Mahmud', 'Wari, Dhaka'],
        ['Lamia Kabir', 'Block B, Bashundhara, Dhaka'],
        ['Sohel Rana', 'Chashara, Narayanganj'],
        ['Tasnim Ferdous', 'Mohammadpur, Dhaka'],
        ['Mahbub Alam', 'Khilgaon, Dhaka'],
        ['Rumana Begum', 'Badda, Dhaka'],
        ['Kamrul Hasan', 'Savar, Dhaka'],
    ];

    /** One for each customer above. */
    private const CARS = [
        'Toyota Axio 2015', 'Honda Vezel 2017', 'Toyota Allion 2010', 'Nissan X-Trail 2016', 'Toyota Noah 2012', 'Suzuki Swift 2018', 'Mitsubishi Pajero 2009',
        'Honda Grace 2016', 'Toyota Probox 2014', 'Toyota Premio 2013', 'Hyundai Tucson 2019', 'Toyota Aqua 2017', 'Toyota Hiace 2011',
    ];

    private const ISSUES = [
        [1, 'Appointment Issue', 'I need to move my booking to next week but could not find how to change the date.', false],
        [4, 'Billing Problem', 'The receipt shows two oil filters. Only one was replaced.', false],
        [6, 'Service Quality', 'The brake noise came back two days after the repair.', false],
        [9, 'Other', 'Do you work on hybrid cars?', true],
        [11, 'Mechanic Complaint', 'My car was ready an hour later than promised and nobody called.', true],
    ];

    private User $customer;

    public function run(): void
    {
        Admin::firstOrCreate(['email' => self::ADMIN_EMAIL], ['name' => 'Demo Admin', 'password' => self::PASSWORD]);
        // The demo customer account belongs to the first customer below.
        $this->customer = User::firstOrCreate(['email' => self::CUSTOMER_EMAIL], [
            'name' => self::CUSTOMERS[0][0], 'password' => self::PASSWORD, 'phone' => $this->phone(0), 'address' => self::CUSTOMERS[0][1],
            'car_model' => self::CARS[0], 'car_license' => 'DHAKA METRO-GA-11-1200', 'car_engine' => 'DEMO-40100',
        ]);

        $mechanics = collect(self::MECHANICS)->map(fn ($m) => Mechanic::firstOrCreate(
            ['name' => $m[0]], ['specialty' => $m[1], 'experience' => $m[2]]
        ));

        // Not further ahead, or the demo customers reach the limit for one phone number and cannot book.
        foreach (range(-7, 4) as $offset) {
            $this->fillDay(today()->addDays($offset)->toDateString(), $mechanics);
        }

        if (DayOff::doesntExist()) {
            DayOff::create(['starts_on' => today()->addDays(14)->toDateString(), 'ends_on' => today()->addDays(14)->toDateString(), 'reason' => 'yearly stock count']);
            DayOff::create(['mechanic_id' => $mechanics->last()->id, 'starts_on' => today()->addDays(11)->toDateString(), 'ends_on' => today()->addDays(13)->toDateString(), 'reason' => 'Family wedding']);
        }

        if (ContactIssue::doesntExist()) {
            foreach (self::ISSUES as $i => [$customer, $type, $text, $resolved]) {
                $issue = new ContactIssue([
                    'user_name' => self::CUSTOMERS[$customer][0],
                    'phone' => $this->phone($customer),
                    'problem_type' => $type,
                    'problem_description' => $text,
                    'resolved_at' => $resolved ? now()->subDay() : null,
                ]);
                $issue->created_at = now()->subDays($i + 1)->subMinutes(47 * $i);
                $issue->save();
            }
        }
    }

    private function fillDay(string $date, $mechanics): void
    {
        if (Appointment::where('appointment_date', $date)->exists()) {
            return;
        }

        // Seeded by date, so every run of the demo looks the same for a given day.
        mt_srand(crc32($date));
        $free = $mechanics->where('is_active', true)->crossJoin(array_keys(Appointment::TIME_SLOTS))->all();
        shuffle($free);
        $customers = array_keys(self::CUSTOMERS);
        shuffle($customers);
        // Fewer customers than appointments, so some need several specialists. Never two at the same time.
        $customers = array_slice($customers, 0, 9);
        $busy = [];

        foreach (array_slice($free, 0, mt_rand(8, 13)) as $i => [$mechanic, $slot]) {
            $c = collect($customers)->sortBy(fn ($c, $k) => ($k - $i + 18) % 9)->first(fn ($c) => ! isset($busy[$c][$slot]));
            $busy[$c][$slot] = true;
            $problem = $i % 2;
            [$work, $price] = self::WORK[$mechanic->specialty][$problem] ?? [null, null];
            $status = $this->status($date, $slot);
            $done = in_array($status, ['ready', 'collected']);
            Appointment::create([
                'name' => self::CUSTOMERS[$c][0],
                'address' => self::CUSTOMERS[$c][1],
                'phone' => $this->phone($c),
                'car_model' => self::CARS[$c],
                'car_license' => 'DHAKA METRO-GA-'.(11 + $c).'-'.(1200 + $c * 37),
                'car_engine' => 'DEMO-'.(40100 + $c * 113),
                'appointment_date' => $date,
                'mechanic_id' => $mechanic->id,
                'time_slot' => $slot,
                'problem' => self::PROBLEMS[$mechanic->specialty][$problem] ?? null,
                'status' => $status,
                'work_done' => $done ? $work : null,
                'price' => $done ? $price : null,
                'user_id' => $c === 0 ? $this->customer->id : null,
            ]);
        }
        mt_srand();
    }

    /** Past jobs are collected, and today's follow the clock. */
    private function status(string $date, string $slot): string
    {
        $hours = Carbon::parse($date)->setTime(Appointment::TIME_SLOTS[$slot], 0)->diffInHours(now());

        return match (true) {
            $hours < 0 => 'booked',
            $hours < 2 => 'working',
            $hours < 5 => 'ready',
            default => 'collected',
        };
    }

    /** 010 is not a mobile prefix in Bangladesh, so these reach nobody. */
    private function phone(int $customer): string
    {
        return '0100000'.str_pad((string) ($customer + 1), 4, '0', STR_PAD_LEFT);
    }
}
