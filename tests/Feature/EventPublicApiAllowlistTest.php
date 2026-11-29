<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EventPublicApiAllowlistTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_event_response_includes_public_metadata_and_contact_but_excludes_internal_fields(): void
    {
        $event = Event::query()->create([
            'title' => 'Public API event',
            'starts_at' => now()->addWeek(),
            'status' => 'published',
            'directions' => 'Use the north entrance',
            'contact_name' => 'Event Desk',
            'contact_phone' => '256700000000',
            'contact_email' => 'events@example.test',
            'qr_token' => 'private-qr-token',
            'external_registration_url' => 'https://private.example.test/register',
            'allow_external_registration' => true,
        ]);

        $response = $this->getJson("/api/v1/events/{$event->id}")->assertOk();
        $response->assertJsonPath('data.directions', 'Use the north entrance')
            ->assertJsonPath('data.contact_name', 'Event Desk')
            ->assertJsonPath('data.contact_phone', '256700000000')
            ->assertJsonPath('data.contact_email', 'events@example.test');

        foreach (['qr_token', 'created_by', 'organisation_unit_id', 'external_registration_url', 'allow_external_registration'] as $field) {
            $response->assertJsonMissingPath("data.{$field}");
        }

        $this->getJson('/api/v1/events')->assertOk()
            ->assertJsonFragment(['title' => 'Public API event'])
            ->assertJsonMissingPath('data.0.qr_token')
            ->assertJsonMissingPath('data.0.external_registration_url');
    }
}
