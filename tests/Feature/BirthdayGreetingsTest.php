<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\BrandedMessage;
use App\Models\BirthdayGreeting;
use App\Models\NotificationPreference;
use App\Models\OrganisationUnit;
use App\Models\PlatformNotificationReceipt;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Notifications\FcmSender;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Birthday greetings: in the app with push, by SMS or else email, once a year, tracked for admins and leaders. */
class BirthdayGreetingsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, message: string}> */
    private array $sms = [];

    private bool $smsConfigured = true;

    private bool $smsWorks = true;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['cou_auth.admin_two_factor' => false, 'cou_youth.engagement_timezone' => 'Africa/Kampala']);
        Carbon::setTestNow(Carbon::parse('2026-06-15 08:00', 'Africa/Kampala'));

        $test = $this;
        $this->app->instance(SmsSender::class, new class($test) extends SmsSender
        {
            public function __construct(private BirthdayGreetingsTest $test) {}

            public function isConfigured(): bool
            {
                return $this->test->smsConfigured();
            }

            public function send(string $phone, string $message): bool
            {
                return $this->test->recordSms($phone, $message);
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function smsConfigured(): bool
    {
        return $this->smsConfigured;
    }

    public function recordSms(string $phone, string $message): bool
    {
        $this->sms[] = ['to' => $phone, 'message' => $message];

        return $this->smsWorks;
    }

    private function youth(string $dob, array $user = [], ?OrganisationUnit $unit = null): YouthProfile
    {
        $member = User::factory()->create($user + ['name' => 'Grace Akello', 'phone' => '256772000111', 'phone_verified_at' => now()]);

        return YouthProfile::query()->create(['user_id' => $member->id, 'date_of_birth' => $dob, 'age_category' => 'youth', 'organisation_unit_id' => $unit?->id]);
    }

    public function test_birthday_youth_get_an_sms_and_in_app_greeting_once(): void
    {
        $birthday = $this->youth('2004-06-15');
        $this->youth('2005-06-16', ['name' => 'Not Today', 'email' => 'other@example.test']);

        $this->artisan('birthdays:send')->expectsOutput('Sent 1 birthday greeting.')->assertSuccessful();

        $this->assertCount(1, $this->sms);
        $this->assertStringStartsWith('Happy birthday, Grace!', $this->sms[0]['message']);
        $this->assertStringNotContainsString('22', $this->sms[0]['message']); // never the age
        $this->assertSame(1, PlatformNotificationReceipt::query()->where('user_id', $birthday->user_id)->count());
        Mail::assertNothingSent(); // SMS worked, so no email

        $greeting = BirthdayGreeting::query()->sole();
        $this->assertSame(['sent', 'sent', null], [$greeting->status, $greeting->sms_status, $greeting->email_status]);

        // Running again the same day greets nobody twice.
        $this->artisan('birthdays:send')->expectsOutput('No new birthdays to greet today.');
        $this->assertCount(1, $this->sms);
    }

    public function test_email_is_used_when_sms_is_not_available_or_fails(): void
    {
        $this->smsConfigured = false;
        $this->youth('2004-06-15', ['email' => 'grace@example.test']);
        $this->artisan('birthdays:send');
        Mail::assertSent(BrandedMessage::class, fn ($mail) => $mail->hasTo('grace@example.test') && $mail->subjectLine === 'Happy birthday, Grace!');
        $this->assertSame(['skipped', 'sent'], [BirthdayGreeting::query()->value('sms_status'), BirthdayGreeting::query()->value('email_status')]);

        // SMS set up but the send fails: email as well.
        $this->smsConfigured = true;
        $this->smsWorks = false;
        $this->youth('2003-06-15', ['name' => 'John Okello', 'email' => 'john@example.test', 'phone' => '256772000222']);
        $this->artisan('birthdays:send');
        Mail::assertSent(BrandedMessage::class, fn ($mail) => $mail->hasTo('john@example.test'));
        $this->assertSame('failed', BirthdayGreeting::query()->latest('id')->value('sms_status'));
    }

    public function test_members_can_opt_out_and_feb_29_birthdays_are_greeted_on_feb_28(): void
    {
        $optedOut = $this->youth('2004-06-15');
        NotificationPreference::forUser($optedOut->user_id)->update(['birthdays' => false]);
        $this->artisan('birthdays:send')->expectsOutput('No new birthdays to greet today.');

        Carbon::setTestNow(Carbon::parse('2027-02-28 08:00', 'Africa/Kampala')); // 2027 has no 29 February
        $this->youth('2004-02-29', ['name' => 'Leap Day']);
        $this->artisan('birthdays:send')->expectsOutput('Sent 1 birthday greeting.');
    }

    public function test_switching_greetings_off_stops_them(): void
    {
        SiteSetting::set('birthday_greetings_enabled', '0');
        $this->youth('2004-06-15');
        $this->artisan('birthdays:send')->expectsOutput('Birthday greetings are switched off in Admin > Birthdays.');
        $this->assertSame(0, BirthdayGreeting::query()->count());
    }

    public function test_push_goes_through_firebase_with_a_birthday_type_and_dead_tokens_are_removed(): void
    {
        // A throwaway key for the test. Windows PHP builds need to be told where openssl.cnf is.
        $conf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + (is_file($conf) ? ['config' => $conf] : []);
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $pem, null, is_file($conf) ? ['config' => $conf] : []);
        $path = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($path, json_encode(['client_email' => 'push@test.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token']));
        config(['services.fcm.enabled' => true, 'services.fcm.project_id' => 'cou-youth', 'services.fcm.credentials_path' => $path]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'google-token', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['name' => 'projects/cou-youth/messages/1'])
                ->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);

        $profile = $this->youth('2004-06-15');
        foreach (['live-token', 'dead-token'] as $token) {
            DB::table('user_devices')->insert(['user_id' => $profile->user_id, 'platform' => 'android', 'push_token' => Crypt::encryptString($token), 'push_token_hash' => hash('sha256', $token), 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->artisan('birthdays:send');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'fcm.googleapis.com/v1/projects/cou-youth/messages:send')
            && $request->hasHeader('Authorization', 'Bearer google-token')
            && $request['message']['data']['type'] === 'birthday'
            && $request['message']['notification']['title'] === 'Happy birthday, Grace!');
        $this->assertSame(1, BirthdayGreeting::query()->value('push_devices'));
        $this->assertSame(1, DB::table('user_devices')->whereNotNull('push_token')->count());
        $this->assertTrue(app(FcmSender::class)->isConfigured());
        @unlink($path);
    }

    public function test_leaders_see_upcoming_birthdays_in_their_churches_without_ages(): void
    {
        $diocese = OrganisationUnit::query()->create(['name' => 'Mityana Diocese', 'type' => 'diocese']);
        $parish = OrganisationUnit::query()->create(['name' => 'St Andrew Parish', 'type' => 'parish', 'parent_id' => $diocese->id]);
        $elsewhere = OrganisationUnit::query()->create(['name' => 'Gulu Diocese', 'type' => 'diocese']);
        $this->youth('2004-06-15', ['name' => 'Grace Akello'], $parish);
        $this->youth('2006-06-18', ['name' => 'Peter Mukasa'], $parish);
        $this->youth('2004-06-16', ['name' => 'Far Away'], $elsewhere);

        $leader = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $leader->id, 'role' => 'diocesan_admin', 'organisation_unit_id' => $diocese->id, 'is_active' => true]);

        $this->actingAs($leader)->get(route('admin.birthdays.index'))
            ->assertOk()
            ->assertSeeInOrder(['Grace Akello', '15 June', 'Today', 'Peter Mukasa', '18 June', 'In 3 days'])
            ->assertDontSee('Far Away')
            ->assertDontSee('2004')
            ->assertDontSee('Save settings'); // settings are for platform admins

        // A leader can send today's greeting by hand; the log records who sent it.
        $profile = YouthProfile::query()->whereHas('user', fn ($q) => $q->where('name', 'Grace Akello'))->sole();
        $this->post(route('admin.birthdays.resend', $profile))->assertSessionHas('success');
        $this->assertSame($leader->id, BirthdayGreeting::query()->value('sent_by'));
        $this->put(route('admin.birthdays.settings'), ['message' => 'Happy birthday {first_name}!'])->assertForbidden();

        $farAway = YouthProfile::query()->whereHas('user', fn ($q) => $q->where('name', 'Far Away'))->sole();
        $this->post(route('admin.birthdays.resend', $farAway))->assertForbidden();
    }

    public function test_platform_admin_edits_the_greeting(): void
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)->put(route('admin.birthdays.settings'), ['enabled' => 1, 'sms' => 0, 'message' => 'Happy birthday {first_name}, from all of us!'])
            ->assertSessionHas('success');

        $this->youth('2004-06-15', ['email' => 'grace@example.test']);
        $this->artisan('birthdays:send');
        $this->assertCount(0, $this->sms); // SMS switched off: email instead
        Mail::assertSent(BrandedMessage::class, fn ($mail) => $mail->messageBody === 'Happy birthday Grace, from all of us!');
    }
}
