<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Http\Controllers\Admin\EventController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class EventPosterAndCategoryFilterTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);
        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Poster event', 'category' => 'mission', 'description' => 'Description',
            'starts_at' => now()->addDays(5)->toDateTimeString(), 'currency' => 'UGX', 'status' => 'draft',
        ], $overrides);
    }

    private function event(array $overrides = []): Event
    {
        return Event::query()->create(array_merge([
            'title' => 'Event record', 'category' => 'mission', 'starts_at' => now()->addDays(5),
            'currency' => 'UGX', 'status' => 'draft',
        ], $overrides));
    }

    public function test_admin_can_upload_a_poster(): void
    {
        Storage::fake('public');
        $poster = UploadedFile::fake()->image('poster.jpg', 640, 360);
        $sourceContents = file_get_contents($poster->getRealPath());
        $this->actingAs($this->admin())->post(route('admin.events.store'), $this->payload([
            'poster' => $poster,
        ]))->assertSessionHasNoErrors();

        $path = Event::query()->firstOrFail()->poster_path;
        $this->assertNotEmpty($path);
        Storage::disk('public')->assertExists($path);
        $storedContents = Storage::disk('public')->get($path);
        $this->assertSame(strlen($sourceContents), strlen($storedContents));
        $this->assertSame($sourceContents, $storedContents);
    }

    public function test_uploaded_poster_path_uses_a_uuid_instead_of_the_original_filename(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin())->post(route('admin.events.store'), $this->payload([
            'poster' => UploadedFile::fake()->image('my-original-poster.jpg', 640, 360),
        ]))->assertSessionHasNoErrors();

        $path = Event::query()->firstOrFail()->poster_path;
        $this->assertMatchesRegularExpression('/^events\/posters\/[0-9a-f-]{36}\.jpg$/', $path);
        $this->assertStringNotContainsString('my-original-poster', $path);
    }

    public function test_admin_can_replace_an_event_poster_and_old_file_is_removed(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('events/posters/old.jpg', 'old');
        $event = $this->event(['poster_path' => 'events/posters/old.jpg']);
        $this->actingAs($this->admin())->put(route('admin.events.update', $event), $this->payload([
            'poster' => UploadedFile::fake()->image('new.png', 640, 360),
        ]))->assertSessionHasNoErrors();
        $this->assertNotSame('events/posters/old.jpg', $event->fresh()->poster_path);
        Storage::disk('public')->assertMissing('events/posters/old.jpg');
        Storage::disk('public')->assertExists($event->fresh()->poster_path);
    }

    public function test_admin_can_remove_an_event_poster(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('events/posters/remove.jpg', 'old');
        $event = $this->event(['poster_path' => 'events/posters/remove.jpg']);
        $this->actingAs($this->admin())->put(route('admin.events.update', $event), $this->payload(['remove_poster' => 1]))
            ->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->poster_path);
        Storage::disk('public')->assertMissing('events/posters/remove.jpg');
    }

    public function test_admin_deleting_an_event_removes_its_poster(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('events/posters/delete.jpg', 'poster');
        $event = $this->event(['poster_path' => 'events/posters/delete.jpg']);

        $this->actingAs($this->admin())->delete(route('admin.events.destroy', $event))
            ->assertRedirect();

        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        Storage::disk('public')->assertMissing('events/posters/delete.jpg');
    }

    public function test_deleting_an_event_keeps_a_poster_referenced_by_another_event(): void
    {
        Storage::fake('public');
        $path = 'events/posters/shared.jpg';
        Storage::disk('public')->put($path, 'poster');
        $event = $this->event(['poster_path' => $path]);
        $this->event(['poster_path' => $path]);

        $this->actingAs($this->admin())->delete(route('admin.events.destroy', $event))->assertRedirect();

        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_poster_cleanup_failure_does_not_fail_event_deletion_and_logs_warning(): void
    {
        $path = 'events/posters/undeletable.jpg';
        $event = $this->event(['poster_path' => $path]);
        $event->delete();
        $disk = Mockery::mock();
        $disk->shouldReceive('delete')->once()->with($path)->andThrow(new \RuntimeException('disk unavailable'));
        Storage::shouldReceive('disk')->once()->with('public')->andReturn($disk);
        Log::spy();

        $controller = app(EventController::class);
        $cleanupPoster = new \ReflectionMethod($controller, 'cleanupPoster');
        $cleanupPoster->invoke($controller, $path, $event->id);

        Log::shouldHaveReceived('warning')->once()->with('Unable to safely clean up event poster.', Mockery::on(
            fn (array $context): bool => ($context['path'] ?? null) === $path
                && ($context['event_id'] ?? null) === $event->id
                && ($context['exception'] ?? null) instanceof \RuntimeException,
        ));
    }

    public function test_non_image_poster_is_rejected(): void
    {
        $this->actingAs($this->admin())->from('/admin/events')->post(route('admin.events.store'), $this->payload([
            'poster' => UploadedFile::fake()->create('poster.pdf', 20, 'application/pdf'),
        ]))->assertSessionHasErrors('poster');
    }

    public function test_oversized_poster_is_rejected(): void
    {
        $this->actingAs($this->admin())->from('/admin/events')->post(route('admin.events.store'), $this->payload([
            'poster' => UploadedFile::fake()->image('large.jpg')->size(5121),
        ]))->assertSessionHasErrors('poster');
    }

    public function test_poster_with_invalid_dimensions_is_rejected(): void
    {
        $this->actingAs($this->admin())->from('/admin/events')->post(route('admin.events.store'), $this->payload([
            'poster' => UploadedFile::fake()->image('small.jpg', 319, 179),
        ]))->assertSessionHasErrors('poster');
    }

    public function test_client_cannot_spoof_poster_path(): void
    {
        $event = $this->event();
        $this->actingAs($this->admin())->put(route('admin.events.update', $event), $this->payload([
            'poster_path' => 'attacker/owned.jpg',
        ]))->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->poster_path);
    }

    public function test_public_mission_filter_only_returns_published_mission_events(): void
    {
        $mission = $this->event(['title' => 'Mission listing', 'status' => 'published']);
        $this->event(['title' => 'Other listing', 'category' => 'conference', 'status' => 'published']);
        $this->event(['title' => 'Draft mission', 'status' => 'draft']);
        $this->get(route('public.events', ['category' => 'mission']))->assertOk()
            ->assertViewHas('items', fn ($items) => $items->contains('id', $mission->id) && $items->count() === 1);
    }

    public function test_youth_mission_filter_only_returns_mission_events(): void
    {
        $youth = User::factory()->create();
        $mission = $this->event(['title' => 'Youth mission', 'status' => 'published']);
        $this->event(['title' => 'Youth other', 'category' => 'conference', 'status' => 'published']);
        $this->actingAs($youth)->get(route('youth.events', ['category' => 'mission']))->assertOk()
            ->assertViewHas('upcomingEvents', fn ($items) => $items->contains('id', $mission->id) && $items->count() === 1);
    }
}
