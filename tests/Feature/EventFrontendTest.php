<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Event;
use App\Models\GuardianConsent;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Phase 1 follow-up: event, registration and news views plus registration throttling. */
class EventFrontendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('event-registration');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    private function event(array $overrides = []): Event
    {
        return Event::query()->create(array_merge([
            'title' => 'Youth Convention',
            'category' => 'conference',
            'starts_at' => now()->addWeek(),
            'status' => 'published',
            'registration_required' => true,
            'fee' => 0,
            'currency' => 'UGX',
        ], $overrides));
    }

    // Admin forms

    public function test_admin_event_forms_include_new_fields_and_poster_controls(): void
    {
        $this->event(['poster_path' => 'events/posters/existing.jpg', 'directions' => 'Turn left at the cathedral']);

        $this->actingAs($this->admin())->get(route('admin.events.index'))
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="poster"', false)
            ->assertSee('name="remove_poster"', false)
            ->assertSee('name="directions"', false)
            ->assertSee('name="contact_name"', false)
            ->assertSee('name="contact_phone"', false)
            ->assertSee('name="contact_email"', false)
            ->assertSee('name="registration_deadline"', false)
            ->assertSee('name="registration_required"', false)
            ->assertSee('events/posters/existing.jpg', false)
            ->assertSee('Turn left at the cathedral');
    }

    public function test_unchecking_registration_required_in_the_admin_form_turns_it_off(): void
    {
        $event = $this->event();

        $this->actingAs($this->admin())->put(route('admin.events.update', $event), [
            'title' => $event->title,
            'starts_at' => $event->starts_at->toDateTimeString(),
            'currency' => 'UGX',
            'status' => 'published',
            'registration_required' => '0',
            'allow_external_registration' => '0',
            'remove_poster' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($event->fresh()->registration_required);
    }

    // Public list and filter

    public function test_public_events_page_offers_a_mission_filter_and_registration_status(): void
    {
        $this->event(['title' => 'Mission to Karamoja', 'category' => 'mission', 'registration_deadline' => now()->addDays(3)]);
        $this->event(['title' => 'Worship Night', 'category' => 'worship', 'registration_required' => false]);

        $this->get(route('public.events'))
            ->assertOk()
            ->assertSee('Mission opportunities')
            ->assertSee('Mission to Karamoja')
            ->assertSee('Worship Night')
            ->assertSee('Registration open')
            ->assertSee('No registration needed')
            ->assertSee('Register by');

        $this->get(route('public.events', ['category' => 'mission']))
            ->assertOk()
            ->assertSee('Mission to Karamoja')
            ->assertDontSee('Worship Night');
    }

    // Public detail page

    public function test_event_page_shows_details_contact_directions_and_deadline(): void
    {
        $event = $this->event([
            'category' => 'mission',
            'directions' => 'Board the bus at the diocese office.',
            'contact_name' => 'Rev. Okello',
            'contact_phone' => '0770 123456',
            'contact_email' => 'missions@example.org',
            'registration_deadline' => now()->addDays(2),
            'capacity' => 10,
        ]);

        $this->get(route('public.events.show', $event))
            ->assertOk()
            ->assertSee('Mission opportunity')
            ->assertSee('Board the bus at the diocese office.')
            ->assertSee('Rev. Okello')
            ->assertSee('tel:0770123456', false)
            ->assertSee('missions@example.org')
            ->assertSee('Registration deadline')
            ->assertSee('10 places left')
            ->assertSee('Register now')
            ->assertSee($event->registrationUrl(), false);
    }

    public function test_event_page_shows_closed_and_full_states_without_a_register_button(): void
    {
        $closed = $this->event(['title' => 'Closed Camp', 'registration_deadline' => now()->subDay()]);
        $this->get(route('public.events.show', $closed))
            ->assertOk()
            ->assertSee('Registration closed')
            ->assertDontSee('Register now');

        $full = $this->event(['title' => 'Full Retreat', 'capacity' => 1]);
        $full->registrations()->create(['name' => 'Someone', 'status' => 'registered', 'payment_status' => 'not_required']);
        $this->get(route('public.events.show', $full))
            ->assertOk()
            ->assertSee('This event is full')
            ->assertDontSee('Register now');
    }

    public function test_signed_in_member_registers_through_the_member_route(): void
    {
        $user = User::factory()->create();
        $event = $this->event();

        $this->actingAs($user)->get(route('public.events.show', $event))
            ->assertOk()
            ->assertSee(route('youth.events.register', $event), false);

        $event->registrations()->create(['user_id' => $user->id, 'status' => 'registered', 'payment_status' => 'not_required']);

        $this->actingAs($user)->get(route('public.events.show', $event))
            ->assertOk()
            ->assertSee("You're registered for this event.", false)
            ->assertDontSee('Register now');
    }

    // QR registration page

    public function test_registration_link_page_renders_the_form(): void
    {
        $event = $this->event();

        $this->get(route('public.event.register', $event->qr_token))
            ->assertOk()
            ->assertSee('name="name"', false)
            ->assertSee(route('public.event.register.store', $event->qr_token), false);
    }

    public function test_registration_link_page_explains_a_closed_event(): void
    {
        $event = $this->event(['registration_deadline' => now()->subHour()]);

        $this->get(route('public.event.register', $event->qr_token))
            ->assertStatus(410)
            ->assertSee('Registration for this event has closed.')
            ->assertDontSee('name="name"', false);
    }

    // Throttling

    public function test_guest_registration_link_is_rate_limited(): void
    {
        $event = $this->event();
        $url = route('public.event.register.store', $event->qr_token);

        for ($i = 0; $i < 3; $i++) {
            $this->post($url, ['name' => 'Guest '.$i, 'phone' => '0770000001'])->assertRedirect();
        }

        $this->post($url, ['name' => 'Guest again', 'phone' => '0770000001'])->assertStatus(429);
        // A different person on the same network can still register.
        $this->post($url, ['name' => 'Friend', 'phone' => '0770000002'])->assertRedirect();
    }

    public function test_member_event_registration_is_rate_limited(): void
    {
        $user = User::factory()->create();
        $event = $this->event();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('youth.events.register', $event))->assertRedirect();
        }

        $this->actingAs($user)->post(route('youth.events.register', $event))->assertStatus(429);
    }

    // Safeguarding

    public function test_teen_without_guardian_consent_cannot_register_through_the_qr_link(): void
    {
        config(['cou_auth.require_guardian_consent' => true]);
        $teen = User::factory()->create(['phone' => '256772000111', 'phone_verified_at' => now()]);
        YouthProfile::create(['user_id' => $teen->id, 'date_of_birth' => now()->subYears(15), 'age_category' => 'teen', 'interests' => []]);
        GuardianConsent::create(['user_id' => $teen->id, 'guardian_name' => 'Parent', 'relationship' => 'Father', 'guardian_phone' => '256701300400', 'status' => 'pending']);
        $event = $this->event();

        $this->actingAs($teen)
            ->post(route('public.event.register.store', $event->qr_token), ['name' => 'Teen'])
            ->assertSessionHasErrors('guardian_consent');

        $this->assertDatabaseMissing('event_registrations', ['event_id' => $event->id]);
    }

    // Youth pages

    public function test_youth_events_page_has_mission_filter_and_hides_register_for_closed_events(): void
    {
        $user = User::factory()->create();
        $this->event(['title' => 'Mission Week', 'category' => 'mission']);
        $this->event(['title' => 'Closed Rally', 'registration_deadline' => now()->subDay()]);

        $this->actingAs($user)->get(route('youth.events'))
            ->assertOk()
            ->assertSee('Mission opportunities')
            ->assertSee('Mission Week')
            ->assertSee('Closed Rally')
            ->assertSee('Registration closed');

        $this->actingAs($user)->get(route('youth.events', ['category' => 'mission']))
            ->assertOk()
            ->assertSee('Mission Week')
            ->assertDontSee('Closed Rally');
    }

    public function test_youth_calendar_filters_mission_events(): void
    {
        $user = User::factory()->create();
        $this->event(['title' => 'Mission Week', 'category' => 'mission']);
        $this->event(['title' => 'Choir Practice', 'category' => 'worship']);

        $this->actingAs($user)->get(route('youth.calendar', ['category' => 'mission']))
            ->assertOk()
            ->assertSee('Mission Week')
            ->assertDontSee('Choir Practice');
    }

    // News labelling

    public function test_news_labels_official_and_unofficial_content(): void
    {
        Content::query()->create(['type' => 'announcement', 'title' => 'Synod Statement', 'slug' => 'synod', 'body' => 'Body', 'is_official' => true, 'status' => 'published', 'published_at' => now()]);
        Content::query()->create(['type' => 'news', 'title' => 'Choir Wins Award', 'slug' => 'choir', 'body' => 'Body', 'is_official' => false, 'status' => 'published', 'published_at' => now()]);

        $this->get(route('public.news'))
            ->assertOk()
            ->assertSee('Official Church communication')
            ->assertSee('Not an official statement');

        $this->actingAs($this->admin())->get(route('admin.content.index'))
            ->assertOk()
            ->assertSee('Source')
            ->assertSee('Not official')
            ->assertSee('name="is_official" value="0"', false);
    }
}
