<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\GuardianConsent;
use App\Models\LifeGroup;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Concept section 8: phone OTP, two-step sign-in, step-up checks and guardian consent. */
class IdentityVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, message: string}> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cou_auth.require_phone_verification' => true,
            'cou_auth.admin_two_factor' => true,
            'cou_auth.step_up.enabled' => true,
            'cou_auth.require_guardian_consent' => true,
        ]);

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

    private function lastCode(): string
    {
        $this->assertNotEmpty($this->sms, 'No SMS was sent.');
        preg_match('/\b(\d{6})\b/', end($this->sms)['message'], $match);

        return $match[1];
    }

    private function admin(array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['password' => Hash::make('Password123!')]);
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    private function verifiedYouth(string $category = 'youth'): User
    {
        $user = User::factory()->create(['phone' => '256772000111', 'phone_verified_at' => now()]);
        YouthProfile::create([
            'user_id' => $user->id,
            'date_of_birth' => $category === 'teen' ? now()->subYears(15) : now()->subYears(20),
            'age_category' => $category,
            'interests' => [],
        ]);

        return $user;
    }

    public function test_unverified_youth_is_sent_to_verification_and_can_verify_by_sms(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('youth.dashboard'))->assertRedirect(route('verify.show'));

        $this->post(route('verify.phone.send'), ['phone' => '0772 123 456'])->assertRedirect(route('verify.show', ['method' => 'phone']));
        $this->assertSame('256772123456', $this->sms[0]['to']);

        $this->post(route('verify.phone.check'), ['code' => $this->lastCode()])->assertRedirect(route('youth.dashboard'));

        $user->refresh();
        $this->assertSame('256772123456', $user->phone);
        $this->assertNotNull($user->phone_verified_at);
        $this->get(route('youth.dashboard'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'phone.verified', 'user_id' => $user->id]);
    }

    public function test_web_sign_up_emails_a_code_by_default_and_the_phone_is_optional(): void
    {
        $payload = [
            'name' => 'New Member',
            'email' => 'new@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'date_of_birth' => now()->subYears(20)->toDateString(),
            'diocese_id' => $this->dioceseId(),
        ];

        $this->post(route('register.store'), $payload)->assertRedirect(route('verify.show', ['method' => 'email']));
        $this->assertCount(0, $this->sms, 'No SMS is sent when email is the default.');

        $this->get(route('verify.show', ['method' => 'email']))->assertOk()->assertSee('Enter your code')->assertSee('ne***@example.com');
        $code = \App\Models\VerificationCode::query()->latest('id')->firstOrFail();
        $this->assertSame('email', $code->channel);
    }

    public function test_web_sign_up_texts_a_code_when_phone_is_the_default(): void
    {
        config(['cou_auth.verification.default_channel' => 'phone']);

        $this->post(route('register.store'), [
            'name' => 'Phone Member', 'email' => 'phone@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
            'date_of_birth' => now()->subYears(20)->toDateString(), 'diocese_id' => $this->dioceseId(), 'phone' => '0772 123456',
        ])->assertRedirect(route('verify.show', ['method' => 'phone']));
        $this->assertSame('256772123456', $this->sms[0]['to']);

        $this->get(route('verify.show', ['method' => 'phone']))->assertOk()->assertSee('Enter your code')->assertSee('Resend code');
        $this->post(route('verify.phone.check'), ['code' => $this->lastCode()])->assertRedirect(route('youth.dashboard'));
        $this->assertNotNull(User::query()->where('email', 'phone@example.com')->value('phone_verified_at'));
    }

    public function test_sign_up_requires_a_phone_only_when_phone_is_the_only_method(): void
    {
        config(['cou_auth.verification.channels' => ['phone'], 'cou_auth.verification.default_channel' => 'phone']);

        $this->post(route('register.store'), [
            'name' => 'No Phone', 'email' => 'nophone@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
            'date_of_birth' => now()->subYears(20)->toDateString(), 'diocese_id' => $this->dioceseId(),
        ])->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_changing_a_verified_number_needs_a_fresh_check_first(): void
    {
        $user = $this->verifiedYouth();

        $this->actingAs($user)->get(route('verify.show', ['change' => 1]))->assertOk()->assertSee('Change your phone');
        $this->post(route('verify.phone.send'), ['phone' => '0701999888'])
            ->assertRedirect(route('two-factor.challenge', ['confirm' => 1]));
        $this->assertCount(0, $this->sms);

        $this->post(route('two-factor.send', ['confirm' => 1]));
        $this->assertSame('256772000111', end($this->sms)['to']);
        $this->post(route('two-factor.verify', ['confirm' => 1]), ['code' => $this->lastCode()]);

        $this->post(route('verify.phone.send'), ['phone' => '0701999888'])->assertRedirect(route('verify.show', ['method' => 'phone']));
        $this->assertSame('256701999888', end($this->sms)['to']);
    }

    public function test_a_code_stops_working_after_five_wrong_attempts(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('verify.phone.send'), ['phone' => '0772123456']);
        $code = $this->lastCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('verify.phone.check'), ['code' => $wrong])->assertSessionHasErrors('code');
        }

        $this->post(route('verify.phone.check'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_resend_waits_a_minute_and_a_number_verifies_only_one_account(): void
    {
        User::factory()->create(['phone' => '256772123456', 'phone_verified_at' => now()]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('verify.phone.send'), ['phone' => '0772123456'])->assertSessionHasErrors('phone');
        $this->assertCount(0, $this->sms);

        $this->post(route('verify.phone.send'), ['phone' => '0701999888'])->assertSessionHasNoErrors();
        $this->post(route('verify.phone.send'), ['phone' => '0701999888'])->assertSessionHasErrors('code');
        $this->assertCount(1, $this->sms);

        $this->travel(61)->seconds();
        $this->post(route('verify.phone.send'), ['phone' => '0701999888'])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->sms);
    }

    public function test_verified_youth_can_sign_in_with_mobile_number(): void
    {
        $user = User::factory()->create(['phone' => '256772123456', 'phone_verified_at' => now(), 'password' => Hash::make('Password123!')]);

        $this->post(route('login.attempt'), ['email' => '0772 123456', 'password' => 'Password123!'])
            ->assertRedirect(route('youth.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_number_cannot_be_used_to_sign_in(): void
    {
        User::factory()->create(['phone' => '256772123456', 'password' => Hash::make('Password123!')]);

        $this->post(route('login.attempt'), ['email' => '0772123456', 'password' => 'Password123!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_must_pass_two_step_sign_in_by_sms(): void
    {
        $admin = $this->admin(['phone' => '256772555666', 'phone_verified_at' => now()]);

        $this->post(route('admin.login.attempt'), ['email' => $admin->email, 'password' => 'Password123!']);
        $this->get(route('admin.dashboard'))->assertRedirect(route('two-factor.challenge'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Text a code to');

        $this->post(route('two-factor.send'))->assertSessionHasNoErrors();
        $this->assertSame('256772555666', end($this->sms)['to']);

        $this->post(route('two-factor.verify'), ['code' => $this->lastCode()])->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'two_factor.passed', 'user_id' => $admin->id]);
    }

    public function test_admin_without_verified_phone_gets_the_code_by_email(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('two-factor.challenge'))->assertOk()->assertSee('Email a code to');
        $this->post(route('two-factor.send'))->assertSessionHasNoErrors();
        $this->assertCount(0, $this->sms);
        $this->assertDatabaseHas('verification_codes', ['user_id' => $admin->id, 'purpose' => 'two_factor', 'channel' => 'email']);
    }

    public function test_sensitive_admin_actions_need_a_fresh_check(): void
    {
        $admin = $this->admin(['phone' => '256772555666', 'phone_verified_at' => now()]);
        $this->actingAs($admin)->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp()]);

        $this->get(route('admin.users.export.csv'))->assertOk();

        $this->travel(16)->minutes();
        $this->get(route('admin.users.export.csv'))
            ->assertRedirect(route('two-factor.challenge', ['confirm' => 1]));

        $this->post(route('two-factor.send', ['confirm' => 1]));
        $this->post(route('two-factor.verify', ['confirm' => 1]), ['code' => $this->lastCode()])
            ->assertRedirect(route('admin.users.export.csv'));
        $this->get(route('admin.users.export.csv'))->assertOk();
    }

    public function test_publishing_official_content_needs_a_fresh_check(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp() - 3600]);

        $payload = ['title' => 'Provincial notice', 'type' => 'announcement', 'body' => 'Notice body', 'status' => 'published', 'is_official' => 1];

        $this->post(route('admin.content.store'), $payload)->assertRedirect(route('two-factor.challenge', ['confirm' => 1]));
        $this->assertSame(0, Content::query()->count());

        $this->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp()])
            ->post(route('admin.content.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, Content::query()->count());
    }

    public function test_teen_sign_up_texts_the_guardian_who_confirms_consent_by_link_and_code(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Teen Member',
            'email' => 'teen@example.com',
            'phone' => '0772 100200',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'date_of_birth' => now()->subYears(15)->toDateString(),
            'guardian_name' => 'Parent Member',
            'guardian_relationship' => 'Mother',
            'guardian_phone' => '0701 300400',
            'guardian_confirmed' => true,
        ])->assertCreated()
            ->assertJsonPath('data.verification.code_channel', 'email')
            ->assertJsonPath('data.verification.email_code_sent', true)
            ->assertJsonPath('data.verification.phone_code_sent', false)
            ->assertJsonPath('data.verification.guardian_sms_sent', true);

        // The teen verifies by email (the default); only the guardian is texted.
        $this->assertSame(['256701300400'], array_column($this->sms, 'to'));
        $guardianSms = $this->sms[0]['message'];
        preg_match('#(https?://\S+/guardian/consent/\S+)#', $guardianSms, $link);
        preg_match('/code (\d{6})/', $guardianSms, $code);

        $consent = GuardianConsent::query()->firstOrFail();
        $this->get($link[1])->assertOk()->assertSee('Teen');
        $this->post($link[1], ['code' => $code[1], 'decision' => 'approve'])->assertSessionHasErrors('agree');
        $this->post($link[1], ['code' => $code[1], 'decision' => 'approve', 'agree' => 1])->assertSessionHasNoErrors();

        $consent->refresh();
        $this->assertSame('approved', $consent->status);
        $this->assertSame('guardian_otp', $consent->verification_method);
        $this->assertNotNull($response->json('data.token'));
    }

    public function test_guardian_link_rejects_a_tampered_signature(): void
    {
        $teen = $this->verifiedYouth('teen');
        $consent = GuardianConsent::create(['user_id' => $teen->id, 'guardian_name' => 'Parent', 'relationship' => 'Father', 'guardian_phone' => '256701300400', 'status' => 'pending']);

        $this->get(route('guardian.consent.show', $consent))->assertForbidden();
        $this->get(URL::temporarySignedRoute('guardian.consent.show', now()->addHour(), ['consent' => $consent->id]))->assertOk();
    }

    public function test_teen_stays_in_limited_mode_until_consent_is_given(): void
    {
        $teen = $this->verifiedYouth('teen');
        $consent = GuardianConsent::create(['user_id' => $teen->id, 'guardian_name' => 'Parent', 'relationship' => 'Father', 'guardian_phone' => '256701300400', 'status' => 'pending']);
        $group = LifeGroup::create(['name' => 'Teens Group', 'member_limit' => 12, 'is_active' => true, 'leader_user_id' => User::factory()->create()->id]);

        $this->actingAs($teen)->get(route('youth.dashboard'))->assertOk()->assertSee('Waiting for your parent or guardian');
        $this->post(route('youth.life-groups.join', $group))->assertSessionHasErrors('guardian_consent');
        $this->postJson("/api/v1/life-groups/{$group->id}/join")->assertForbidden()->assertJsonPath('code', 'guardian_consent_required');
        $this->assertDatabaseMissing('life_group_members', ['user_id' => $teen->id]);

        $consent->update(['status' => 'approved']);
        $teen->unsetRelation('guardianConsent');

        $this->post(route('youth.life-groups.join', $group))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('life_group_members', ['user_id' => $teen->id, 'status' => 'active']);
    }

    public function test_admin_api_login_returns_a_challenge_then_a_token(): void
    {
        $admin = $this->admin(['phone' => '256772555666', 'phone_verified_at' => now()]);

        $challenge = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'Password123!'])
            ->assertStatus(202)
            ->assertJsonPath('two_factor_required', true)
            ->assertJsonMissingPath('token')
            ->json('challenge');

        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $challenge, 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => 'forged', 'code' => $this->lastCode()])->assertStatus(422);

        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $challenge, 'code' => $this->lastCode()])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id']]);
    }

    public function test_api_phone_verification_gates_interactive_endpoints(): void
    {
        $user = User::factory()->unverified()->create();
        $group = LifeGroup::create(['name' => 'Young Adults', 'member_limit' => 12, 'is_active' => true]);
        $this->actingAs($user, 'sanctum');

        $this->postJson("/api/v1/life-groups/{$group->id}/join")->assertForbidden()->assertJsonPath('code', 'phone_unverified');

        $this->postJson('/api/v1/auth/phone/request', ['phone' => '0772123456'])->assertOk()->assertJsonPath('phone', '256772123456');
        $this->postJson('/api/v1/auth/phone/verify', ['phone' => '0772123456', 'code' => $this->lastCode()])->assertOk();

        $this->postJson("/api/v1/life-groups/{$group->id}/join")->assertSuccessful();
    }
}
