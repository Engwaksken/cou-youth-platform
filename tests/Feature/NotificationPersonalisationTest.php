<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\NotificationPreference;
use App\Models\PlatformNotification;
use App\Models\PlatformNotificationReceipt;
use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Notifications\PlatformUpdateNotificationService;
use App\Services\Notifications\TargetedNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificationPersonalisationTest extends TestCase
{
    use RefreshDatabase;

    private function youth(): User
    {
        $user = User::factory()->create();
        YouthProfile::create(['user_id' => $user->id, 'date_of_birth' => now()->subYears(20), 'age_category' => 'youth', 'interests' => []]);

        return $user;
    }

    private function receivedTitles(User $user): array
    {
        return PlatformNotificationReceipt::query()->where('user_id', $user->id)->with('notification')->get()
            ->map(fn ($r) => $r->notification->title)->all();
    }

    public function test_settings_page_starts_with_everything_on_and_saves_the_new_choices(): void
    {
        $user = $this->youth();

        $this->actingAs($user)->get(route('youth.notification-preferences'))
            ->assertOk()
            ->assertSee('General news')
            ->assertSee('Quiet hours')
            ->assertSee('Daily summary')
            ->assertSee('name="in_app" value="1" checked', false);

        $this->actingAs($user)->put(route('youth.notification-preferences.update'), [
            'in_app' => '1', 'email' => '1', 'quiet_hours' => '1',
            'quiet_start' => '22:30', 'quiet_end' => '06:00', 'email_frequency' => 'weekly',
        ])->assertSessionHasNoErrors();

        $preferences = NotificationPreference::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($preferences->quiet_hours);
        $this->assertSame('22:30', $preferences->quiet_start);
        $this->assertSame('06:00', $preferences->quiet_end);
        $this->assertSame('weekly', $preferences->email_frequency);
        $this->assertFalse($preferences->general);

        $this->actingAs($user)->put(route('youth.notification-preferences.update'), ['quiet_start' => '9pm', 'email_frequency' => 'hourly'])
            ->assertSessionHasErrors(['quiet_start', 'email_frequency']);
    }

    public function test_general_news_can_be_switched_off_but_personal_updates_still_arrive(): void
    {
        $user = $this->youth();
        NotificationPreference::forUser($user->id)->update(['general' => false]);
        $updates = app(PlatformUpdateNotificationService::class);

        $updates->notifyYouth('New church on the map', 'A new place to worship.');
        $updates->notifyYouth('Youth camp', 'Sign up now.', topic: 'events');
        $updates->notifyUsers([$user->id], 'Meet your mentor', 'Say hello.');

        $titles = $this->receivedTitles($user);
        $this->assertNotContains('New church on the map', $titles);
        $this->assertContains('Youth camp', $titles);
        $this->assertContains('Meet your mentor', $titles);
    }

    public function test_with_in_app_off_updates_are_kept_but_never_unread(): void
    {
        $user = $this->youth();
        $other = $this->youth();
        NotificationPreference::forUser($user->id)->update(['in_app' => false]);

        app(PlatformUpdateNotificationService::class)->notifyYouth('Youth camp', 'Sign up now.', topic: 'events');

        $this->assertNotNull(PlatformNotificationReceipt::query()->where('user_id', $user->id)->value('read_at'));
        $this->assertNull(PlatformNotificationReceipt::query()->where('user_id', $other->id)->value('read_at'));
    }

    public function test_quiet_hours_hold_back_phone_notifications_overnight(): void
    {
        config(['services.cou_push.bridge_url' => 'https://push.test/send', 'cou_youth.engagement_timezone' => 'Africa/Kampala']);
        Http::fake(['push.test/*' => Http::response(['ok' => true])]);
        $user = $this->youth();
        DB::table('user_devices')->insert(['user_id' => $user->id, 'platform' => 'android', 'push_token' => Crypt::encryptString('token-1'), 'push_token_hash' => hash('sha256', 'token-1'), 'created_at' => now(), 'updated_at' => now()]);
        NotificationPreference::forUser($user->id)->update(['quiet_hours' => true, 'quiet_start' => '21:00', 'quiet_end' => '07:00']);
        $updates = app(PlatformUpdateNotificationService::class);

        // 20:00 UTC is 23:00 in Kampala: inside quiet hours.
        Carbon::setTestNow(Carbon::parse('2026-12-04 20:00:00', 'UTC'));
        $updates->notifyYouth('Late update', 'Shh.', topic: 'events');
        Http::assertNothingSent();
        $this->assertContains('Late update', $this->receivedTitles($user));

        // 09:00 UTC is 12:00 in Kampala.
        Carbon::setTestNow(Carbon::parse('2026-12-05 09:00:00', 'UTC'));
        $updates->notifyYouth('Midday update', 'Hello.', topic: 'events');
        Http::assertSentCount(1);
        Carbon::setTestNow();
    }

    public function test_quiet_hours_work_within_one_day_and_across_midnight(): void
    {
        $tz = 'Africa/Kampala';
        $overnight = new NotificationPreference(['quiet_hours' => true, 'quiet_start' => '21:00', 'quiet_end' => '07:00']);
        $this->assertTrue($overnight->inQuietHours(Carbon::parse('2026-12-04 23:30', $tz)));
        $this->assertTrue($overnight->inQuietHours(Carbon::parse('2026-12-04 06:59', $tz)));
        $this->assertFalse($overnight->inQuietHours(Carbon::parse('2026-12-04 07:00', $tz)));

        $afternoon = new NotificationPreference(['quiet_hours' => true, 'quiet_start' => '13:00', 'quiet_end' => '15:00']);
        $this->assertTrue($afternoon->inQuietHours(Carbon::parse('2026-12-04 14:00', $tz)));
        $this->assertFalse($afternoon->inQuietHours(Carbon::parse('2026-12-04 16:00', $tz)));

        $off = new NotificationPreference(['quiet_hours' => false, 'quiet_start' => '00:00', 'quiet_end' => '23:59']);
        $this->assertFalse($off->inQuietHours(Carbon::parse('2026-12-04 12:00', $tz)));
    }

    /** Emails caught by the "array" test mailer, oldest first. */
    private function sentTo(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())
            ->map(fn ($sent) => $sent->getOriginalMessage()->getTo()[0]->getAddress())
            ->values()->all();
    }

    private function lastEmailHtml(): string
    {
        return (string) collect(app('mailer')->getSymfonyTransport()->messages())->last()->getOriginalMessage()->getHtmlBody();
    }

    public function test_summary_members_get_one_email_instead_of_one_per_update(): void
    {
        // A Friday morning in Kampala: daily summaries go out, weekly ones wait for Monday.
        Carbon::setTestNow(Carbon::parse('2026-12-04 03:00:00', 'UTC'));
        $instant = $this->youth();
        $daily = $this->youth();
        $weekly = $this->youth();
        NotificationPreference::forUser($instant->id);
        NotificationPreference::forUser($daily->id)->update(['email_frequency' => 'daily']);
        NotificationPreference::forUser($weekly->id)->update(['email_frequency' => 'weekly']);

        foreach (['First news', 'Second news'] as $title) {
            $notification = PlatformNotification::create(['title' => $title, 'body' => 'Details.', 'channel' => 'email', 'age_category' => 'all', 'is_active' => true, 'audience' => 'targeted', 'topic' => 'events']);
            app(TargetedNotificationService::class)->dispatch($notification);
        }

        // Only the member on "as they happen" got the two emails straight away.
        $this->assertSame([$instant->email, $instant->email], $this->sentTo());

        Carbon::setTestNow(Carbon::parse('2026-12-04 04:00:00', 'UTC'));
        $this->artisan('notifications:send-digests')->assertSuccessful();
        $this->assertSame([$instant->email, $instant->email, $daily->email], $this->sentTo());
        $this->assertStringContainsString('First news', $this->lastEmailHtml());
        $this->assertStringContainsString('Second news', $this->lastEmailHtml());

        // Running again the same day sends nothing new.
        $this->artisan('notifications:send-digests')->assertSuccessful();
        $this->assertCount(3, $this->sentTo());

        $this->artisan('notifications:send-digests', ['--weekly' => true])->assertSuccessful();
        $this->assertSame($weekly->email, $this->sentTo()[3] ?? null);
        Carbon::setTestNow();
    }
}
