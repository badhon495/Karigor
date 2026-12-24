<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ContactIssue;
use App\Models\Mechanic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingTest extends TestCase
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
            'name' => 'Karim', 'address' => 'Dhaka', 'phone' => '01712345678', 'car_model' => 'Toyota Axio', 'car_license' => 'DHA-1', 'car_engine' => '1001',
            'appointment_date' => '2030-01-08', 'mechanic_id' => $this->mechanic->id, 'time_slot' => '8:00 – 10:00 AM',
        ];
    }

    private function user(): User
    {
        return User::create(['name' => 'Karim', 'email' => 'karim@example.com', 'password' => 'long-password']);
    }

    /** The same details as the booking form sends them. */
    private function form(array $changes = []): array
    {
        $data = $this->booking($changes);
        $hour = Appointment::TIME_SLOTS[$data['time_slot']] ?? 99;

        return array_diff_key($data, ['mechanic_id' => 0, 'time_slot' => 0]) + ['slots' => [$hour => $data['mechanic_id']]];
    }

    public function test_public_pages_load_with_and_without_mechanics(): void
    {
        foreach (['/', '/book-appointment', '/track', '/contact-admin'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->mechanic->delete();
        $this->get('/')->assertOk()->assertSee('No mechanics are listed yet');
    }

    public function test_a_booking_is_saved_and_can_be_tracked(): void
    {
        $this->post('/book-appointment', $this->form())->assertSessionHasNoErrors()->assertSessionHas('booked');
        // Formatting of either detail does not matter, but both must match.
        $this->post('/track', ['phone' => '+880 1712-345678', 'car_license' => 'dha 1'])->assertSee('Rafiq');
        $this->post('/track', ['phone' => '01712345678', 'car_license' => 'DHA-2'])->assertDontSee('Rafiq')->assertSee('No appointment matches');
        $this->post('/track')->assertSessionHasErrors('phone');
    }

    public function test_a_customer_can_cancel_only_their_own_upcoming_appointment(): void
    {
        $this->actingAs($this->user())->post('/book-appointment', $this->form());
        $id = Appointment::value('id');
        $this->travelTo('2030-01-08 09:00:00');
        $this->delete('/account/appointments', ['ids' => [$id]])->assertSessionHas('error');
        $this->assertSame(1, Appointment::count());
        $this->travelTo('2030-01-07 09:00:00');
        $this->delete('/account/appointments', ['ids' => [$id]])->assertSessionHas('success');
        $this->assertSame(0, Appointment::count());
    }

    public function test_engine_numbers_may_contain_letters_and_match_in_any_case(): void
    {
        $this->post('/book-appointment', $this->form(['car_engine' => '1nz-fe 123']))->assertSessionHasNoErrors();
        $this->post('/book-appointment', $this->form(['car_engine' => '1NZ-FE 123', 'phone' => '01800000000', 'car_license' => 'OTHER', 'slots' => [8 => $this->other()->id]]))
            ->assertSessionHasErrors('slots');
        $this->post('/book-appointment', $this->form(['car_engine' => '<b>']))->assertSessionHasErrors('car_engine');
    }

    public function test_an_inactive_mechanic_cannot_be_booked(): void
    {
        $this->mechanic->update(['is_active' => false]);
        $this->get('/book-appointment')->assertDontSee('Rafiq');
        $this->post('/book-appointment', $this->form())->assertSessionHasErrors('slots.8');
    }

    public function test_demo_data_can_be_seeded_twice(): void
    {
        $this->seed();
        $counts = [Mechanic::count(), Appointment::count(), ContactIssue::count()];
        $this->seed();
        $this->assertSame($counts, [Mechanic::count(), Appointment::count(), ContactIssue::count()]);
        $this->assertGreaterThan(100, $counts[1]);
        $this->assertSame($counts[1], Appointment::distinct()->get(['car_license', 'appointment_date', 'time_slot'])->count());
        $this->assertSame($counts[1], Appointment::distinct()->get(['mechanic_id', 'appointment_date', 'time_slot'])->count());
        $this->get('/')->assertOk()->assertSee('Abdul Karim');
    }

    public function test_missing_pages_use_the_site_design(): void
    {
        $this->get('/nope')->assertNotFound()->assertSee('Page not found')->assertSee('Track appointment');
    }

    public function test_a_taken_slot_is_refused_and_input_is_kept(): void
    {
        $this->post('/book-appointment', $this->form());
        $this->post('/book-appointment', $this->form(['phone' => '01800000000', 'car_license' => 'OTHER', 'car_engine' => '2002']))
            ->assertSessionHasErrors('slots')->assertSessionHasInput('name', 'Karim');
        $this->assertSame(1, Appointment::count());
    }

    private function other(): Mechanic
    {
        return Mechanic::firstOrCreate(['name' => 'Shirin'], ['specialty' => 'Brakes', 'experience' => 3]);
    }

    public function test_one_booking_can_hold_several_specialists(): void
    {
        $this->actingAs($this->user())->post('/book-appointment', $this->form([
            'slots' => [8 => $this->mechanic->id, 10 => $this->other()->id],
            'problems' => [8 => 'Knocking sound', 10 => '', 13 => 'Ignored: no mechanic picked'],
        ]))->assertSessionHasNoErrors()->assertSessionHas('booked');

        $this->assertSame(
            [['8:00 – 10:00 AM', 'Knocking sound'], ['10:00 – 12:00 PM', null]],
            Appointment::chronological()->get()->map(fn ($a) => [$a->time_slot, $a->problem])->all()
        );
        $this->get('/account')
            ->assertSeeInOrder(['Coming up', 'Rafiq', 'Knocking sound', 'Shirin', 'Cancel all 2']);
    }

    public function test_a_visit_is_booked_whole_or_not_at_all(): void
    {
        $this->post('/book-appointment', $this->form(['slots' => [10 => $this->other()->id], 'phone' => '01800000000', 'car_license' => 'XX-1', 'car_engine' => '2002']));
        $this->post('/book-appointment', $this->form(['slots' => [8 => $this->mechanic->id, 10 => $this->other()->id]]))
            ->assertSessionHasErrors(['slots' => '10:00 – 12:00 PM with Shirin was just taken. Choose another mechanic or time.'])
            ->assertSessionHasInput('slots');
        $this->assertSame(1, Appointment::count());
    }

    public function test_a_car_cannot_be_with_two_mechanics_at_once(): void
    {
        $this->post('/book-appointment', $this->form(['car_engine' => '1NZ-1234567']));
        $sameTime = ['slots' => [8 => $this->other()->id], 'phone' => '01800000000'];
        // Matching either the licence or the engine is enough, however it is typed.
        $this->post('/book-appointment', $this->form($sameTime + ['car_license' => 'dha 1', 'car_engine' => '2002']))->assertSessionHasErrors('slots');
        $this->post('/book-appointment', $this->form($sameTime + ['car_license' => 'OTHER', 'car_engine' => '1nz 1234567']))->assertSessionHasErrors('slots');
        // The same car later that day, and a second car on the same phone at the same time, are both fine.
        $this->post('/book-appointment', $this->form(['slots' => [10 => $this->other()->id]]))->assertSessionHasNoErrors();
        $this->post('/book-appointment', $this->form(['slots' => [8 => $this->other()->id], 'car_license' => 'SECOND', 'car_engine' => '3003']))->assertSessionHasNoErrors();
        $this->assertSame(3, Appointment::count());
    }

    public function test_one_phone_number_cannot_fill_the_workshop(): void
    {
        foreach (range(1, 8) as $i) {
            Appointment::create($this->booking(['car_license' => "C{$i}", 'car_engine' => "E{$i}", 'mechanic_id' => $this->other()->id, 'appointment_date' => '2030-01-1'.$i]));
        }
        $this->post('/book-appointment', $this->form(['car_license' => 'NEW', 'car_engine' => '9009']))->assertSessionHasErrors('limit');
    }

    public function test_odd_slot_input_is_refused(): void
    {
        foreach ([[], 'x', [99 => $this->mechanic->id], [8 => 'x'], [8 => [1]], [8 => 12345]] as $slots) {
            $this->post('/book-appointment', $this->form(['slots' => $slots]))->assertSessionHasErrors();
            $this->get('/book-appointment')->assertOk();
        }
        $this->post('/book-appointment', $this->form(['problems' => [8 => str_repeat('x', 501)]]))->assertSessionHasErrors('problems.8');
        $this->get('/book-appointment?slots=x')->assertOk();
        $this->get('/book-appointment?slots[8][]=x&date[]=y')->assertOk();
        $this->assertSame(0, Appointment::count());
    }

    public function test_details_that_could_never_be_tracked_are_refused(): void
    {
        $this->post('/book-appointment', $this->form(['car_license' => '---']))->assertSessionHasErrors('car_license');
        $this->post('/book-appointment', $this->form(['phone' => '0------']))->assertSessionHasErrors('phone');
        $this->assertSame('01712345678', Appointment::normalizePhone('+880 01712-345678'));
    }

    public function test_home_page_skips_a_day_with_nothing_free(): void
    {
        $this->travelTo('2030-01-08 14:00:00');
        Appointment::create($this->booking(['time_slot' => '3:00 – 5:00 PM']));
        $this->get('/')->assertViewHas('date', '2030-01-09');
    }

    public function test_the_lookup_form_survives_odd_and_missing_input(): void
    {
        $this->get('/track?phone[]=1&car_license[]=2')->assertOk();
        $this->from('/track')->post('/track', ['phone' => '01712345678', 'car_license' => '---'])->assertRedirect('/track');
        $this->get('/track')->assertSee('01712345678');
    }

    public function test_part_or_all_of_a_visit_can_be_cancelled(): void
    {
        $this->actingAs($this->user())->post('/book-appointment', $this->form(['slots' => [8 => $this->mechanic->id, 10 => $this->other()->id, 13 => $this->mechanic->id]]));
        $ids = Appointment::chronological()->pluck('id');
        $this->delete('/account/appointments', ['ids' => [$ids[1]]])->assertSessionHas('success');
        $this->assertSame(2, Appointment::count());

        // The first job has started, so "cancel all" leaves it alone.
        $this->travelTo('2030-01-08 09:00:00');
        $this->delete('/account/appointments', ['ids' => $ids->all()])->assertSessionHas('success');
        $this->assertSame([$ids[0]], Appointment::pluck('id')->all());
    }

    public function test_dates_keep_the_picks_that_are_still_free(): void
    {
        Appointment::create($this->booking());
        $html = $this->get("/book-appointment?date=2030-01-08&slots[8]={$this->mechanic->id}&slots[10]={$this->mechanic->id}")->getContent();
        $this->assertSame(1, preg_match_all('/<input[^>]*type="radio"[^>]*\schecked/', $html));
    }

    public function test_past_dates_started_slots_and_unknown_slots_are_refused(): void
    {
        $this->post('/book-appointment', $this->form(['appointment_date' => '2030-01-06']))->assertSessionHasErrors('appointment_date');
        $this->post('/book-appointment', $this->form(['appointment_date' => '2030-01-07']))->assertSessionHasErrors('slots');
        $this->post('/book-appointment', $this->form(['time_slot' => 'midnight']))->assertSessionHasErrors('slots');
        $this->assertSame(0, Appointment::count());
    }

    public function test_availability_lists_open_and_booked_slots(): void
    {
        Appointment::create($this->booking(['appointment_date' => '2030-01-07', 'time_slot' => '1:00 – 3:00 PM']));

        $this->getJson('/api/available-mechanics?date=2030-01-07')->assertOk()
            ->assertJsonPath('0.available_slots', ['10:00 – 12:00 PM', '3:00 – 5:00 PM'])
            ->assertJsonPath('0.booked_slots', ['1:00 – 3:00 PM'])
            ->assertJsonPath('0.slots_left', 2);
        $this->getJson('/api/available-mechanics?date=nonsense')->assertStatus(422);
        $this->get('/book-appointment?date=nonsense')->assertOk();
    }

    public function test_home_moves_to_tomorrow_after_the_last_slot_starts(): void
    {
        $this->get('/')->assertSee('Monday 7 January');
        $this->travelTo('2030-01-07 15:30:00');
        $this->get('/')->assertSee('Tuesday 8 January');
    }

    public function test_contact_message_is_validated_and_saved(): void
    {
        $message = ['user_name' => 'Karim', 'phone' => '01712345678', 'problem_type' => 'Other', 'problem_description' => 'The gate was closed at nine.'];
        $this->post('/contact-admin', ['problem_type' => 'Made up'] + $message)->assertSessionHasErrors('problem_type');
        $this->post('/contact-admin', $message)->assertSessionHas('success');
        $this->assertSame(1, ContactIssue::count());
    }

    public function test_filler_engine_numbers_do_not_make_two_cars_one(): void
    {
        $this->post('/book-appointment', $this->form(['car_engine' => 'unknown']))->assertSessionHasNoErrors();
        $this->post('/book-appointment', $this->form(['car_engine' => 'Unknown', 'phone' => '01800000000', 'car_license' => 'OTHER', 'slots' => [8 => $this->other()->id]]))
            ->assertSessionHasNoErrors();
        $this->assertCount(1, Appointment::first()->carHistory());
    }

    public function test_line_breaks_count_once_towards_the_limit(): void
    {
        $data = ['user_name' => 'Karim', 'phone' => '01712345678', 'problem_type' => 'Other'];
        $this->post('/contact-admin', $data + ['problem_description' => str_repeat("ab\r\n", 333).'a'])->assertSessionHasNoErrors();
        $this->post('/contact-admin', $data + ['problem_description' => str_repeat("ab\r\n", 334)."\r\nabc"])->assertSessionHasErrors('problem_description');
    }

    public function test_services_unticked_before_a_failed_booking_stay_unticked(): void
    {
        $link = '/book-appointment?need[]=brakes';
        $this->assertStringContainsString('hidden', $this->row($this->get($link)));
        $this->from($link)->post('/book-appointment', ['name' => 'K'])->assertRedirect($link);
        $this->assertStringNotContainsString('hidden', $this->row($this->get($link)));
    }

    /** The opening tag of Rafiq's row on the board. */
    private function row($page): string
    {
        preg_match('/<div class="board-row"[^>]*aria-label="Rafiq"[^>]*>/', $page->assertOk()->getContent(), $tag);

        return $tag[0];
    }

    public function test_the_car_model_is_needed_and_shown_but_the_address_is_optional(): void
    {
        $this->post('/book-appointment', $this->form(['car_model' => '']))->assertSessionHasErrors('car_model');
        $response = $this->post('/book-appointment', $this->form(['address' => '', 'car_model' => 'Honda Vezel']))->assertSessionHasNoErrors();
        $this->assertNull(Appointment::first()->address);
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Honda Vezel');
        $this->post('/track', ['phone' => '01712345678', 'car_license' => 'DHA-1'])->assertSee('Honda Vezel');
        // Bookings from before this field still open.
        Appointment::query()->update(['car_model' => null]);
        $this->get($response->headers->get('Location'))->assertOk()->assertDontSee('Car model');
    }

    public function test_one_detail_finds_appointments_but_only_both_open_them(): void
    {
        $this->post('/book-appointment', $this->form(['car_model' => 'Honda Vezel', 'problems' => [8 => 'Secret knock']]))->assertSessionHasNoErrors();
        foreach ([['phone' => '+880 1712-345678'], ['car_license' => 'dha 1']] as $one) {
            $this->post('/track', $one)->assertOk()->assertSee('Rafiq')->assertSee('Honda Vezel')
                ->assertDontSee('Secret knock')->assertDontSee('1001')->assertDontSee('Karim')->assertDontSee('signature=')->assertDontSee('Cancel ');
        }
        $this->post('/track', ['phone' => '01712345678'])->assertDontSee('DHA-1');
        $this->post('/track', ['car_license' => 'DHA-1'])->assertDontSee('01712345678');
        $this->post('/track', ['car_license' => 'HA-1'])->assertSee('No appointment matches');
        $this->post('/track', ['phone' => '01712345678', 'car_license' => 'DHA-1'])->assertSee('Secret knock')->assertSee('signature=');
        $this->delete('/track', ['phone' => '01712345678', 'car_license' => 'DHA-1', 'ids' => [Appointment::value('id')]])->assertMethodNotAllowed();
        $this->assertSame(1, Appointment::count());
    }

    public function test_track_filters_by_date_range(): void
    {
        foreach (['2030-01-08' => 'Audi', '2030-01-10' => 'BMW', '2030-01-12' => 'Citroen'] as $date => $model) {
            Appointment::create($this->booking(['appointment_date' => $date, 'car_model' => $model]));
        }
        $me = ['phone' => '01712345678'];
        $this->post('/track', $me + ['from' => '2030-01-10', 'to' => '2030-01-10'])->assertSee('BMW')->assertDontSee('Audi')->assertDontSee('Citroen');
        $this->post('/track', $me + ['from' => '2030-01-10'])->assertSee('Citroen')->assertDontSee('Audi');
        $this->post('/track', $me + ['to' => '2030-01-10', 'car_license' => 'DHA-1'])->assertSee('Audi')->assertDontSee('Citroen');
        $this->post('/track', $me + ['from' => '2030-06-01'])->assertSee('clear the dates');
        $this->post('/track', $me + ['from' => '1999-01-01', 'to' => '2040-01-01'])->assertSessionHasErrors(['from', 'to']);
        $this->post('/track', $me + ['from' => '2030-01-10', 'to' => '2030-01-09'])->assertSessionHasErrors('to');
        $this->post('/track', $me + ['from' => 'x', 'to' => ['y']])->assertSessionHasErrors(['from', 'to']);
        $this->post('/track', ['from' => '2030-01-10'])->assertSessionHasErrors('phone');
    }
}
