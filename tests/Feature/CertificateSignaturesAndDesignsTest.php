<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CertificateDesign;
use App\Models\Course;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Certificates\CertificateService;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CertificateSignaturesAndDesignsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function staff(string $role = 'super_admin', array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'is_active' => true]);

        return $user;
    }

    /** @return array<string, string> */
    private function template(array $overrides = []): array
    {
        return array_merge([
            'heading' => 'Certificate of Completion', 'accent_color' => '#4b2e83', 'border_color' => '#c9a227',
            'signatory_1_title' => 'Youth Coordinator',
        ], $overrides);
    }

    private function sentTo(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())
            ->map(fn ($sent) => $sent->getOriginalMessage()->getTo()[0]->getAddress())->values()->all();
    }

    /** A small transparent PNG, like the drawing pad sends. */
    private function drawnPng(): string
    {
        $image = imagecreatetruecolor(300, 100);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imageline($image, 10, 80, 290, 20, imagecolorallocate($image, 17, 24, 39));
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    public function test_admin_uploads_a_signature_and_it_is_printed_on_certificates(): void
    {
        $admin = $this->staff();

        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'course'), $this->template([
            'signatory_1_name' => 'Rev. Canon Peter',
            'signature_1' => UploadedFile::fake()->image('signature.png', 400, 120),
        ]))->assertSessionHasNoErrors();

        $path = app(CertificateTemplates::class)->get('course')['signatory_1_signature'];
        $this->assertNotSame('', $path);
        Storage::disk('local')->assertExists($path);

        $this->actingAs($admin)->get(route('admin.certificate-templates.signature', ['course', 1]))->assertOk();

        $youth = User::factory()->create(['name' => 'Ruth Achieng']);
        $certificate = app(CertificateService::class)->issue(Course::query()->create(['title' => 'Walking with Jesus', 'is_published' => true]), $youth);
        $this->actingAs($youth)->get(route('youth.certificates.course', $certificate))->assertOk()
            ->assertSee('class="sig-img" src="data:image/png;base64,', false)
            ->assertSee('Rev. Canon Peter');

        // Saving again without a new file keeps it; ticking remove deletes it.
        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'course'), $this->template())->assertSessionHasNoErrors();
        $this->assertSame($path, app(CertificateTemplates::class)->get('course')['signatory_1_signature']);

        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'course'), $this->template(['remove_signature_1' => '1']))->assertSessionHasNoErrors();
        $this->assertSame('', app(CertificateTemplates::class)->get('course')['signatory_1_signature']);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_admin_asks_a_person_to_sign_and_their_own_signature_is_used(): void
    {
        $admin = $this->staff();
        $bishop = $this->staff('events_manager', ['name' => 'Rt. Rev. Bishop Moses', 'email' => 'bishop@example.test']);
        $member = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'event'), $this->template(['signatory_2_user_id' => $member->id]))
            ->assertSessionHasErrors('signatory_2_user_id');

        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'event'), $this->template(['signatory_2_user_id' => $bishop->id, 'signatory_2_title' => 'Bishop']))
            ->assertSessionHasNoErrors();
        $this->assertSame(['bishop@example.test'], $this->sentTo());

        // Saving again does not email them a second time.
        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'event'), $this->template(['signatory_2_user_id' => $bishop->id, 'signatory_2_title' => 'Bishop']));
        $this->assertCount(1, $this->sentTo());

        $this->actingAs($admin)->get(route('admin.certificate-templates.index', ['type' => 'event']))->assertOk()
            ->assertSee('Waiting for Rt. Rev. Bishop Moses to add their signature');
        $this->actingAs($admin)->get(route('admin.certificate-templates.preview', 'event'))->assertOk()
            ->assertSee('Rt. Rev. Bishop Moses')->assertDontSee('class="sig-img"', false);

        $this->actingAs($bishop)->get(route('admin.dashboard'))->assertOk()->assertSee('You have been asked to sign event attendance certificates');
        $this->actingAs($bishop)->get(route('admin.profile.signature'))->assertOk()
            ->assertSee('Event attendance certificates, second signature line');

        $this->actingAs($bishop)->put(route('admin.profile.signature.update'), ['drawn_signature' => $this->drawnPng()])
            ->assertSessionHasErrors('confirm');
        $this->actingAs($bishop)->put(route('admin.profile.signature.update'), ['drawn_signature' => 'data:image/png;base64,bm90IGFuIGltYWdl', 'confirm' => '1'])
            ->assertSessionHasErrors('drawn_signature');
        $this->actingAs($bishop)->put(route('admin.profile.signature.update'), ['drawn_signature' => $this->drawnPng(), 'confirm' => '1'])
            ->assertSessionHasNoErrors();

        $path = $bishop->fresh()->signature_path;
        Storage::disk('local')->assertExists($path);
        $this->actingAs($bishop)->get(route('admin.profile.signature.image'))->assertOk();

        $this->actingAs($admin)->get(route('admin.certificate-templates.preview', 'event'))->assertOk()
            ->assertSee('class="sig-img" src="data:image/png;base64,', false);
        $this->actingAs($admin)->get(route('admin.certificate-templates.index', ['type' => 'event']))->assertDontSee('Waiting for Rt. Rev. Bishop Moses');

        $this->actingAs($bishop)->delete(route('admin.profile.signature.destroy'))->assertSessionHasNoErrors();
        $this->assertNull($bishop->fresh()->signature_path);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_admin_uploads_a_design_previews_it_and_activates_it(): void
    {
        $admin = $this->staff('content_manager');

        $this->actingAs($admin)->post(route('admin.certificate-templates.designs.store', 'course'), [
            'name' => 'Tall design', 'design' => UploadedFile::fake()->image('tall.png', 1000, 1400), 'content_top' => 50, 'text_color' => '#111111',
        ])->assertSessionHasErrors('design');

        $this->actingAs($admin)->post(route('admin.certificate-templates.designs.store', 'course'), [
            'name' => 'Gold 2027', 'design' => UploadedFile::fake()->image('gold.png', 1400, 990), 'content_top' => 60, 'text_color' => '#222222',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.certificate-templates.index', ['type' => 'designs']).'#designs-course');

        $design = CertificateDesign::query()->firstOrFail();
        $this->assertFalse($design->is_active);
        Storage::disk('local')->assertExists($design->image_path);

        $youth = User::factory()->create();
        $certificate = app(CertificateService::class)->issue(Course::query()->create(['title' => 'Walking with Jesus', 'is_published' => true]), $youth);
        $this->actingAs($youth)->get(route('youth.certificates.course', $certificate))->assertDontSee('design-bg', false);

        // Designs live on their own tab, listed under each kind of certificate.
        $this->actingAs($admin)->get(route('admin.certificate-templates.index'))->assertOk()
            ->assertSee('id="designs-course"', false)->assertDontSee('id="ct-form"', false);
        $this->actingAs($admin)->get(route('admin.certificate-templates.index', ['type' => 'designs']))->assertOk()
            ->assertSeeInOrder(['Uploaded designs', 'Course completion'])
            ->assertSee('id="designs-course"', false)->assertSee('id="designs-event"', false)
            ->assertSee('Gold 2027')->assertDontSee('id="ct-form"', false);
        $this->actingAs($admin)->get(route('admin.certificate-templates.index', ['type' => 'course']))->assertOk()
            ->assertSee('id="ct-form"', false)->assertDontSee('id="designs-course"', false);
        $this->actingAs($admin)->get(route('admin.certificate-templates.designs.image', $design))->assertOk();
        $this->actingAs($admin)->get(route('admin.certificate-templates.designs.preview', $design))->assertOk()
            ->assertSee('class="design-bg"', false)->assertSee('padding-top:60mm', false);

        $this->actingAs($admin)->post(route('admin.certificate-templates.designs.activate', $design))->assertSessionHasNoErrors();
        $this->assertTrue($design->fresh()->is_active);
        $this->actingAs($youth)->get(route('youth.certificates.course', $certificate))->assertOk()
            ->assertSee('class="design-bg"', false)->assertDontSee('<h1>Certificate of Completion</h1>', false);
        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = $this->actingAs($youth)->get(route('youth.certificates.course', [$certificate, 'download' => 1]));
            $pdf->assertOk();
            $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        }

        // Event certificates are not affected by a course design.
        $this->assertNull(app(CertificateTemplates::class)->activeDesign('event'));

        // A second design takes over when activated; only one is active per type.
        $this->actingAs($admin)->post(route('admin.certificate-templates.designs.store', 'course'), [
            'name' => 'Blue 2027', 'design' => UploadedFile::fake()->image('blue.jpg', 1400, 990), 'content_top' => 40, 'text_color' => '#000000', 'show_heading' => '1', 'activate' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Blue 2027'], CertificateDesign::query()->where('is_active', true)->pluck('name')->all());
        $this->actingAs($youth)->get(route('youth.certificates.course', $certificate))->assertSee('<h1>Certificate of Completion</h1>', false);

        $this->actingAs($admin)->post(route('admin.certificate-templates.designs.standard', 'course'))->assertSessionHasNoErrors();
        $this->assertSame(0, CertificateDesign::query()->where('is_active', true)->count());
        $this->actingAs($youth)->get(route('youth.certificates.course', $certificate))->assertDontSee('design-bg', false);

        $this->actingAs($admin)->delete(route('admin.certificate-templates.designs.destroy', $design))->assertSessionHasNoErrors();
        $this->assertModelMissing($design);
        Storage::disk('local')->assertMissing($design->image_path);
    }

    public function test_only_certificate_admins_manage_designs_but_any_admin_adds_their_signature(): void
    {
        $eventsManager = $this->staff('events_manager');

        $this->actingAs($eventsManager)->post(route('admin.certificate-templates.designs.store', 'event'), [
            'name' => 'Mine', 'design' => UploadedFile::fake()->image('x.png', 1400, 990), 'content_top' => 50, 'text_color' => '#000000',
        ])->assertForbidden();
        $this->actingAs($eventsManager)->get(route('admin.profile.signature'))->assertOk()->assertSee('You have not been asked to sign');
        $this->actingAs(User::factory()->create())->get(route('admin.profile.signature'))->assertForbidden();
    }
}
