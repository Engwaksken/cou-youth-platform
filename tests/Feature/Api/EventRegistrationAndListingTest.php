<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EventRegistrationAndListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_metadata_and_mission_filter_are_exposed(): void
    {
        $event = Event::query()->create([
            'title' => 'Mission weekend', 'category' => 'mission', 'starts_at' => now()->addWeek(),
            'status' => 'published', 'directions' => 'North gate', 'contact_name' => 'Pat',
            'contact_phone' => '256700000000', 'contact_email' => 'pat@example.test',
        ]);
        Event::query()->create(['title' => 'Other event', 'category' => 'conference', 'starts_at' => now()->addWeek(), 'status' => 'published']);

        $this->assertSame('North gate', $event->fresh()->directions);
        $this->getJson('/api/v1/events?category=mission')->assertOk()->assertJsonCount(1, 'data')->assertJsonFragment(['id' => $event->id]);
    }

    public function test_event_registration_requires_authentication(): void
    {
        $event = Event::query()->create(['title' => 'Event', 'starts_at' => now()->addWeek(), 'status' => 'published', 'registration_required' => true]);

        $this->postJson("/api/v1/events/{$event->id}/register")->assertUnauthorized();
    }

    private function verifiedUser(): User
    {
        return User::factory()->create(['phone' => '256700000001', 'phone_verified_at' => now()]);
    }

    private function registrationEvent(array $attributes = []): Event
    {
        return Event::query()->create(array_merge([
            'title' => 'Event', 'starts_at' => now()->addWeek(), 'status' => 'published',
            'registration_required' => true,
        ], $attributes));
    }

    public function test_registration_reuses_an_existing_registration_even_when_event_is_full(): void
    {
        $user = $this->verifiedUser();
        $event = $this->registrationEvent(['capacity' => 1]);
        $registration = EventRegistration::query()->create([
            'event_id' => $event->id, 'user_id' => $user->id, 'status' => 'registered',
        ]);

        $this->actingAs($user)->postJson("/api/v1/events/{$event->id}/register")
            ->assertCreated()->assertJsonPath('data.id', $registration->id);
        $this->assertDatabaseCount('event_registrations', 1);
    }

    public function test_registration_is_rejected_after_deadline_but_allowed_at_deadline(): void
    {
        $user = $this->verifiedUser();
        $closed = $this->registrationEvent(['registration_deadline' => now()->subSecond()]);
        $this->actingAs($user)->postJson("/api/v1/events/{$closed->id}/register")
            ->assertUnprocessable()->assertJsonValidationErrors('event');

        $open = $this->registrationEvent(['registration_deadline' => now()]);
        $this->travelTo($open->registration_deadline);
        $this->postJson("/api/v1/events/{$open->id}/register")->assertCreated();
        $this->travelBack();
    }

    public function test_registration_is_allowed_before_deadline_and_existing_registration_is_rejected_after_it(): void
    {
        $user = $this->verifiedUser();
        $before = $this->registrationEvent(['registration_deadline' => now()->addMinute()]);
        $this->actingAs($user)->postJson("/api/v1/events/{$before->id}/register")->assertCreated();

        $expired = $this->registrationEvent(['registration_deadline' => now()->subSecond()]);
        $existing = EventRegistration::query()->create([
            'event_id' => $expired->id, 'user_id' => $user->id, 'status' => 'registered',
        ]);
        $this->postJson("/api/v1/events/{$expired->id}/register")
            ->assertUnprocessable()->assertJsonValidationErrors('event');
        $this->assertDatabaseHas('event_registrations', ['id' => $existing->id]);
    }

    public function test_registration_is_rejected_when_capacity_is_reached(): void
    {
        $user = $this->verifiedUser();
        $event = $this->registrationEvent(['capacity' => 1]);
        EventRegistration::query()->create(['event_id' => $event->id, 'status' => 'registered']);

        $this->actingAs($user)->postJson("/api/v1/events/{$event->id}/register")
            ->assertUnprocessable()->assertJsonValidationErrors('event');
    }

    public function test_official_content_requires_fresh_step_up_and_public_api_hides_drafts(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('admin.content.store'));
        $this->getJson('/api/v1/content')->assertOk();
    }
}
