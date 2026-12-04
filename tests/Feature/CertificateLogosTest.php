<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Certificates carry the Church of Uganda logo top left and the COU Youth logo top right. */
final class CertificateLogosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Cache::flush();
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);

        return $admin;
    }

    public function test_admin_uploads_the_cou_logo_in_branding_and_certificates_show_both_logos(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()
            ->assertSee('name="cou_logo"', false)
            ->assertSee('Church of Uganda logo');

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'logo' => UploadedFile::fake()->image('youth.png', 200, 200),
            'cou_logo' => UploadedFile::fake()->image('cou.png', 200, 200),
        ])->assertSessionHasNoErrors();

        $path = SiteSetting::get('cou_logo');
        $this->assertNotEmpty($path);
        Storage::disk('public')->assertExists($path);
        Cache::flush();

        $this->actingAs($admin)->get(route('admin.certificate-templates.preview', 'course'))->assertOk()
            ->assertSee('class="logo logo-left" src="data:image/png;base64,', false)
            ->assertSee('alt="Church of Uganda logo"', false)
            ->assertSee('class="logo logo-right" src="data:image/png;base64,', false)
            ->assertSee('alt="COU Youth logo"', false);

        // The admin settings page previews the saved logo.
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertSee('alt="Current Church of Uganda logo"', false);
    }

    public function test_cou_logo_can_be_replaced_and_removed(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put(route('admin.settings.update'), ['cou_logo' => UploadedFile::fake()->image('first.png')])->assertSessionHasNoErrors();
        $first = SiteSetting::get('cou_logo');

        $this->actingAs($admin)->put(route('admin.settings.update'), ['cou_logo' => UploadedFile::fake()->image('second.jpg')])->assertSessionHasNoErrors();
        $second = SiteSetting::get('cou_logo');
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);

        $this->actingAs($admin)->put(route('admin.settings.update'), ['remove_cou_logo' => '1'])->assertSessionHasNoErrors();
        $this->assertEmpty(SiteSetting::get('cou_logo'));
        Storage::disk('public')->assertMissing($second);

        $this->actingAs($admin)->get(route('admin.certificate-templates.preview', 'course'))->assertOk()
            ->assertDontSee('class="logo logo-left"', false);
    }

    public function test_cou_logo_must_be_png_or_jpeg(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'cou_logo' => UploadedFile::fake()->create('cou.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors('cou_logo');

        $this->assertEmpty(SiteSetting::get('cou_logo'));
    }

    public function test_turning_logos_off_hides_both(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'logo' => UploadedFile::fake()->image('youth.png'),
            'cou_logo' => UploadedFile::fake()->image('cou.png'),
        ])->assertSessionHasNoErrors();
        Cache::flush();

        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'course'), [
            'heading' => 'Certificate of Completion', 'organisation' => 'COU Youth', 'intro' => 'This certifies that',
            'achievement' => 'has completed', 'accent_color' => '#123456', 'border_color' => '#abcdef', 'show_logo' => '0',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('admin.certificate-templates.preview', 'course'))->assertOk()
            ->assertDontSee('class="logo logo-left"', false)
            ->assertDontSee('class="logo logo-right"', false);
    }
}
