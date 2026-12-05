<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\BrandedMessage;
use App\Models\Event;
use App\Models\EventMedia;
use App\Models\EventRegistration;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tickets with QR check-in, confirmation messages, the attendees-only gallery and the thank-you. */
class EventTicketsAndGalleryTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, message: string}> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake(EventMedia::DISK);
        config(['cou_auth.admin_two_factor' => false, 'cou_auth.step_up.enabled' => false]);

        $outbox = &$this->sms;
        $this->app->instance(SmsSender::class, new class($outbox) extends SmsSender
        {
            public function __construct(private array &$outbox) {}

            public function send(string $phone, string $message): bool
            {
                $this->outbox[] = ['to' => $phone, 'message' => $message];

                return true;
            }
        });
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    private function event(): Event
    {
        return Event::query()->create([
            'title' => 'Youth Convention', 'category' => 'conference', 'starts_at' => now()->addWeek(),
            'venue' => 'Namirembe Cathedral', 'status' => 'published', 'registration_required' => true, 'fee' => 0,
        ]);
    }

    private function registration(Event $event, array $extra = []): EventRegistration
    {
        return EventRegistration::query()->create($extra + [
            'event_id' => $event->id, 'name' => 'Grace Akello', 'email' => 'grace@example.test', 'phone' => '256772000111',
            'status' => 'registered', 'payment_status' => 'not_required',
        ]);
    }

    public function test_registering_sends_a_ticket_by_email_and_sms_and_shows_it(): void
    {
        $event = $this->event();

        $response = $this->post(route('public.event.register.store', $event->qr_token), [
            'name' => 'Grace Akello', 'email' => 'grace@example.test', 'phone' => '0772000111',
        ]);

        $registration = EventRegistration::query()->sole();
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $registration->ticket_code);
        $response->assertRedirect($registration->ticketUrl());

        Mail::assertSent(BrandedMessage::class, fn (BrandedMessage $mail) => $mail->hasTo('grace@example.test')
            && str_contains($mail->subjectLine, "You're registered")
            && $mail->actionUrl === $registration->ticketUrl()
            && $mail->inlineImageCaption === $registration->formattedTicketCode());
        $this->assertStringContainsString($registration->formattedTicketCode(), $this->sms[0]['message']);
        $this->assertNotNull($registration->fresh()->confirmation_sent_at);

        $this->get($registration->ticketUrl())->assertOk()
            ->assertSee($registration->formattedTicketCode())
            ->assertSee('<svg', false);
        $this->get(route('events.ticket', $registration))->assertForbidden(); // unsigned, not the owner
    }

    public function test_staff_check_in_by_code_confirms_attendance_once(): void
    {
        $event = $this->event();
        $registration = $this->registration($event);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.events.check-in.lookup', $event), ['code' => strtolower($registration->formattedTicketCode())])
            ->assertSessionHas('checkin_success');

        $registration->refresh();
        $this->assertTrue($registration->hasAttended());
        $this->assertSame($admin->id, $registration->checked_in_by);
        Mail::assertSent(BrandedMessage::class, fn ($mail) => str_contains($mail->subjectLine, "You're checked in"));

        // Scanning again, or scanning the full QR link, does not check in twice.
        $this->post(route('admin.events.check-in.lookup', $event), ['code' => $registration->checkInUrl()])
            ->assertSessionHas('checkin_warning');
        Mail::assertSent(BrandedMessage::class, fn ($mail) => str_contains($mail->subjectLine, "You're checked in"), 1);

        $this->post(route('admin.events.check-in.lookup', $event), ['code' => 'NOPE2345'])->assertSessionHas('checkin_error');
    }

    public function test_ticket_qr_opens_a_confirm_page_for_staff_only(): void
    {
        $event = $this->event();
        $registration = $this->registration($event);

        $this->actingAs(User::factory()->create())->get($registration->checkInUrl())->assertForbidden();

        $this->actingAs($this->admin())->get($registration->checkInUrl())->assertOk()->assertSee('Check in Grace');
        $this->post(route('admin.events.check-in.confirm', $registration->ticket_code))
            ->assertRedirect(route('admin.events.check-in.ticket', $registration->ticket_code));
        $this->assertTrue($registration->fresh()->hasAttended());
    }

    public function test_gallery_is_for_attendees_and_staff_only(): void
    {
        $event = $this->event();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.events.media.store', $event), [
            'files' => [UploadedFile::fake()->image('one.jpg'), UploadedFile::fake()->create('clip.mp4', 300, 'video/mp4')],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['image', 'video'], $event->media()->pluck('type')->all());

        $member = User::factory()->create();
        $registration = $this->registration($event, ['user_id' => $member->id]);

        $this->actingAs($member)->get(route('events.gallery', $event))->assertForbidden();

        $registration->update(['attendance_status' => 'attended', 'attended_at' => now()]);
        $this->get(route('events.gallery', $event))->assertOk()->assertSee('Download all');
        $media = $event->media()->first();
        $this->get(route('events.gallery.media', [$event, $media]).'?download=1')
            ->assertOk()->assertHeader('content-disposition', 'attachment; filename=youth-convention-001.jpg');
        $this->get(route('events.gallery.zip', $event))->assertOk()->assertHeader('content-type', 'application/zip');
    }

    public function test_thank_you_reaches_attendees_with_a_working_gallery_link(): void
    {
        $event = $this->event();
        $attended = $this->registration($event, ['email' => 'came@example.test']);
        $attended->update(['attendance_status' => 'attended', 'attended_at' => now()]);
        $this->registration($event, ['name' => 'No Show', 'email' => 'absent@example.test']);

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.events.media.store', $event), ['files' => [UploadedFile::fake()->image('a.jpg')]]);
        $this->post(route('admin.events.thank-you', $event))->assertSessionHas('success');

        $sent = null;
        Mail::assertSent(BrandedMessage::class, function (BrandedMessage $mail) use (&$sent) {
            if (str_contains($mail->subjectLine, 'Thank you')) {
                $sent = $mail;
            }

            return true;
        });
        $this->assertNotNull($sent);
        $this->assertTrue($sent->hasTo('came@example.test'));
        Mail::assertNotSent(BrandedMessage::class, fn ($mail) => $mail->hasTo('absent@example.test') && str_contains($mail->subjectLine, 'Thank you'));

        // The emailed link works for a guest without an account.
        auth()->logout();
        $this->get($sent->actionUrl)->assertOk()->assertSee('Youth Convention');
        $this->get(route('events.gallery.media', [$event, $event->media()->first()]))->assertOk();

        // Sending again does not repeat it.
        $this->actingAs($admin)->post(route('admin.events.thank-you', $event))->assertSessionHas('success', 'Everyone who attended has already been thanked.');
    }
}
