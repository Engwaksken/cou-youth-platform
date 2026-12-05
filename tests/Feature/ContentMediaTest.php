<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Admin content can carry an uploaded image, an uploaded video and a link, shown on the public site. */
class ContentMediaTest extends TestCase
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

    private function payload(array $extra = []): array
    {
        return $extra + ['title' => 'Youth Week highlights', 'type' => 'news', 'status' => 'published', 'is_official' => 0];
    }

    public function test_admin_uploads_image_video_and_link_and_the_public_page_shows_them(): void
    {
        $this->actingAs($this->admin())->post(route('admin.content.store'), $this->payload([
            'image_file' => UploadedFile::fake()->image('cover.jpg', 800, 450),
            'video_file' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4'),
            'external_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]))->assertSessionHasNoErrors();

        $content = Content::query()->sole();
        $this->assertNull($content->body);
        Storage::disk('public')->assertExists($content->featured_image);
        Storage::disk('public')->assertExists($content->video_path);
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $content->embed_url);

        $this->get(route('public.news.show', $content))->assertOk()
            ->assertSee($content->image_url, false)
            ->assertSee('<figure class="post-hero post-hero-video">', false)
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);

        $this->get(route('public.news'))->assertOk()->assertSee($content->image_url, false);
        $this->getJson('/api/v1/content/'.$content->id)->assertJsonPath('data.embed_url', $content->embed_url);
    }

    public function test_plain_links_show_as_a_button_and_unsafe_links_are_rejected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.content.store'), $this->payload(['external_url' => 'javascript:alert(1)']))
            ->assertSessionHasErrors('external_url');

        $this->post(route('admin.content.store'), $this->payload(['external_url' => 'https://example.org/apply']))->assertSessionHasNoErrors();
        $this->get(route('public.news.show', Content::query()->sole()))->assertOk()
            ->assertSee('href="https://example.org/apply"', false)
            ->assertDontSee('<iframe', false);
    }

    public function test_replacing_removing_and_deleting_clean_up_files(): void
    {
        $this->actingAs($this->admin())->post(route('admin.content.store'), $this->payload([
            'body' => 'Text',
            'image_file' => UploadedFile::fake()->image('a.jpg'),
            'video_file' => UploadedFile::fake()->create('a.mp4', 100, 'video/mp4'),
        ]));
        $content = Content::query()->sole();
        $oldImage = $content->featured_image;
        $oldVideo = $content->video_path;

        $this->put(route('admin.content.update', $content), $this->payload([
            'body' => 'Text',
            'image_file' => UploadedFile::fake()->image('b.jpg'),
            'remove_video' => 1,
        ]))->assertSessionHasNoErrors();

        $content->refresh();
        Storage::disk('public')->assertMissing($oldImage);
        Storage::disk('public')->assertMissing($oldVideo);
        Storage::disk('public')->assertExists($content->featured_image);
        $this->assertNull($content->video_path);

        $this->delete(route('admin.content.destroy', $content));
        Storage::disk('public')->assertMissing($content->featured_image);
    }

    public function test_wrong_file_types_are_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('admin.content.store'), $this->payload([
            'image_file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
            'video_file' => UploadedFile::fake()->create('song.mp3', 10, 'audio/mpeg'),
        ]))->assertSessionHasErrors(['image_file', 'video_file']);

        $this->assertSame(0, Content::query()->count());
    }

    public function test_homepage_stories_show_pictures_and_open_the_post(): void
    {
        $this->actingAs($this->admin())->post(route('admin.content.store'), $this->payload([
            'type' => 'devotion', 'body' => 'Morning devotion text.',
            'image_file' => UploadedFile::fake()->image('cover.jpg'),
        ]));
        $this->post(route('admin.content.store'), $this->payload([
            'title' => 'Worship night video', 'external_url' => 'https://youtu.be/dQw4w9WgXcQ',
        ]));
        auth()->logout();

        [$devotion, $video] = [Content::query()->where('type', 'devotion')->sole(), Content::query()->where('type', 'news')->sole()];

        $this->get(route('home'))->assertOk()
            ->assertSee('class="cc-card"', false)
            ->assertSee($devotion->image_url, false)
            ->assertSee('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', false)
            ->assertSee('class="cc-play"', false)
            ->assertSee('class="cc-link" href="'.route('public.news.show', $devotion).'"', false)
            ->assertSee('class="cc-link" href="'.route('public.news.show', $video).'"', false);
    }

    public function test_post_page_has_article_layout_share_links_and_social_preview(): void
    {
        $this->actingAs($this->admin())->post(route('admin.content.store'), $this->payload([
            'summary' => 'A short summary.',
            'body' => "First paragraph.

Second paragraph.",
            'image_file' => UploadedFile::fake()->image('cover.jpg'),
        ]));
        auth()->logout();
        $content = Content::query()->sole();

        $this->get(route('public.news.show', $content))->assertOk()
            ->assertSee('<figure class="post-hero post-hero-image">', false)
            ->assertSee('<p>First paragraph.</p>', false)
            ->assertSee('<p>Second paragraph.</p>', false)
            ->assertSee('property="og:image" content="'.$content->image_url.'"', false)
            ->assertSee('https://wa.me/?text=', false)
            ->assertSee('1 min read');
    }
}
