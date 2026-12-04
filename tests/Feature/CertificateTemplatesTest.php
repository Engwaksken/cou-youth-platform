<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AcademyCertification;
use App\Models\AcademyTrack;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Event;
use App\Models\EventCertificate;
use App\Models\EventRegistration;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Certificates\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CertificateTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_edits_a_template_and_certificates_use_it(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.certificate-templates.index'))->assertOk()
            ->assertSee('Certificate Templates')->assertSee('Course completion')->assertSee('Event attendance')->assertSee('Leadership Academy');
        $this->actingAs($admin)->get(route('admin.certificate-templates.preview', 'course'))->assertOk()
            ->assertSee('Certificate of Completion')->assertSee('Grace Nakato');

        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'course'), [
            'heading' => 'Certificate of Discipleship', 'organisation' => 'Diocese of Testland Youth',
            'intro' => 'We joyfully certify that', 'achievement' => 'has faithfully completed',
            'message' => 'Well done, {name}, on finishing {title}.', 'signatory_1_name' => 'Rev. Canon Peter',
            'signatory_1_title' => 'Youth Chaplain', 'accent_color' => '#123456', 'border_color' => '#abcdef',
            'footer' => 'Quote {number} to verify.', 'show_logo' => '0',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.certificate-templates.index', ['type' => 'course']));

        $youth = User::factory()->create(['name' => 'Ruth Achieng']);
        $course = Course::query()->create(['title' => 'Walking with Jesus', 'is_published' => true]);
        $certificate = app(CertificateService::class)->issue($course, $youth);

        $this->actingAs($youth)->get(route('youth.certificates.course', $certificate))->assertOk()
            ->assertSee('Certificate of Discipleship')->assertSee('Diocese of Testland Youth')->assertSee('Ruth Achieng')
            ->assertSee('Well done, Ruth Achieng, on finishing Walking with Jesus.')->assertSee('Rev. Canon Peter')
            ->assertSee('Quote '.$certificate->certificate_number.' to verify.')->assertSee('#123456', false);

        // Another member cannot open it.
        $this->actingAs(User::factory()->create())->get(route('youth.certificates.course', $certificate))->assertNotFound();

        // Reset brings the standard wording back.
        $this->actingAs($admin)->put(route('admin.certificate-templates.update', 'course'), ['reset' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($youth)->get(route('youth.certificates.course', $certificate))->assertSee('Certificate of Completion');
    }

    public function test_template_colours_are_checked(): void
    {
        $this->actingAs($this->admin())->put(route('admin.certificate-templates.update', 'event'), [
            'heading' => 'Certificate', 'accent_color' => 'red;}</style><script>', 'border_color' => '#abcdef',
        ])->assertSessionHasErrors('accent_color');
    }

    public function test_preview_shows_unsaved_changes_without_saving(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.certificate-templates.preview', 'event'), [
            'heading' => 'Draft heading', 'accent_color' => '#111111', 'border_color' => '#222222',
        ])->assertOk()->assertSee('Draft heading')->assertSee('Diocesan Youth Conference');
        $this->actingAs($admin)->get(route('admin.certificate-templates.preview', 'event'))->assertSee('Certificate of Attendance')->assertDontSee('Draft heading');
    }

    public function test_youth_cannot_edit_templates(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.certificate-templates.index'))->assertForbidden();
    }

    public function test_attendees_get_event_certificates_once(): void
    {
        $admin = $this->admin();
        $event = Event::query()->create(['title' => 'Youth Conference 2026', 'starts_at' => now()->subDay(), 'status' => 'completed', 'venue' => 'Cathedral Hall']);
        $member = User::factory()->create(['name' => 'Daniel Ouma']);
        $attended = EventRegistration::query()->create(['event_id' => $event->id, 'user_id' => $member->id, 'status' => 'registered', 'attendance_status' => 'attended', 'attended_at' => now()]);
        $guest = EventRegistration::query()->create(['event_id' => $event->id, 'name' => 'Guest Visitor', 'status' => 'registered', 'attendance_status' => 'attended', 'attended_at' => now()]);
        EventRegistration::query()->create(['event_id' => $event->id, 'user_id' => User::factory()->create()->id, 'status' => 'registered', 'attendance_status' => 'absent']);

        $this->actingAs($admin)->get(route('admin.events.index'))->assertOk()->assertSee('Issue certificates')->assertSee('0 of 2 attendees have a certificate');
        $this->actingAs($admin)->post(route('admin.events.certificates.issue', $event))->assertSessionHas('success', fn ($m) => str_contains($m, '2 certificates issued'));
        $this->actingAs($admin)->post(route('admin.events.certificates.issue', $event))->assertSessionHas('success', fn ($m) => str_contains($m, 'already has a certificate'));
        $this->assertSame(2, EventCertificate::query()->count());

        $mine = EventCertificate::query()->where('event_registration_id', $attended->id)->firstOrFail();
        $this->actingAs($member)->get(route('youth.certificates'))->assertOk()->assertSee('Youth Conference 2026')->assertSee('Certificate of attendance');
        $this->actingAs($member)->get(route('youth.certificates.event', $mine))->assertOk()
            ->assertSee('Certificate of Attendance')->assertSee('Daniel Ouma')->assertSee('Cathedral Hall');

        // Guests have no account: admins print theirs.
        $guestCertificate = EventCertificate::query()->where('event_registration_id', $guest->id)->firstOrFail();
        $this->actingAs($admin)->get(route('admin.events.certificates.show', [$event, $guestCertificate]))->assertOk()->assertSee('Guest Visitor');
        $this->actingAs($member)->get(route('youth.certificates.event', $guestCertificate))->assertNotFound();
    }

    public function test_my_certificates_lists_every_kind_with_view_and_pdf(): void
    {
        $youth = User::factory()->create(['name' => 'Esther Nambi']);
        $course = Course::query()->create(['title' => 'Prayer Basics', 'is_published' => true]);
        $courseCertificate = CourseCertificate::query()->create(['course_id' => $course->id, 'user_id' => $youth->id, 'uuid' => 'u-1', 'certificate_number' => 'COU-2026-0001-000001', 'issued_at' => now()]);
        $track = AcademyTrack::query()->create(['title' => 'Servant Leaders', 'level' => 'foundation', 'is_published' => true]);
        $certification = AcademyCertification::query()->create(['academy_track_id' => $track->id, 'user_id' => $youth->id, 'status' => 'certified', 'signed_off_at' => now(), 'certificate_number' => 'COU-L-2026-0001']);

        $this->actingAs($youth)->get(route('youth.certificates'))->assertOk()
            ->assertSee('Prayer Basics')->assertSee('Servant Leaders')->assertSee('Leadership certificate')
            ->assertSee(route('youth.certificates.course', [$courseCertificate, 'download' => 1]), false)
            ->assertSee(route('youth.academy.certificate', $certification), false);
        $this->actingAs($youth)->get(route('youth.academy.certificate', $certification))->assertOk()
            ->assertSee('Certificate of Leadership')->assertSee('Esther Nambi')->assertSee('Servant Leaders');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }
}
