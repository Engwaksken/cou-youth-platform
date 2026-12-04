<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\Event;
use App\Models\EventCertificate;
use App\Models\EventRegistration;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CertificatesApiTest extends TestCase
{
    use RefreshDatabase;

    private function eventCertificate(User $member, string $title = 'Youth Conference 2026'): EventCertificate
    {
        $event = Event::query()->create(['title' => $title, 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDay(), 'status' => 'completed', 'venue' => 'Cathedral Hall']);
        $registration = EventRegistration::query()->create(['event_id' => $event->id, 'user_id' => $member->id, 'status' => 'registered', 'attendance_status' => 'attended', 'attended_at' => now()]);

        return EventCertificate::query()->create([
            'uuid' => (string) Str::uuid(), 'event_id' => $event->id, 'event_registration_id' => $registration->id, 'user_id' => $member->id,
            'recipient_name' => $member->name, 'certificate_number' => 'EVT-'.Str::upper(Str::random(8)), 'issued_at' => now(),
        ]);
    }

    public function test_the_app_lists_course_and_event_certificates_when_it_asks_for_events(): void
    {
        $member = User::factory()->create(['name' => 'Daniel Ouma']);
        $course = app(CertificateService::class)->issue(Course::query()->create(['title' => 'Walking with Jesus', 'is_published' => true]), $member);
        $event = $this->eventCertificate($member);
        $this->eventCertificate(User::factory()->create(), 'Someone else');
        Sanctum::actingAs($member);

        // Older app versions: course certificates only, in the same shape as before.
        $this->getJson('/api/v1/certificates')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.course.title', 'Walking with Jesus');

        $rows = collect($this->getJson('/api/v1/certificates?include=events')->assertOk()->assertJsonCount(2, 'data')->json('data'))->keyBy('kind');
        $this->assertSame('Walking with Jesus', $rows['course']['title']);
        $this->assertSame($course->id, $rows['course']['id']);
        $this->assertSame('Youth Conference 2026', $rows['event']['title']);
        $this->assertSame('Certificate of attendance', $rows['event']['label']);
        $this->assertStringContainsString('Cathedral Hall', $rows['event']['details']);

        $this->getJson("/api/v1/certificates/events/{$event->id}")->assertOk()->assertJsonPath('data.certificate_number', $event->certificate_number);
    }

    public function test_members_only_get_links_to_their_own_certificates_and_the_links_open_without_sign_in(): void
    {
        $member = User::factory()->create(['name' => 'Daniel Ouma']);
        $mine = $this->eventCertificate($member);
        $theirs = $this->eventCertificate(User::factory()->create());
        Sanctum::actingAs($member);

        $this->getJson("/api/v1/certificates/events/{$theirs->id}")->assertNotFound();
        $this->postJson("/api/v1/certificates/event/{$theirs->id}/links")->assertNotFound();

        $links = $this->postJson("/api/v1/certificates/event/{$mine->id}/links")->assertOk()->json('data');
        $this->assertStringContainsString('signature=', $links['view_url']);

        $this->app['auth']->forgetGuards();
        $this->get($links['view_url'])->assertOk()->assertSee('Daniel Ouma')->assertSee('Certificate of Attendance')
            ->assertSee('Download PDF')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // Changing the link (another certificate) breaks the signature.
        $this->get(str_replace("/event/{$mine->id}", "/event/{$theirs->id}", $links['view_url']))->assertForbidden();

        $this->travel(16)->minutes();
        $this->get($links['view_url'])->assertForbidden();
    }

    public function test_course_certificates_get_links_too(): void
    {
        $member = User::factory()->create(['name' => 'Ruth Achieng']);
        $certificate = app(CertificateService::class)->issue(Course::query()->create(['title' => 'Walking with Jesus', 'is_published' => true]), $member);
        Sanctum::actingAs($member);

        $links = $this->postJson("/api/v1/certificates/course/{$certificate->id}/links")->assertOk()->json('data');
        $this->app['auth']->forgetGuards();
        $this->get($links['view_url'])->assertOk()->assertSee('Ruth Achieng')->assertSee('Walking with Jesus');

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = $this->get($links['pdf_url']);
            $pdf->assertOk();
            $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        }
    }
}
