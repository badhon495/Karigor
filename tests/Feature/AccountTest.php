<?php

namespace Tests\Feature;

use App\Mail\AppointmentUpdate;
use App\Models\Admin;
use App\Models\Appointment;
use App\Models\Mechanic;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private Mechanic $mechanic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2030-01-07 09:00:00');
        $this->mechanic = Mechanic::create(['name' => 'Rafiq', 'specialty' => 'Engine', 'experience' => 5]);
    }

    private function booking(array $changes = []): array
    {
        return $changes + [
            'name' => 'Karim', 'address' => 'Dhaka', 'phone' => '01712345678', 'email' => 'karim@example.com', 'car_model' => 'Toyota Axio', 'car_license' => 'DHA-1',
            'car_engine' => '1001', 'appointment_date' => '2030-01-08', 'mechanic_id' => $this->mechanic->id, 'time_slot' => '8:00 – 10:00 AM',
        ];
    }

    /** The same details as the booking form sends them. */
    private function form(array $changes = []): array
    {
        $data = $this->booking($changes);
        $hour = Appointment::TIME_SLOTS[$data['time_slot']] ?? 99;

        return array_diff_key($data, ['mechanic_id' => 0, 'time_slot' => 0]) + ['slots' => [$hour => $data['mechanic_id']]];
    }

    private function user(string $email = 'karim@example.com'): User
    {
        return User::create(['name' => 'Karim', 'email' => $email, 'password' => 'long-password']);
    }

    public function test_register_log_out_and_log_in(): void
    {
        $this->get('/account')->assertRedirect('/account/login');
        $new = ['phone' => '01712345678', 'car_model' => 'Honda Vezel', 'car_license' => 'DHA-9', 'car_engine' => '9009', 'name' => 'Karim', 'email' => 'karim@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password'];
        $this->post('/account/register', $new)->assertRedirect('/account');
        $this->get('/account')->assertOk()->assertSee('Nothing booked');
        $this->post('/account/logout');
        $this->assertGuest();
        $this->post('/account/register', $new)->assertSessionHasErrors('email');
        $this->post('/account/login', ['login' => 'karim@example.com', 'password' => 'wrong'])->assertSessionHasErrors('login');
        $this->post('/account/login', ['login' => 'karim@example.com', 'password' => 'long-password'])->assertRedirect('/account');
        $this->assertAuthenticated();
    }

    public function test_a_customer_account_does_not_open_admin_pages(): void
    {
        $this->actingAs($this->user())->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_bookings_belong_to_the_account_and_fill_in_the_next_form(): void
    {
        $this->actingAs($this->user())->post('/book-appointment', $this->form())->assertSessionHasNoErrors();
        $this->get('/account')->assertSee('DHA-1');
        $this->get('/book-appointment')->assertSee('value="01712345678"', false);

        $id = Appointment::value('id');
        $this->flushSession();
        $this->actingAs($this->user('other@example.com'))->get('/account')->assertDontSee('DHA-1');
        $this->delete('/account/appointments', ['ids' => [$id]])->assertSessionHas('error');
        $this->assertSame(1, Appointment::count());
        $this->flushSession();
        $this->actingAs(User::first())->delete('/account/appointments', ['ids' => [$id]])->assertSessionHas('success');
        $this->assertSame(0, Appointment::count());
    }

    public function test_customers_with_an_email_hear_about_each_change(): void
    {
        Mail::fake();
        $this->post('/book-appointment', $this->form())->assertSessionHasNoErrors();
        $this->post('/book-appointment', $this->form(['email' => '', 'phone' => '01800000000', 'car_license' => 'XX-1', 'car_engine' => '2002', 'time_slot' => '1:00 – 3:00 PM']))
            ->assertSessionHasNoErrors();
        Mail::assertSentCount(1);

        $id = Appointment::where('email', 'karim@example.com')->value('id');
        $admin = Admin::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'long-password']);
        $same = ['appointment_date' => '2030-01-08', 'mechanic_id' => $this->mechanic->id, 'time_slot' => '8:00 – 10:00 AM'];
        $this->withSession(['admin_id' => $admin->id, 'admin_hash' => $admin->password])->put("/admin/update-appointment/{$id}", $same);
        Mail::assertSentCount(1);
        $this->put("/admin/update-appointment/{$id}", ['time_slot' => '3:00 – 5:00 PM'] + $same);
        $this->delete("/admin/delete-appointment/{$id}");
        foreach (['booked', 'changed', 'cancelled'] as $event) {
            Mail::assertSent(AppointmentUpdate::class, fn ($mail) => $mail->event === $event && $mail->hasTo('karim@example.com'));
        }
    }

    public function test_one_email_covers_a_whole_visit(): void
    {
        Mail::fake();
        $this->post('/book-appointment', $this->form(['slots' => [8 => $this->mechanic->id, 10 => $this->mechanic->id]]))->assertSessionHasNoErrors();
        Mail::assertSentCount(1);
        Mail::assertSent(AppointmentUpdate::class, fn ($mail) => $mail->hasSubject('Your 2 Karigor appointments are booked'));
    }

    public function test_capitals_in_an_email_do_not_matter(): void
    {
        $new = ['phone' => '01712345678', 'car_model' => 'Honda Vezel', 'car_license' => 'DHA-9', 'car_engine' => '9009', 'name' => 'Karim', 'email' => 'Karim@Example.com', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'];
        $this->post('/account/register', $new)->assertRedirect('/account');
        $this->post('/account/logout');
        $this->post('/account/register', ['email' => 'KARIM@example.com'] + $new)->assertSessionHasErrors('email');
        $this->post('/account/login', ['login' => 'KARIM@example.com', 'password' => 'a-long-password'])->assertRedirect('/account');
    }

    public function test_a_forged_host_cannot_redirect_the_reset_link(): void
    {
        config(['app.url' => 'https://karigor.example']);
        Notification::fake();
        $user = User::create(['name' => 'Karim', 'email' => 'karim@example.com', 'password' => 'a-long-password']);
        $this->post('http://evil.example/account/forgot-password', ['email' => $user->email]);
        Notification::assertSentTo($user, ResetPassword::class, fn ($n) => str_starts_with($n->toMail($user)->actionUrl, 'https://karigor.example/account/reset-password/'));
        $this->get('/account/reset-password/x?email[]=y')->assertOk();
    }

    public function test_the_next_visit_comes_first(): void
    {
        $user = User::create(['name' => 'Karim', 'email' => 'karim@example.com', 'password' => 'a-long-password']);
        foreach (['2030-01-05', '2030-01-20', '2030-01-09'] as $date) {
            $user->appointments()->create($this->booking(['appointment_date' => $date]));
        }
        $this->actingAs($user)->get('/account')->assertSeeInOrder(['Coming up', '9 Jan', '20 Jan', 'Past', '5 Jan']);
    }

    public function test_the_email_text_names_the_appointment(): void
    {
        $appointment = Appointment::create($this->booking(['name' => "Karim O'Neil"]));
        (new AppointmentUpdate(collect([$appointment]), 'booked'))
            ->assertSeeInText("Hello Karim O'Neil,")->assertSeeInText('Tuesday 8 January 2030')->assertSeeInText('Rafiq');
    }

    public function test_a_forgotten_password_can_be_reset(): void
    {
        Notification::fake();
        $user = $this->user();
        $this->post('/account/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('success');
        $this->post('/account/forgot-password', ['email' => $user->email])->assertSessionHas('success');
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->get("/account/reset-password/{$token}?email={$user->email}")->assertOk();
        $new = ['email' => $user->email, 'password' => 'another-password', 'password_confirmation' => 'another-password'];
        $this->post('/account/reset-password', ['token' => 'bad'] + $new)->assertSessionHasErrors('email');
        $this->post('/account/reset-password', ['token' => $token] + $new)->assertRedirect('/account/login');
        $this->post('/account/login', ['login' => $user->email, 'password' => 'another-password'])->assertRedirect('/account');
    }

    public function test_a_changed_password_ends_sessions_that_are_already_open(): void
    {
        $user = $this->user();
        $this->post('/account/login', ['login' => $user->email, 'password' => 'long-password'])->assertRedirect('/account');
        $this->get('/account')->assertOk();
        // Changed from another device, with the reset link.
        $user->forceFill(['password' => 'another-password'])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/account')->assertRedirect('/account/login');
    }

    public function test_a_password_with_a_null_byte_is_refused(): void
    {
        $this->post('/account/register', ['phone' => '01712345678', 'car_model' => 'Honda Vezel', 'car_license' => 'DHA-9', 'car_engine' => '9009', 'name' => 'Karim', 'email' => 'karim@example.com', 'password' => "long\0password", 'password_confirmation' => "long\0password"])
            ->assertSessionHasErrors('password');
    }

    public function test_the_account_details_fill_in_the_first_booking(): void
    {
        $new = ['name' => 'Karim', 'email' => 'karim@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password'];
        $this->post('/account/register', $new)->assertSessionHasErrors(['phone', 'car_model', 'car_license', 'car_engine'])->assertSessionDoesntHaveErrors('address');
        $new += ['phone' => '01712345678', 'car_model' => 'Honda Vezel', 'car_license' => 'DHA-9', 'car_engine' => '9009'];
        $this->post('/account/register', ['address' => 'abc'] + $new)->assertSessionHasErrors('address');
        $this->post('/account/register', $new)->assertRedirect('/account');
        $this->assertNull(User::first()->address);
        $page = $this->get('/book-appointment');
        foreach (['Karim', '01712345678', 'karim@example.com', 'Honda Vezel', 'DHA-9', '9009'] as $value) {
            $page->assertSee('value="'.$value.'"', false);
        }

        // A booking for another car does not replace the account's details.
        Appointment::create($this->booking(['user_id' => User::value('id')]));
        $this->get('/book-appointment')->assertSee('value="DHA-9"', false)->assertDontSee('value="DHA-1"', false);
    }

    public function test_customers_can_edit_their_details(): void
    {
        $this->get('/account/details')->assertRedirect('/account/login');
        $this->put('/account/details')->assertRedirect('/account/login');

        // An account from before sign-up asked for details starts with the last booking.
        $user = $this->user();
        $other = $this->user('other@example.com');
        $booked = Appointment::create($this->booking(['user_id' => $user->id]));
        $this->actingAs($user)->get('/account/details')->assertOk()->assertSee('value="DHA-1"', false);

        $new = ['name' => 'Karim Uddin', 'phone' => '01800000000', 'address' => '', 'car_model' => 'Honda Vezel', 'car_license' => 'NEW-1', 'car_engine' => '9009'];
        $this->put('/account/details', ['car_license' => '---'] + $new)->assertSessionHasErrors('car_license');
        $this->put('/account/details', $new + ['email' => 'new@example.com', 'password' => 'changed-password'])->assertRedirect('/account/details')->assertSessionHas('success');
        $user->refresh();
        $this->assertSame(['Karim Uddin', '01800000000', null, 'NEW-1', 'karim@example.com'], [$user->name, $user->phone, $user->address, $user->car_license, $user->email]);
        $this->assertTrue(password_verify('long-password', $user->password));
        $this->assertNull($other->fresh()->phone);

        // The next booking uses them. The one already made does not change, and a cleared address stays cleared.
        $this->get('/book-appointment')->assertSee('value="NEW-1"', false)->assertSee('value="01800000000"', false)->assertDontSee('value="Dhaka"', false);
        $this->assertSame('DHA-1', $booked->fresh()->car_license);
    }

    public function test_the_phone_number_is_a_login_too(): void
    {
        $user = $this->user();
        $user->update(['phone' => '+880 1712-345678']);
        $this->user('old@example.com'); // from before accounts had a phone number
        foreach (['01712345678', '+880 1712 345678', ' Karim@Example.com '] as $login) {
            $this->post('/account/login', ['login' => $login, 'password' => 'wrong'])->assertSessionHasErrors('login');
            $this->assertGuest();
            $this->post('/account/login', ['login' => $login, 'password' => 'long-password'])->assertRedirect('/account');
            $this->assertAuthenticatedAs($user);
            $this->post('/account/logout');
            $this->travel(2)->minutes(); // five tries a minute
        }
        foreach (['', 'karim', '0171234567', '%', ['x']] as $login) {
            $this->post('/account/login', ['login' => $login, 'password' => 'long-password'])->assertSessionHasErrors('login');
            $this->travel(2)->minutes();
        }
        $this->assertGuest();
    }

    public function test_two_accounts_cannot_share_a_phone_number(): void
    {
        $first = $this->user();
        $first->update(['phone' => '01712345678']);
        $details = ['name' => 'Karim', 'phone' => '+880 1712-345678', 'car_model' => 'Axio', 'car_license' => 'DHA-1', 'car_engine' => '1001'];
        $this->post('/account/register', $details + ['email' => 'b@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password'])->assertSessionHasErrors('phone');
        $this->actingAs($first)->put('/account/details', $details)->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs($this->user('b@example.com'))->put('/account/details', $details)->assertSessionHasErrors('phone');
        $this->put('/account/details', ['phone' => ['x']] + $details)->assertSessionHasErrors('phone');
        $this->assertSame(1, User::where('phone', '01712345678')->count());
    }

    public function test_guest_bookings_with_the_same_phone_and_email_belong_to_the_account(): void
    {
        $slots = array_keys(Appointment::TIME_SLOTS);
        $this->post('/book-appointment', $this->form(['email' => 'Karim@Example.com', 'phone' => '+880 1712-345678', 'car_license' => 'GUEST-1']))->assertSessionHasNoErrors();
        $guest = Appointment::first();
        Appointment::create($this->booking(['time_slot' => $slots[1], 'car_license' => 'PHONE-ONLY', 'email' => null]));
        Appointment::create($this->booking(['time_slot' => $slots[2], 'car_license' => 'EMAIL-ONLY', 'phone' => '01800000000']));
        $other = $this->user('other@example.com');
        Appointment::create($this->booking(['time_slot' => $slots[3], 'car_license' => 'NOT-MINE', 'user_id' => $other->id]));

        // Without a phone number on the account, nothing can match.
        $user = $this->user();
        $this->actingAs($user)->get('/account')->assertOk()->assertDontSee('GUEST-1');

        $user->update(['phone' => '01712345678']);
        $page = $this->get('/account')->assertSee('GUEST-1')->assertSee($guest->changeUrl())->assertDontSee('To change or cancel, call');
        foreach (['PHONE-ONLY', 'EMAIL-ONLY', 'NOT-MINE'] as $license) {
            $page->assertDontSee($license);
            $theirs = Appointment::firstWhere('car_license', $license);
            $this->get($theirs->changeUrl())->assertNotFound();
            $this->put($theirs->changeUrl(), [])->assertNotFound();
            $this->delete('/account/appointments', ['ids' => [$theirs->id]])->assertSessionHas('error');
            $this->assertModelExists($theirs);
        }

        // Change it, then change the phone number: the booking stays with the account and can still be cancelled.
        $this->put($guest->changeUrl(), ['appointment_date' => '2030-01-09', 'pick' => '8-'.$this->mechanic->id])->assertSessionHasNoErrors();
        $this->assertSame('2030-01-09', $guest->fresh()->appointment_date);
        $this->put('/account/details', ['name' => 'Karim', 'phone' => '01900000000', 'car_model' => 'Axio', 'car_license' => 'DHA-1', 'car_engine' => '1001'])->assertSessionHasNoErrors();
        $this->get('/account')->assertSee('GUEST-1');
        $this->delete('/account/appointments', ['ids' => [$guest->id]])->assertSessionHas('success');
        $this->assertModelMissing($guest);
        $this->assertSame(3, Appointment::count());
    }

    public function test_the_menu_changes_after_logging_in(): void
    {
        $menu = fn (string $page) => strstr(strstr($this->get($page)->assertOk()->getContent(), '<header'), '</header>', true);
        $guest = $menu('/');
        $this->assertStringContainsString('Track appointment', $guest);
        $this->assertStringContainsString('Log in', $guest);
        $this->assertStringNotContainsString('My ', $guest);
        $this->assertStringNotContainsString('Contact us', $guest);
        $this->assertStringContainsString('Contact us', strstr($this->get('/')->getContent(), '<footer'));

        $this->actingAs($this->user());
        foreach (['/', '/account', '/account/details', '/track'] as $page) {
            $mine = $menu($page);
            $this->assertStringContainsString('My appointments', $mine);
            $this->assertStringContainsString('My profile', $mine);
            $this->assertStringContainsString('Edit profile', $mine);
            $this->assertStringContainsString('Log out', $mine);
            $this->assertStringNotContainsString('Track appointment', $mine);
            $this->assertStringNotContainsString('Log in', $mine);
        }
        $this->get('/account/details')->assertSee('Save details');
        $this->post('/account/logout')->assertRedirect('/');
        $this->assertGuest();
    }
}
