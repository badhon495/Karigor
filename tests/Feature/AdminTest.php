<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Appointment;
use App\Models\ContactIssue;
use App\Models\Mechanic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private Mechanic $mechanic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'long-password']);
        $this->mechanic = Mechanic::create(['name' => 'Rafiq', 'specialty' => 'Engine', 'experience' => 5]);
    }

    private function appointment(string $slot): Appointment
    {
        return Appointment::create([
            'name' => 'Karim', 'address' => 'Dhaka', 'phone' => '01712345678', 'car_model' => 'Toyota Axio', 'car_license' => 'DHA-1', 'car_engine' => '1001',
            'appointment_date' => '2030-01-08', 'mechanic_id' => $this->mechanic->id, 'time_slot' => $slot,
        ]);
    }

    private function asAdmin(): static
    {
        return $this->withSession(['admin_id' => $this->admin->id, 'admin_hash' => $this->admin->password]);
    }

    public function test_only_real_admins_can_log_in(): void
    {
        $this->post('/admin/login', ['email' => 'admin@gmail.com', 'password' => 'admin123'])->assertSessionHasErrors('email');
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->post('/admin/login', ['email' => 'owner@example.com', 'password' => 'long-password'])->assertRedirect('/admin/dashboard');
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => 'owner@example.com', 'password' => 'wrong']);
        }
        $this->post('/admin/login', ['email' => 'owner@example.com', 'password' => 'long-password'])->assertStatus(429);
    }

    public function test_deleting_an_admin_ends_their_session(): void
    {
        $this->asAdmin()->get('/admin/dashboard')->assertOk();
        $this->admin->delete();
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_the_admin_menu_is_on_every_admin_page_and_nowhere_else(): void
    {
        $header = fn (string $page) => strstr(strstr($this->get($page)->assertOk()->getContent(), '<header'), '</header>', true);
        $this->assertStringNotContainsString('/admin/', $header('/admin/login'));
        $this->asAdmin();
        foreach (['/admin/dashboard', '/admin/profile', '/admin/mechanic/'.$this->mechanic->id] as $page) {
            $this->assertStringContainsString('/admin/logout', $header($page));
            $this->assertStringContainsString('tab=issues', $header($page));
            $this->assertStringNotContainsString('Book appointment', $header($page));
            $this->assertStringNotContainsString('Track appointment', $header($page));
        }
        $this->assertStringContainsString('Book appointment', $header('/'));
        $this->post('/admin/logout');
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertStringNotContainsString('/admin/', $header('/'));
    }

    public function test_each_admin_chooses_exactly_two_header_links(): void
    {
        $links = function (): array {
            $header = strstr($this->get('/admin/profile')->assertOk()->getContent(), '</nav>', true);
            preg_match_all('/<a [^>]*>([^<]+)<\/a>/', strstr($header, '<nav'), $found);

            return $found[1];
        };
        $this->asAdmin();
        $this->assertSame(['Day', 'Issues'], $links());
        $this->put('/admin/header', ['first' => 'days-off', 'second' => 'appointments'])->assertSessionHasNoErrors();
        $this->assertSame(['Days off', 'Appointments'], $links());

        $this->put('/admin/header', ['first' => 'log', 'second' => 'log'])->assertSessionHasErrors(['second' => 'Choose two different pages.']);
        $this->put('/admin/header', ['first' => 'log'])->assertSessionHasErrors('second');
        $this->put('/admin/header', ['first' => 'nope', 'second' => ['log']])->assertSessionHasErrors(['first', 'second']);
        $this->get('/admin/profile')->assertOk();
        $this->assertSame(['Days off', 'Appointments'], $links());

        // Another admin still has the standard two.
        $other = Admin::create(['name' => 'Two', 'email' => 'two@example.com', 'password' => 'long-password']);
        $this->withSession(['admin_id' => $other->id, 'admin_hash' => $other->password]);
        $this->assertSame(['Day', 'Issues'], $links());
    }

    public function test_every_tab_loads(): void
    {
        $this->appointment('8:00 – 10:00 AM');
        foreach (['appointments', 'issues', 'mechanics', 'admins', 'nonsense'] as $tab) {
            $this->asAdmin()->get('/admin/dashboard?tab='.$tab)->assertOk();
        }
    }

    public function test_appointments_are_split_by_date_sorted_by_time_and_searchable(): void
    {
        $this->travelTo('2030-01-05 09:00:00');
        $this->appointment('1:00 – 3:00 PM')->update(['name' => 'Second']);
        $this->appointment('8:00 – 10:00 AM')->update(['name' => 'Earlier', 'appointment_date' => '2030-01-02']);
        $this->appointment('8:00 – 10:00 AM')->update(['name' => 'First']);

        $this->asAdmin()->get('/admin/dashboard?tab=appointments')->assertSeeInOrder(['First', 'Second'])->assertDontSee('Earlier');
        $this->get('/admin/dashboard?when=past')->assertSee('Earlier')->assertDontSee('Second');
        $this->get('/admin/dashboard?q=earl')->assertSee('Earlier')->assertDontSee('Second');
        $this->get('/admin/dashboard?q=01712-345678')->assertSee('Earlier')->assertSee('Second');
        $this->get('/admin/dashboard?q[]=x&when[]=y')->assertOk();
    }

    public function test_a_mechanic_can_be_paused_and_an_issue_resolved(): void
    {
        $this->asAdmin()->put('/admin/update-mechanic/'.$this->mechanic->id, ['is_active' => 0])->assertSessionHas('success');
        $this->assertFalse($this->mechanic->fresh()->is_active);

        $issue = ContactIssue::create(['user_name' => 'Karim', 'phone' => '1', 'problem_type' => 'Other', 'problem_description' => 'x']);
        $this->put('/admin/resolve-issue/'.$issue->id, ['resolved' => 1])->assertSessionHas('success');
        $this->assertNotNull($issue->fresh()->resolved_at);
        $this->put('/admin/resolve-issue/'.$issue->id, ['resolved' => 0]);
        $this->assertNull($issue->fresh()->resolved_at);
    }

    public function test_an_appointment_can_move_to_a_free_slot_only(): void
    {
        $this->travelTo('2030-01-05 09:00:00');
        $this->appointment('8:00 – 10:00 AM');
        $moving = $this->appointment('1:00 – 3:00 PM');
        $change = ['appointment_date' => '2030-01-08', 'mechanic_id' => $this->mechanic->id];

        $this->asAdmin()->put('/admin/update-appointment/'.$moving->id, $change + ['time_slot' => '8:00 – 10:00 AM'])->assertSessionHas('error');
        $this->assertSame('1:00 – 3:00 PM', $moving->fresh()->time_slot);
        $this->put('/admin/update-appointment/'.$moving->id, $change + ['time_slot' => '3:00 – 5:00 PM'])->assertSessionHas('success');
        $this->assertSame('3:00 – 5:00 PM', $moving->fresh()->time_slot);
    }

    public function test_a_change_cannot_put_one_car_with_two_mechanics_at_once(): void
    {
        $this->travelTo('2030-01-05 09:00:00');
        $this->appointment('8:00 – 10:00 AM');
        $moving = $this->appointment('1:00 – 3:00 PM');
        $other = Mechanic::create(['name' => 'Shirin', 'specialty' => 'Brakes', 'experience' => 2]);
        $change = ['appointment_date' => '2030-01-08', 'mechanic_id' => $other->id];

        $this->asAdmin()->put('/admin/update-appointment/'.$moving->id, $change + ['time_slot' => '8:00 – 10:00 AM'])->assertSessionHas('error');
        $this->put('/admin/update-appointment/'.$moving->id, $change + ['time_slot' => '1:00 – 3:00 PM'])->assertSessionHas('success');
    }

    public function test_search_finds_only_what_was_typed(): void
    {
        $this->appointment('8:00 – 10:00 AM')->update(['name' => 'Tanvir', 'phone' => '01822222222', 'car_license' => 'DHAKA METRO-GA-11-1200']);
        $this->appointment('1:00 – 3:00 PM')->update(['name' => 'Mahbub', 'phone' => '01711111111', 'car_license' => 'KHULNA-5']);
        $names = fn (string $q) => $this->asAdmin()->get('/admin/dashboard?q='.urlencode($q))->viewData('appointments')->pluck('name')->all();

        $this->assertSame(['Tanvir'], $names('metro ga 11'));
        $this->assertSame([], $names('Karim 1'));
        $this->assertSame(['Mahbub'], $names('+880 1711'));
    }

    public function test_deletes_need_the_delete_method_and_a_login(): void
    {
        $path = '/admin/delete-appointment/'.$this->appointment('8:00 – 10:00 AM')->id;
        $this->delete($path)->assertRedirect('/admin/login');
        $this->asAdmin()->get($path)->assertNotFound();
        $this->assertSame(1, Appointment::count());
        $this->delete('/admin/delete-mechanic/'.$this->mechanic->id)->assertSessionHas('error');
        $this->delete($path)->assertSessionHas('success');
        $this->delete('/admin/delete-mechanic/'.$this->mechanic->id)->assertSessionHas('success');
        $this->delete('/admin/delete-admin/'.$this->admin->id)->assertSessionHas('error');
    }

    public function test_admins_and_mechanics_can_be_added(): void
    {
        $this->asAdmin()->post('/admin/add-mechanic', ['name' => 'Shirin', 'specialty' => 'Brakes', 'experience' => 2])->assertSessionHas('success');
        $new = ['name' => 'Two', 'email' => 'two@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password'];
        $this->post('/admin/add-admin', $new)->assertSessionHas('success');
        $this->post('/admin/add-admin', $new)->assertSessionHasErrors('email');
    }

    public function test_the_create_command_adds_an_admin_once(): void
    {
        $this->artisan('admin:create', ['email' => 'new@example.com'])->expectsQuestion('Password (at least 8 characters)', 'long-password')->assertSuccessful();
        $this->artisan('admin:create', ['email' => 'new@example.com'])->assertSuccessful();
        $this->assertSame(1, Admin::where('email', 'new@example.com')->count());
    }

    public function test_the_demo_admin_stops_working_when_demo_mode_is_off(): void
    {
        // A visitor changed the public password while the demo was on.
        $this->admin->update(['email' => 'demo@karigor.example']);
        $login = ['email' => 'demo@karigor.example', 'password' => 'long-password'];
        config(['app.demo' => true]);
        $this->post('/admin/login', $login)->assertRedirect('/admin/dashboard');
        $this->get('/admin/dashboard')->assertOk();
        config(['app.demo' => false]);
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->post('/admin/login', $login)->assertSessionHasErrors('email');
    }

    public function test_old_bookings_with_odd_details_still_show(): void
    {
        $odd = $this->appointment('8:00 – 10:00 AM');
        $odd->update(['name' => 'Oddlicence', 'car_license' => '---', 'time_slot' => 'Morning']);
        $this->asAdmin()->get('/admin/dashboard?date=2030-01-08')->assertSeeInOrder(['Time not set', 'Oddlicence']);
        $this->get("/admin/visit/{$odd->id}")->assertRedirectContains('/visit/'.$odd->id);
        $this->get("/admin/car/{$odd->id}")->assertSee('Oddlicence');

        // From before the database refused double bookings.
        (require database_path('migrations/2026_12_30_000000_prevent_double_bookings.php'))->down();
        $this->appointment('8:00 – 10:00 AM')->update(['name' => 'Firstcar']);
        $this->appointment('8:00 – 10:00 AM')->update(['name' => 'Secondcar']);
        $this->get('/admin/dashboard?date=2030-01-08')->assertSee('Firstcar')->assertSee('Secondcar');
    }

    public function test_a_car_is_found_however_its_licence_was_spaced(): void
    {
        $this->appointment('8:00 – 10:00 AM')->update(['name' => 'Spaced', 'car_license' => 'DHAKA METRO-GA-11-1200']);
        $plain = $this->appointment('10:00 – 12:00 PM');
        $plain->update(['name' => 'Plain', 'car_license' => 'dhakametroga111200']);
        $this->assertCount(2, $plain->carHistory());
        $this->travelTo('2030-01-05 09:00:00');
        $this->asAdmin()->get('/admin/dashboard?q=GA111200')->assertSee('Spaced')->assertSee('Plain');
        $this->get('/admin/dashboard?q=ga-11-1200')->assertSee('Spaced')->assertSee('Plain');
    }
}
