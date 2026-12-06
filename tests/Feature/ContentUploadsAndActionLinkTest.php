<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Support\ImageCompressor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Big photos are compressed instead of rejected; posts can carry an "Apply now" style button. */
class ContentUploadsAndActionLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['cou_auth.admin_two_factor' => false, 'cou_auth.step_up.enabled' => false]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    /** A real photo-like JPEG over the 8 MB limit (random pixels barely compress). */
    private function bigPhoto(int $width = 2400, int $height = 2000): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'big').'.jpg';
        $image = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        imagejpeg($image, $path, 100);
        imagedestroy($image);

        return new UploadedFile($path, 'phone-photo.jpg', 'image/jpeg', null, true);
    }

    public function test_photos_over_8_mb_are_compressed_not_rejected(): void
    {
        $photo = $this->bigPhoto();
        $this->assertGreaterThan(Content::IMAGE_MAX_KB * 1024, $photo->getSize());

        $this->actingAs($this->admin())->post(route('admin.content.store'), [
            'title' => 'Scholarship open', 'type' => 'scholarship', 'status' => 'published', 'is_official' => 0,
            'image_file' => $photo,
        ])->assertSessionHasNoErrors();

        $stored = Content::query()->sole()->featured_image;
        Storage::disk('public')->assertExists($stored);
        $this->assertStringEndsWith('.jpg', $stored);
        $this->assertLessThanOrEqual(Content::IMAGE_MAX_KB * 1024, Storage::disk('public')->size($stored));
    }

    public function test_compressor_shrinks_to_the_limit_and_keeps_small_files(): void
    {
        $big = $this->bigPhoto(1600, 1200);
        [$bytes, $extension] = ImageCompressor::compress($big->getRealPath(), 300, 1200);
        $this->assertSame('jpg', $extension);
        $this->assertLessThanOrEqual(300 * 1024, strlen($bytes));
        $size = getimagesizefromstring($bytes);
        $this->assertLessThanOrEqual(1200, max($size[0], $size[1]));

        $small = UploadedFile::fake()->image('small.png', 400, 300);
        $this->assertNull(ImageCompressor::compress($small->getRealPath(), 8192));
    }

    public function test_compressor_keeps_transparency(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'logo').'.png';
        $image = imagecreatetruecolor(3000, 1000);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledellipse($image, 1500, 500, 900, 900, imagecolorallocate($image, 200, 30, 60));
        imagepng($image, $path);

        [$bytes, $extension] = ImageCompressor::compress($path, 8192, 1200);
        $this->assertContains($extension, ['webp', 'png']);
        $out = imagecreatefromstring($bytes);
        $this->assertSame(127, (imagecolorat($out, 2, 2) >> 24) & 0x7F, 'corner stays transparent');
    }

    public function test_action_link_shows_as_a_button_on_the_post_list_and_api(): void
    {
        $this->actingAs($this->admin())->post(route('admin.content.store'), [
            'title' => 'Youth Leadership Scholarship', 'type' => 'scholarship', 'status' => 'published', 'is_official' => 0,
            'body' => 'Applications are open.',
            'action_url' => 'https://forms.example.org/apply',
        ])->assertSessionHasNoErrors();
        $content = Content::query()->sole();

        $this->get(route('public.news.show', $content))->assertOk()
            ->assertSee('class="post-action-btn" href="https://forms.example.org/apply"', false)
            ->assertSee('Apply now');
        $this->get(route('public.news'))->assertOk()->assertSee('class="cc-action" href="https://forms.example.org/apply"', false);

        $this->getJson('/api/v1/content/'.$content->id)
            ->assertJsonPath('data.action_link.url', 'https://forms.example.org/apply')
            ->assertJsonPath('data.action_link.label', 'Apply now');
    }

    public function test_action_link_uses_custom_text_and_rejects_unsafe_urls(): void
    {
        $admin = $this->admin();
        $base = ['title' => 'Camp', 'type' => 'news', 'status' => 'published', 'is_official' => 0];

        $this->actingAs($admin)->post(route('admin.content.store'), $base + ['action_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('action_url');

        $this->post(route('admin.content.store'), $base + ['action_url' => 'https://example.org/camp', 'action_label' => 'Register'])
            ->assertSessionHasNoErrors();
        $this->getJson('/api/v1/content/'.Content::query()->sole()->id)->assertJsonPath('data.action_link.label', 'Register');
    }

    public function test_posts_without_an_action_link_send_null(): void
    {
        $content = Content::query()->create(['type' => 'news', 'title' => 'News', 'slug' => 'news', 'status' => 'published']);

        $this->getJson('/api/v1/content/'.$content->id)->assertJsonPath('data.action_link', null);
    }
}
