<?php

namespace Tests\Feature;

use App\Mail\AppointmentUpdate;
use App\Models\Admin;
use App\Models\AdminLog;
use App\Models\Appointment;
use App\Models\Block;
use App\Models\DayOff;
use App\Models\Mechanic;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Rescheduling, days off, job status, invoices, reminders, photos and the admin log. */
class WorkshopTest extends TestCase
{
    use RefreshDatabase;

    private Mechanic $mechanic;

    private Mechanic $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2030-01-07 09:00:00');
        $this->mechanic = Mechanic::create(['name' => 'Rafiq', 'specialty' => 'Engine repair', 'experience' => 5]);
        $this->other = Mechanic::create(['name' => 'Shirin', 'specialty' => 'Brakes', 'experience' => 1]);
    }

    private function appointment(array $changes = []): Appointment
    {
        return Appointment::create($changes + [
            'name' => 'Karim', 'address' => 'Dhaka', 'phone' => '01712345678', 'car_model' => 'Toyota Axio', 'car_license' => 'DHA-1', 'car_engine' => '1001', 'email' => 'karim@example.com',
            'appointment_date' => '2030-01-08', 'mechanic_id' => $this->mechanic->id, 'time_slot' => '8:00 – 10:00 AM',
        ]);
    }

    private function asAdmin(): static
    {
        $admin = Admin::firstWhere('email', 'owner@example.com') ?? Admin::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'long-password']);

        return $this->withSession(['admin_id' => $admin->id, 'admin_hash' => $admin->password]);
    }

    private function form(array $changes = []): array
    {
        return $changes + [
            'name' => 'Karim', 'address' => 'Dhaka', 'phone' => '01712345678', 'car_model' => 'Toyota Axio', 'car_license' => 'DHA-1', 'car_engine' => '1001',
            'appointment_date' => '2030-01-08', 'slots' => [8 => $this->mechanic->id],
        ];
    }

    public function test_booking_leads_to_a_private_page_with_a_calendar_file(): void
    {
        $url = $this->post('/book-appointment', $this->form(['problems' => [8 => "Knocks; badly,\nwhen cold"]]))->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('Booked for Tuesday 8 January 2030')->assertSee('Rafiq');
        $this->get('/visit/'.Appointment::first()->id)->assertForbidden();
        $this->get(str_replace('/visit/1', '/visit/2', $url))->assertForbidden();

        $file = $this->get(Appointment::visitUrl(Appointment::all(), 'visit.calendar'))->assertOk()->getContent();
        $this->assertStringContainsString('DTSTART:20300108T020000Z', $file); // 8 AM in Dhaka
        $this->assertStringContainsString('Knocks\; badly\,\nwhen cold', $file);
        foreach (explode("\r\n", $file) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }
    }

    public function test_customers_can_move_their_own_appointment(): void
    {
        Mail::fake();
        $a = $this->appointment(['reminded_at' => now(), 'user_id' => $this->user()->id]);
        $this->appointment(['phone' => '018', 'car_license' => 'XX-1', 'car_engine' => 'X', 'appointment_date' => '2030-01-09', 'mechanic_id' => $this->other->id]);
        $this->actingAs(User::first())->get($a->changeUrl().'?date=2030-01-09')->assertOk()->assertSee('Save change');

        $move = fn (string $date, string $pick) => $this->put($a->changeUrl(), ['appointment_date' => $date, 'pick' => $pick]);
        $move('2030-01-09', "8-{$this->other->id}")->assertSessionHasErrors('pick'); // taken
        $move('2030-01-07', "8-{$this->mechanic->id}")->assertSessionHasErrors('pick'); // started
        $move('2030-01-09', '8-999')->assertSessionHasErrors('pick');
        $move('2030-01-09', 'x')->assertSessionHasErrors('pick');
        $move('2031-01-09', "8-{$this->mechanic->id}")->assertSessionHasErrors('appointment_date');
        $this->assertSame('2030-01-08', $a->fresh()->appointment_date);

        $move('2030-01-09', "10-{$this->other->id}")->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame(['2030-01-09', $this->other->id, '10:00 – 12:00 PM', null], [$a->appointment_date, $a->mechanic_id, $a->time_slot, $a->reminded_at]);
        Mail::assertSent(AppointmentUpdate::class, 1);

        $a->update(['status' => 'working']);
        $this->get($a->changeUrl())->assertForbidden();
    }

    public function test_days_off_cannot_be_booked(): void
    {
        $this->appointment();
        $this->asAdmin()->post('/admin/days-off', ['mechanic_id' => $this->mechanic->id, 'starts_on' => '2030-01-08', 'ends_on' => '2030-01-10'])
            ->assertSessionHas('error', 'Appointments already booked in those days: 1. They are unchanged, so move or delete them.');
        $this->post('/admin/days-off', ['starts_on' => '2030-01-12', 'ends_on' => '2030-01-11'])->assertSessionHasErrors('ends_on');
        $this->post('/admin/days-off', ['starts_on' => '2030-01-11', 'ends_on' => '2030-01-11', 'reason' => 'Victory Day'])->assertSessionHasNoErrors();

        $new = ['phone' => '01800000000', 'car_license' => 'XX-1', 'car_engine' => '2002'];
        $this->post('/book-appointment', $this->form($new + ['appointment_date' => '2030-01-10']))->assertSessionHasErrors('slots');
        $this->post('/book-appointment', $this->form($new + ['appointment_date' => '2030-01-11', 'slots' => [8 => $this->other->id]]))->assertSessionHasErrors('slots');
        $this->post('/book-appointment', $this->form($new + ['appointment_date' => '2030-01-10', 'slots' => [8 => $this->other->id]]))->assertSessionHasNoErrors();
        $this->get('/book-appointment?date=2030-01-11')->assertSee('Closed that day: Victory Day');

        // An admin cannot move a job onto leave either.
        $job = $this->appointment(['appointment_date' => '2030-01-20', 'car_engine' => '3003', 'car_license' => 'Y']);
        $this->put('/admin/update-appointment/'.$job->id, ['appointment_date' => '2030-01-09', 'mechanic_id' => $this->mechanic->id, 'time_slot' => '8:00 – 10:00 AM'])->assertSessionHas('error');
        $this->delete('/admin/days-off/'.DayOff::whereNull('mechanic_id')->value('id'))->assertSessionHas('success');
    }

    public function test_bookings_stop_sixty_days_ahead(): void
    {
        $this->post('/book-appointment', $this->form(['appointment_date' => '2030-03-08']))->assertSessionHasNoErrors();
        $this->post('/book-appointment', $this->form(['appointment_date' => '2030-03-09']))->assertSessionHasErrors('appointment_date');
    }

    public function test_job_status_and_charge_reach_the_customer(): void
    {
        Mail::fake();
        $a = $this->appointment();
        $b = $this->appointment(['time_slot' => '10:00 – 12:00 PM', 'mechanic_id' => $this->other->id]);
        $this->asAdmin()->put("/admin/update-job/{$a->id}", ['status' => 'ready', 'work_done' => 'New chain', 'price' => 1500])->assertSessionHasNoErrors();
        $this->put("/admin/update-job/{$b->id}", ['status' => 'collected', 'price' => 250]);
        $this->put("/admin/update-job/{$b->id}", ['status' => 'gone', 'price' => -1])->assertSessionHasErrors(['status', 'price']);
        Mail::assertSent(AppointmentUpdate::class, fn ($m) => $m->event === 'ready' && str_contains($m->render(), 'BDT 1,500'));
        Mail::assertSentCount(1);

        $invoice = $this->get("/admin/visit/{$a->id}")->headers->get('Location');
        $this->get($invoice)->assertSeeInOrder(['Invoice K-', 'New chain', 'Ready to collect', 'BDT 1,500', 'BDT 250', 'Total', 'BDT 1,750']);
        $this->get("/admin/car/{$a->id}")->assertOk()->assertSee('2 jobs, BDT 1,750 in total');

        // Work has started, so the customer can no longer cancel.
        $a->update(['user_id' => $this->user()->id]);
        $this->actingAs(User::first())->delete('/account/appointments', ['ids' => [$a->id]])->assertSessionHas('error');
    }

    public function test_reminders_go_out_once(): void
    {
        Mail::fake();
        $this->travelTo('2030-01-06 12:00:00');
        $this->appointment();
        $this->appointment(['appointment_date' => '2030-01-09']);
        $this->travelTo('2030-01-07 18:00:00');
        $this->appointment(['time_slot' => '1:00 – 3:00 PM']); // booked today: just got a confirmation
        $this->artisan('appointments:remind')->expectsOutput('Reminders sent for 1 appointments.');
        $this->artisan('appointments:remind')->expectsOutput('Reminders sent for 0 appointments.');
        Mail::assertSentCount(1);
    }

    public function test_the_day_view_and_every_admin_tab_load(): void
    {
        $this->appointment(['problem' => 'Knocks']);
        $this->mechanic->update(['is_active' => false]);
        $this->asAdmin()->get('/admin/dashboard?date=2030-01-08')->assertSeeInOrder(['Tuesday 8 January 2030', 'Rafiq', 'Karim', 'Knocks']);
        foreach (['appointments', 'issues', 'mechanics', 'days-off', 'admins', 'log'] as $tab) {
            $this->get('/admin/dashboard?tab='.$tab)->assertOk();
        }
        $this->get('/admin/dashboard?date[]=x')->assertOk();
    }

    public function test_mechanics_can_be_edited_with_a_photo(): void
    {
        $url = '/admin/mechanic/'.$this->mechanic->id;
        $data = ['name' => 'Rafiq Ahmed', 'specialty' => 'Engine repair', 'experience' => 6];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->asAdmin()->put($url, $data + ['photo' => UploadedFile::fake()->createWithContent('a.png', $png)])->assertSessionHasNoErrors();
        $this->get('/mechanic-photo/'.$this->mechanic->id)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/')->assertSee('Rafiq Ahmed')->assertSee('/mechanic-photo/'.$this->mechanic->id);
        // A real upload, because the fake one trusts the file name.
        $script = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($script, '<script>alert(1)</script>');
        $this->put($url, $data + ['photo' => new UploadedFile($script, 'a.png', 'image/png', null, true)])->assertSessionHasErrors('photo');
        $this->put($url, $data + ['remove_photo' => 1]);
        $this->get('/mechanic-photo/'.$this->mechanic->id)->assertNotFound();
        $this->assertTrue(AdminLog::where('admin_name', 'Owner')->where('action', 'Edited mechanic Rafiq Ahmed')->exists());
    }

    public function test_a_mechanic_can_be_added_with_a_photo_and_a_new_specialty(): void
    {
        $data = ['name' => 'Tania', 'specialty' => 'new', 'experience' => 3];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->asAdmin()->post('/admin/add-mechanic', $data)->assertSessionHasErrors('new_specialty');
        $this->post('/admin/add-mechanic', $data + ['new_specialty' => 'Tyres', 'photo' => UploadedFile::fake()->createWithContent('a.png', $png)])->assertSessionHasNoErrors();
        $tania = Mechanic::firstWhere('name', 'Tania');
        $this->assertSame('Tyres', $tania->specialty);
        $this->get('/mechanic-photo/'.$tania->id)->assertOk();

        // Typed again in other letters it is the same one, and a specialty from the list ignores the box.
        $this->post('/admin/add-mechanic', ['name' => 'Second', 'new_specialty' => 'tyres'] + $data);
        $this->post('/admin/add-mechanic', ['name' => 'Third', 'specialty' => 'Brakes', 'new_specialty' => 'Paint'] + $data);
        $this->assertSame(['Tyres', 'Brakes'], Mechanic::whereIn('name', ['Second', 'Third'])->orderBy('id')->pluck('specialty')->all());
        // Rafiq covers engines and Shirin brakes, so only the services nobody covers are added.
        $this->assertSame(['Air conditioning', 'Brakes', 'Diagnostics', 'Electrical systems', 'Engine repair', 'Oil change', 'Tyres'], Mechanic::specialties()->all());

        $this->get('/book-appointment?need[]=other-tyres')->assertSee('value="other-tyres" checked', false);
        $this->get('/')->assertSee('need[]=other-tyres', false);

        // A description is shown to customers, can be replaced by adding the specialty again, and is not lost by leaving it empty.
        $add = fn (string $name, ?string $text) => $this->post('/admin/add-mechanic', ['new_specialty' => $name, 'new_description' => $text] + $data);
        $add('tyres', 'Old text here')->assertSessionHasNoErrors();
        $add('Tyres', 'Punctures and <b>wobbling</b> wheels.');
        $add('Tyres', null);
        $add('Tyres', str_repeat('a', 121))->assertSessionHasErrors('new_description');
        foreach (['/', '/book-appointment'] as $page) {
            $this->get($page)->assertSee('Punctures and <b>wobbling</b> wheels.')->assertDontSee('Old text here');
        }

        // An added one that sounds like a standard service is offered by itself too. A standard one never appears twice.
        $add('Engine tuning', 'More power.');
        $this->mechanic->update(['specialty' => 'Brakes']);
        $this->assertContains('Engine repair', Mechanic::specialties());
        $add('new', null)->assertSessionHasErrors('new_specialty');
        $add('+-+', null)->assertSessionHasErrors('new_specialty');
        $add('engine repair', 'Ignored text.');
        $this->assertSame(['engine', 'other-engine-tuning'], Mechanic::firstWhere('specialty', 'Engine tuning')->services());
        $this->get('/book-appointment')->assertSee('More power.')->assertDontSee('Ignored text.')->assertDontSee('other-engine-repair');
    }

    public function test_changing_an_admin_password_ends_other_sessions(): void
    {
        $new = ['password' => 'new-long-password', 'password_confirmation' => 'new-long-password'];
        $this->asAdmin()->put('/admin/password', ['current_password' => 'wrong'] + $new)->assertSessionHasErrors('current_password');
        $old = Admin::first()->password;
        $this->put('/admin/password', ['current_password' => 'long-password'] + $new)->assertSessionHasNoErrors();
        $this->get('/admin/dashboard')->assertOk();
        $this->withSession(['admin_hash' => $old])->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_only_the_right_mechanics_are_shown(): void
    {
        // Name => whether the row is hidden, and the same for the message shown when nobody fits.
        $hidden = function (string $query): array {
            preg_match_all('/<(?:div class="board-row"[^>]*aria-label="([^"]+)"|p id="(no-match)")([^>]*)>/', $this->get('/book-appointment'.$query)->assertOk()->getContent(), $rows, PREG_SET_ORDER);

            return array_column(array_map(fn ($r) => [$r[1] ?: $r[2], str_contains($r[3], ' hidden')], $rows), 1, 0);
        };
        $this->assertSame(['Rafiq' => true, 'Shirin' => false, 'no-match' => true], $hidden('?need[]=brakes'));
        $this->assertSame(['Rafiq' => false, 'Shirin' => false, 'no-match' => true], $hidden('?need[][]=x&need[]=nope'));
        $this->assertSame(['Rafiq' => true, 'Shirin' => true, 'no-match' => false], $hidden('?need[]=cooling'));
    }

    public function test_only_english_text_is_accepted(): void
    {
        $bangla = ['name' => 'করিম', 'address' => 'ঢাকা', 'phone' => '০১৭১২৩৪৫৬৭৮', 'car_license' => 'ঢাকা-১১', 'problems' => [8 => 'ব্রেক']];
        $this->from('/book-appointment')->post('/book-appointment', $this->form($bangla))
            ->assertRedirect('/book-appointment')
            ->assertSessionHasErrors(['name', 'address', 'phone', 'car_license', 'problems.8'])
            ->assertSessionHasInput('car_engine', '1001');
        $this->get('/book-appointment')->assertSee('Use English letters and numbers only.');
        $this->assertSame(0, Appointment::count());

        $this->post('/track', ['phone' => '01712345678', 'car_license' => 'ঢাকা'])->assertSessionHasErrors('car_license');
        $this->post('/contact-admin', ['user_name' => 'করিম', 'problem_description' => 'Hi 😀'])->assertSessionHasErrors(['user_name', 'problem_description']);
        $this->asAdmin()->post('/admin/add-mechanic', ['name' => 'করিম', 'specialty' => 'Brakes', 'experience' => 1])->assertSessionHasErrors('name');

        // Phones turn plain quotes and dashes into these by themselves.
        $this->post('/book-appointment', $this->form(['problems' => [8 => "It won’t start – “click” only…\nThen nothing"]]))->assertSessionHasNoErrors();
    }

    public function test_one_connection_cannot_fill_the_calendar(): void
    {
        $book = fn (int $i, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/book-appointment', $this->form([
            'phone' => '0171200'.(1000 + $i), 'car_license' => "C-{$i}", 'car_engine' => "E-{$i}", 'appointment_date' => today()->addDays($i)->toDateString(),
        ]));

        $this->travel(-1)->minutes();
        $this->withoutMiddleware(ThrottleRequests::class);
        // A refused booking does not use up the allowance.
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->post('/book-appointment', $this->form(['slots' => [8 => 999]]));
        foreach (range(1, 10) as $i) {
            $book($i, '8.8.8.8')->assertSessionHasNoErrors();
        }
        $book(11, '8.8.8.8')->assertSessionHasErrors('limit');
        $book(11, '9.9.9.9')->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('8.8.8.8', Appointment::first()->source);
        // Behind a proxy that hides visitors, everyone has the same internal address.
        $book(12, '10.0.0.1')->assertSessionHasNoErrors();
        $this->assertNull(Appointment::latest('id')->first()->source);
        // Staff book for people who call.
        $this->asAdmin();
        $book(13, '8.8.8.8')->assertSessionHasNoErrors();
        $this->session(['admin_id' => null]);
        $this->travel(2)->days();
        $book(14, '8.8.8.8')->assertSessionHasNoErrors();
    }

    public function test_admin_deletes_fake_bookings_and_blocks_the_sender(): void
    {
        Mail::fake();
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->post('/book-appointment', $this->form());
        $fake = Appointment::first();
        $samePhone = $this->appointment(['appointment_date' => '2030-01-09']);
        $sameConnection = $this->appointment(['appointment_date' => '2030-01-10', 'phone' => '01999999999', 'source' => $fake->source]);
        $real = $this->appointment(['appointment_date' => '2030-01-11', 'phone' => '01888888888', 'name' => 'Real Person']);
        $done = $this->appointment(['appointment_date' => '2030-01-02', 'status' => 'collected']);

        $this->get("/admin/block/{$fake->id}")->assertRedirect('/admin/login');
        $this->asAdmin()->get("/admin/block/{$fake->id}")->assertOk()->assertSee('01999999999')->assertDontSee('Real Person');
        $this->post("/admin/block/{$fake->id}")->assertSessionHas('error');
        // Ids outside the group are ignored, and the unticked one stays.
        $this->post("/admin/block/{$fake->id}", ['ids' => [$fake->id, $samePhone->id, $real->id, $done->id], 'block' => ['phone', 'connection']])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$sameConnection->id, $real->id, $done->id], Appointment::pluck('id')->all());
        Mail::assertNothingSent();
        $this->get('/admin/dashboard?tab=blocked')->assertSee('Phone 01712345678')->assertSee('Internet connection');

        $this->flushSession();
        $new = ['car_license' => 'NEW-1', 'car_engine' => '5005'];
        $this->withServerVariables(['REMOTE_ADDR' => '9.9.9.9'])->post('/book-appointment', $this->form($new))->assertSessionHasErrors('limit');
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->post('/book-appointment', $this->form($new + ['phone' => '01777777777']))->assertSessionHasErrors('limit');
        $this->travel(31)->days();
        $later = $new + ['appointment_date' => today()->addDay()->toDateString()];
        $this->post('/book-appointment', $this->form($later + ['phone' => '01777777777']))->assertSessionHasNoErrors();
        $this->post('/book-appointment', $this->form($later))->assertSessionHasErrors('limit');
        $this->asAdmin()->delete('/admin/block/'.Block::firstWhere('type', 'phone')->id)->assertSessionHas('success');
        $this->flushSession();
        $this->post('/book-appointment', $this->form(['car_license' => 'NEW-2', 'car_engine' => '6006', 'slots' => [10 => $this->mechanic->id]] + $later))->assertSessionHasNoErrors();
    }

    public function test_odd_addresses_do_not_crash(): void
    {
        $this->get('/book-appointment?date=a%00b')->assertStatus(400);
        $this->get('/mechanic-photo/9999999999999999999')->assertNotFound();
        $this->asAdmin()->get('/admin/block/9999999999999999999')->assertNotFound();
        $this->get('/admin/dashboard?tab=appointments&q=%FF%FE')->assertOk();
    }

    public function test_booking_limits_at_their_edges(): void
    {
        foreach (range(1, 7) as $i) {
            $this->appointment(['appointment_date' => '2030-01-2'.$i]);
        }
        $new = ['car_license' => 'NEW-1', 'car_engine' => '5005'];
        $this->post('/book-appointment', $this->form($new + ['slots' => [8 => $this->mechanic->id, 10 => $this->mechanic->id]]))->assertSessionHasErrors('limit');
        $this->post('/book-appointment', $this->form($new + ['phone' => '+880 1712-345678']))->assertSessionHasNoErrors();
        $this->post('/book-appointment', $this->form(['car_license' => 'NEW-2', 'car_engine' => '6006', 'slots' => [10 => $this->mechanic->id]]))->assertSessionHasErrors('limit');
        // Cancelling makes room again.
        Appointment::first()->delete();
        $this->post('/book-appointment', $this->form(['car_license' => 'NEW-2', 'car_engine' => '6006', 'slots' => [10 => $this->mechanic->id]]))->assertSessionHasNoErrors();
    }

    public function test_refused_bookings_do_not_use_up_the_connection(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
        $this->appointment();
        $taken = $this->form(['phone' => '01777777777', 'car_license' => 'X-1', 'car_engine' => '7007']);
        foreach (range(1, 12) as $i) {
            $this->post('/book-appointment', $taken)->assertSessionHasErrors('slots');
        }
        $this->post('/book-appointment', ['slots' => [10 => $this->mechanic->id]] + $taken)->assertSessionHasNoErrors();
    }

    public function test_a_removed_admin_has_no_booking_exemption(): void
    {
        $this->asAdmin();
        Admin::query()->delete();
        Block::create(['type' => 'phone', 'value' => '01712345678', 'note' => 'Karim']);
        $this->post('/book-appointment', $this->form())->assertSessionHasErrors('limit');
    }

    public function test_every_field_has_a_limit(): void
    {
        $long = fn (int $n) => str_repeat('a', $n);
        $refused = function (string $url, array $form, array $wrong, string $method = 'post') {
            foreach ($wrong as $field => $values) {
                foreach ($values as $value) {
                    $this->{$method}($url, [$field => $value] + $form)->assertSessionHasErrors($field);
                }
            }
        };
        $this->withoutMiddleware(ThrottleRequests::class);

        $refused('/book-appointment', $this->form(), [
            'name' => ['K', $long(61), 'Karim 99', '<b>Karim</b>'], 'address' => ['abc', $long(151)], 'phone' => ['12345', '1234567890123456', '+880 1712 345678 0000 00'],
            'email' => [$long(95).'@x.com'], 'car_model' => ['A', '---', $long(61)], 'car_license' => ['AB', $long(31), '---', 'DHA_1;'], 'car_engine' => ['12', $long(31)],
        ]);
        $contact = ['user_name' => 'Karim', 'phone' => '01712345678', 'problem_type' => 'Other', 'problem_description' => 'The brakes still squeal.'];
        $refused('/contact-admin', $contact, ['user_name' => ['K', $long(61)], 'phone' => ['12345'], 'problem_description' => ['short', $long(1001)]]);
        $account = ['name' => 'Karim', 'phone' => '01712345678', 'car_model' => 'Axio', 'car_license' => 'DHA-1', 'car_engine' => '1001', 'email' => 'k@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password'];
        $refused('/account/register', $account, [
            'name' => [$long(61)], 'email' => [$long(95).'@x.com'], 'phone' => ['12345'], 'address' => ['abc', $long(151)],
            'car_model' => ['---', $long(61)], 'car_license' => ['AB', $long(31)], 'car_engine' => ['12', $long(31)],
        ]);
        $this->post('/account/register', ['password' => $long(73), 'password_confirmation' => $long(73)] + $account)->assertSessionHasErrors('password');
        $refused('/account/login', ['login' => 'k@example.com'] + $account, ['login' => [$long(101)], 'password' => [$long(256)]]);
        $this->assertSame(0, Appointment::count());

        $this->asAdmin();
        $refused('/admin/add-mechanic', ['name' => 'Rafiq', 'specialty' => 'Brakes', 'experience' => 3], ['name' => ['R', $long(61)], 'specialty' => [$long(61)], 'experience' => [-1, 81]]);
        $refused('/admin/days-off', ['starts_on' => '2030-02-01', 'ends_on' => '2030-02-02'], ['starts_on' => ['9999-12-31'], 'ends_on' => ['9999-12-31'], 'reason' => [$long(101)]]);
        $id = $this->appointment()->id;
        $refused("/admin/update-appointment/{$id}", ['mechanic_id' => $this->mechanic->id, 'time_slot' => '8:00 – 10:00 AM'], ['appointment_date' => ['9999-12-31', '0001-01-01']], 'put');
        $refused("/admin/update-job/{$id}", ['status' => 'ready'], ['work_done' => [$long(501)], 'price' => [-1, 10000001]], 'put');

        // Real details still pass.
        $this->post('/book-appointment', $this->form(['name' => 'Md. Abdul-Karim O’Neil', 'phone' => '+880 1712-345678', 'car_license' => 'DHAKA METRO-GA-11-1200', 'slots' => [10 => $this->mechanic->id]]))->assertSessionHasNoErrors();
    }

    public function test_the_database_itself_refuses_a_double_booking(): void
    {
        $first = $this->appointment();
        $this->assertThrows(fn () => $this->appointment(['phone' => '01800000000']), UniqueConstraintViolationException::class);
        $this->appointment(['mechanic_id' => $this->other->id]);
        $this->appointment(['time_slot' => '10:00 – 12:00 PM']);

        // An older database with a double booking: nothing breaks, it is listed, and the rule comes once it is gone.
        (require database_path('migrations/2026_12_30_000000_prevent_double_bookings.php'))->down();
        $double = $this->appointment(['phone' => '01800000000']);
        (require database_path('migrations/2026_12_30_000000_prevent_double_bookings.php'))->up();
        $this->artisan('appointments:protect')->expectsOutput('2030-01-08, 8:00 – 10:00 AM, Rafiq')->assertFailed();
        $double->delete();
        $this->artisan('appointments:protect')->assertSuccessful();
        $this->artisan('appointments:protect')->assertSuccessful();
        $this->assertThrows(fn () => $this->appointment(), UniqueConstraintViolationException::class);
        // A cancelled time can be booked again.
        $first->delete();
        $this->appointment();
    }

    public function test_an_email_covers_one_car_only(): void
    {
        Mail::fake();
        $jobs = collect([$this->appointment(), $this->appointment(['car_license' => 'SECOND-2', 'time_slot' => '10:00 – 12:00 PM'])]);
        $this->assertCount(2, Appointment::sendEmails($jobs, 'reminder'));
        Mail::assertSentCount(2);
        Mail::assertSent(AppointmentUpdate::class, fn ($mail) => $mail->hasTo('karim@example.com') && $mail->appointments->count() === 1);
    }

    public function test_a_customer_can_change_a_booking_only_a_few_times_a_day(): void
    {
        Mail::fake();
        $a = $this->appointment(['user_id' => $this->user()->id]);
        $this->actingAs(User::first());
        foreach ([10, 13, 10, 13, 10] as $hour) {
            $this->put($a->changeUrl(), ['appointment_date' => '2030-01-08', 'pick' => $hour.'-'.$this->mechanic->id])->assertSessionHasNoErrors();
        }
        $this->put($a->changeUrl(), ['appointment_date' => '2030-01-08', 'pick' => '13-'.$this->mechanic->id])->assertSessionHasErrors('pick');
        Mail::assertSentCount(5);
    }

    public function test_a_customer_cannot_move_a_job_that_started_meanwhile(): void
    {
        $a = $this->appointment();
        Appointment::whereKey($a->id)->update(['status' => 'working']);
        $this->assertNotNull($a->move('2030-01-08', $this->mechanic->id, '1:00 – 3:00 PM', byCustomer: true));
        // The workshop itself still can.
        $this->assertNull($a->move('2030-01-08', $this->mechanic->id, '1:00 – 3:00 PM'));
    }

    public function test_only_the_account_that_booked_can_change_a_booking(): void
    {
        $owner = $this->user();
        $theirs = $this->appointment(['user_id' => $owner->id]);
        $guests = $this->appointment(['time_slot' => '10:00 – 12:00 PM', 'phone' => '01800000000']);
        $change = ['appointment_date' => '2030-01-08', 'pick' => '15-'.$this->mechanic->id];

        // Not logged in: no way to change either, and the page says what to do instead.
        foreach ([$theirs, $guests] as $a) {
            $this->get($a->changeUrl())->assertRedirect('/account/login');
            $this->put($a->changeUrl(), $change)->assertRedirect('/account/login');
            $this->get(Appointment::visitUrl(collect([$a])))->assertOk()->assertDontSee('/change');
        }
        $this->get(Appointment::visitUrl(collect([$theirs])))->assertSee('Log in with that account')->assertDontSee('To change or cancel, call');
        $this->get(Appointment::visitUrl(collect([$guests])))->assertSee('To change or cancel, call')->assertSee('tel:01000000000')->assertSee('mailto:workshop@karigor.example');
        $this->post('/track', ['phone' => '01800000000', 'car_license' => 'DHA-1'])->assertSee('To change or cancel, call')->assertDontSee('/change');
        $this->post('/track', ['phone' => '01800000000'])->assertSee('To change or cancel, call');

        // Logged in: only their own.
        $this->actingAs($owner)->get(Appointment::visitUrl(collect([$theirs])))->assertSee('/change');
        $this->get($guests->changeUrl())->assertNotFound();
        $this->put($guests->changeUrl(), $change)->assertNotFound();
        $this->delete('/account/appointments', ['ids' => [$guests->id]])->assertSessionHas('error');
        $this->put($theirs->changeUrl(), $change)->assertSessionHasNoErrors();
        $this->assertSame(['3:00 – 5:00 PM', '10:00 – 12:00 PM'], [$theirs->fresh()->time_slot, $guests->fresh()->time_slot]);

        $this->assertStringContainsString('Log in to change or cancel', (new AppointmentUpdate(collect([$theirs]), 'booked'))->render());
        $this->assertStringContainsString('call 01000-000000 or email workshop@karigor.example', (new AppointmentUpdate(collect([$guests]), 'booked'))->render());
    }

    private function user(): User
    {
        return User::create(['name' => 'Karim', 'email' => 'karim@example.com', 'password' => 'long-password']);
    }
}
