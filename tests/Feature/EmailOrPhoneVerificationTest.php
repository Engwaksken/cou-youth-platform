<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\VerificationCodeMail;
use App\Models\LifeGroup;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Members verify their account by email (the default) or by mobile number. */
class EmailOrPhoneVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $emailCodes = [];

    /** @var list<array{to: string, message: string}> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['cou_auth.require_phone_verification' => true]);

        // Capture the code from each outgoing email.
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            // The code sits alone inside its own element; other six-digit numbers can appear in the markup.
            if (preg_match('/>\s*(\d{6})\s*</', (string) $event->message->getHtmlBody(), $m)) {
                $this->emailCodes[] = $m[1];
            }
        });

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

    public function test_verify_screen_offers_email_first_and_phone_as_an_option(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'grace@example.org']);

        $this->actingAs($user)->get(route('youth.dashboard'))->assertRedirect(route('verify.show'));
        $this->get(route('verify.show'))
            ->assertOk()
            ->assertSee('Verify your account')
            ->assertSee('grace@example.org')
            ->assertSee('Email me a code')
            ->assertSee(route('verify.show', ['method' => 'phone']), false);

        $this->get(route('verify.show', ['method' => 'phone']))->assertOk()->assertSee('Text me a code');
    }

    public function test_member_verifies_by_email_and_unlocks_the_portal(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'grace@example.org']);

        $this->actingAs($user)->post(route('verify.email.send'))->assertRedirect(route('verify.show', ['method' => 'email']));
        $this->assertCount(1, $this->emailCodes);
        $this->assertCount(0, $this->sms);
        $this->get(route('verify.show', ['method' => 'email']))->assertSee('gr***@example.org');

        $this->post(route('verify.email.check'), ['code' => $this->emailCodes[0]])->assertRedirect(route('youth.dashboard'));

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->phone_verified_at);
        $this->get(route('youth.dashboard'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'email.verified', 'user_id' => $user->id]);
    }

    public function test_wrong_email_code_is_rejected_and_resend_waits(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post(route('verify.email.send'));
        $wrong = $this->emailCodes[0] === '000000' ? '111111' : '000000';
        $this->post(route('verify.email.check'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);

        $this->post(route('verify.email.send'))->assertSessionHasErrors('code');
        $this->assertCount(1, $this->emailCodes, 'A second code is not sent within the resend wait.');
    }

    public function test_an_email_code_only_works_for_the_address_it_was_sent_to(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'old@example.org']);

        $this->actingAs($user)->post(route('verify.email.send'));
        $user->forceFill(['email' => 'new@example.org'])->save();

        $this->post(route('verify.email.check'), ['code' => $this->emailCodes[0]])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_member_can_switch_from_email_to_phone(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post(route('verify.email.send'));
        $this->post(route('verify.restart'), ['method' => 'phone'])->assertRedirect(route('verify.show', ['method' => 'phone']));

        $this->post(route('verify.phone.send'), ['phone' => '0772 123456'])->assertRedirect(route('verify.show', ['method' => 'phone']));
        preg_match('/\b(\d{6})\b/', $this->sms[0]['message'], $m);
        $this->post(route('verify.phone.check'), ['code' => $m[1]])->assertRedirect(route('youth.dashboard'));

        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_phone_can_be_the_default_or_the_only_method(): void
    {
        $user = User::factory()->unverified()->create();

        config(['cou_auth.verification.default_channel' => 'phone']);
        $this->actingAs($user)->get(route('verify.show'))->assertOk()->assertSee('Text me a code')->assertSee('Mobile number');

        config(['cou_auth.verification.channels' => ['phone']]);
        $this->get(route('verify.show', ['method' => 'email']))->assertOk()->assertSee('Text me a code')->assertDontSee('Email me a code');
        $this->post(route('verify.email.send'))->assertNotFound();
    }

    public function test_old_verify_phone_address_still_works(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/verify-phone')->assertRedirect(route('verify.show', ['method' => 'phone']));
    }

    public function test_api_member_can_verify_by_email(): void
    {
        $user = User::factory()->unverified()->create();
        $group = LifeGroup::create(['name' => 'Young Adults', 'member_limit' => 12, 'is_active' => true]);
        $this->actingAs($user, 'sanctum');

        $this->postJson("/api/v1/life-groups/{$group->id}/join")
            ->assertForbidden()
            ->assertJsonPath('code', 'phone_unverified')
            ->assertJsonPath('default_channel', 'email');

        $this->postJson('/api/v1/auth/email/request')->assertOk();
        $this->postJson('/api/v1/auth/email/verify', ['code' => $this->emailCodes[0]])->assertOk()->assertJsonPath('verified', true);

        $this->postJson("/api/v1/life-groups/{$group->id}/join")->assertSuccessful();
        $this->getJson('/api/v1/me')->assertJsonPath('verification.email_verified', true)->assertJsonPath('verification.verified', true);
    }

    public function test_security_page_shows_email_and_phone_status(): void
    {
        $user = User::factory()->create(['email' => 'grace@example.org', 'phone' => null, 'phone_verified_at' => null]);

        // For youth the security settings live in the profile page's Security tab.
        $this->actingAs($user)->get(route('account.security'))->assertRedirect(route('youth.profile').'#security');
        $this->get(route('youth.profile'))
            ->assertOk()
            ->assertSee('Email address')
            ->assertSee('gr***@example.org')
            ->assertSee('Verify number');
    }
}
