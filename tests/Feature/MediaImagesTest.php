<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MediaImagesTest extends TestCase
{
    use RefreshDatabase;

    private function asset(User $uploader, array $overrides = []): MediaAsset
    {
        return MediaAsset::query()->create(array_merge([
            'uploaded_by' => $uploader->id,
            'title' => 'PAYSCO 2026',
            'type' => 'image',
            'path' => 'media/poster.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'is_published' => true,
        ], $overrides));
    }

    public function test_media_api_gives_a_full_url_for_each_file(): void
    {
        $this->asset(User::factory()->create());

        $this->getJson('/api/v1/media?type=image')->assertOk()
            ->assertJsonPath('data.0.path', 'media/poster.jpg')
            ->assertJsonPath('data.0.url', url('storage/media/poster.jpg'));
    }

    public function test_admin_media_library_shows_image_previews(): void
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);
        $this->asset($admin);
        $this->asset($admin, ['title' => 'Sermon', 'type' => 'audio', 'path' => 'media/sermon.mp3', 'mime_type' => 'audio/mpeg']);

        $this->actingAs($admin)->get(route('admin.media.index'))->assertOk()
            ->assertSee('class="media-thumb" src="'.url('storage/media/poster.jpg').'"', false)
            ->assertSee('class="media-preview"', false)
            ->assertSee('fa-music', false);
    }
}
