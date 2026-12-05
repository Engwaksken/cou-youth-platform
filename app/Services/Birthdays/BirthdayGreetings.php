<?php

declare(strict_types=1);

namespace App\Services\Birthdays;

use App\Mail\BrandedMessage;
use App\Models\BirthdayGreeting;
use App\Models\NotificationPreference;
use App\Models\PlatformNotification;
use App\Models\PlatformNotificationReceipt;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Notifications\NotificationDeliveryService;
use App\Services\Sms\SmsSender;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * A birthday greeting from the church to each young person, once a year on their birthday:
 * in the app (with a push to their phone) and by SMS, or by email when SMS is not available.
 * Members can switch it off in their notification settings. Birth years and ages are never shown.
 */
final class BirthdayGreetings
{
    public const DEFAULT_MESSAGE = "Happy birthday, {first_name}! Today your church family thanks God for you. \"The LORD bless you and keep you; the LORD make his face shine on you and be gracious to you.\" (Numbers 6:24-25). Have a blessed year ahead!";

    public function __construct(
        private NotificationDeliveryService $delivery,
        private SmsSender $sms,
    ) {}

    // Settings (Admin > Birthdays)

    public function enabled(): bool
    {
        return SiteSetting::get('birthday_greetings_enabled', '1') === '1';
    }

    public function smsEnabled(): bool
    {
        return SiteSetting::get('birthday_sms_enabled', '1') === '1';
    }

    public function messageTemplate(): string
    {
        return trim((string) SiteSetting::get('birthday_message', '')) ?: self::DEFAULT_MESSAGE;
    }

    public function message(User $user): string
    {
        $first = Str::of((string) $user->name)->trim()->before(' ')->toString() ?: 'friend';

        return strtr($this->messageTemplate(), ['{first_name}' => $first, '{name}' => trim((string) $user->name) ?: $first]);
    }

    /** Today in the members' time zone (Uganda), so greetings go out on the right day. */
    public function today(): Carbon
    {
        return Carbon::now(NotificationPreference::timezone())->startOfDay();
    }

    // Who has a birthday

    /**
     * Profiles with a birthday on the given day. Members born on 29 February are greeted on
     * 28 February in years without a 29th.
     */
    public function celebrantsOn(CarbonInterface $day): Builder
    {
        $query = YouthProfile::query()
            ->with('user')
            ->whereNotNull('date_of_birth')
            ->whereHas('user')
            ->where(function (Builder $q) use ($day): void {
                $q->where(fn (Builder $q) => $q->whereMonth('date_of_birth', $day->month)->whereDay('date_of_birth', $day->day));
                if ($day->month === 2 && $day->day === 28 && ! $day->isLeapYear()) {
                    $q->orWhere(fn (Builder $q) => $q->whereMonth('date_of_birth', 2)->whereDay('date_of_birth', 29));
                }
            });

        if (Schema::hasColumn('notification_preferences', 'birthdays')) {
            $query->whereNotIn('user_id', NotificationPreference::query()->where('birthdays', false)->select('user_id'));
        }

        return $query;
    }

    /**
     * Birthdays in the next $days days (today included), soonest first, for leaders to follow up.
     * Takes an already scoped profile query. Each row has the profile and its next birthday date.
     *
     * @return Collection<int, array{profile: YouthProfile, date: Carbon, greeting: ?BirthdayGreeting}>
     */
    public function upcoming(Builder $profiles, int $days = 30): Collection
    {
        $today = $this->today();
        $end = $today->copy()->addDays($days - 1);
        $months = collect(range(0, (int) ceil($days / 28) + 1))->map(fn ($i) => $today->copy()->startOfMonth()->addMonths($i)->month)->unique()->values()->all();

        $rows = $profiles->clone()
            ->with(['user:id,name', 'organisationUnit:id,name'])
            ->whereNotNull('date_of_birth')
            ->whereHas('user')
            ->where(function (Builder $q) use ($months): void {
                foreach ($months as $month) {
                    $q->orWhereMonth('date_of_birth', $month);
                }
            })
            ->get(['id', 'user_id', 'organisation_unit_id', 'date_of_birth'])
            ->map(function (YouthProfile $profile) use ($today): array {
                return ['profile' => $profile, 'date' => $this->nextBirthday($profile->date_of_birth, $today)];
            })
            ->filter(fn (array $row) => $row['date']->lte($end))
            ->sortBy(fn (array $row) => $row['date']->timestamp)
            ->values();

        $greetings = BirthdayGreeting::query()
            ->where('year', $today->year)
            ->whereIn('user_id', $rows->pluck('profile.user_id'))
            ->get()->keyBy('user_id');

        return $rows->map(fn (array $row) => $row + ['greeting' => $greetings->get($row['profile']->user_id)]);
    }

    public function nextBirthday(CarbonInterface $dateOfBirth, CarbonInterface $from): Carbon
    {
        $from = Carbon::instance($from)->startOfDay();
        foreach ([$from->year, $from->year + 1] as $year) {
            $day = ($dateOfBirth->month === 2 && $dateOfBirth->day === 29 && ! Carbon::create($year)->isLeapYear()) ? 28 : $dateOfBirth->day;
            $date = Carbon::create($year, $dateOfBirth->month, $day, 0, 0, 0, $from->getTimezone());
            if ($date->gte($from)) {
                return $date;
            }
        }

        return $from; // not reached
    }

    // Sending

    /** Greets everyone whose birthday is today and who has not been greeted this year. Returns how many. */
    public function sendForToday(): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $today = $this->today();
        $sent = 0;
        $this->celebrantsOn($today)
            ->whereNotIn('user_id', BirthdayGreeting::query()->where('year', $today->year)->select('user_id'))
            ->chunkById(100, function ($profiles) use ($today, &$sent): void {
                foreach ($profiles as $profile) {
                    $this->greet($profile, $today);
                    $sent++;
                }
            });

        return $sent;
    }

    /** Greets one member now and records how it went. A second call in the same year updates that record (a resend). */
    public function greet(YouthProfile $profile, ?CarbonInterface $day = null, ?User $sentBy = null): BirthdayGreeting
    {
        $day ??= $this->today();
        $user = $profile->user;
        $record = ['in_app' => false, 'push_devices' => 0, 'sms_status' => null, 'email_status' => null, 'error' => null];
        $message = $this->message($user);
        $title = 'Happy birthday, '.(Str::of((string) $user->name)->trim()->before(' ')->toString() ?: 'friend').'!';

        try {
            // In the app's notifications, with a push to every phone the member uses.
            $notification = PlatformNotification::query()->create([
                'title' => $title, 'body' => $message, 'channel' => 'push', 'age_category' => 'all',
                'action_url' => route('youth.dashboard'), 'created_by' => $sentBy?->id, 'is_active' => true,
                'topic' => 'birthday', 'audience' => 'direct', 'sent_at' => now(),
            ]);
            $receipt = PlatformNotificationReceipt::query()->firstOrCreate(['platform_notification_id' => $notification->id, 'user_id' => $user->id]);
            $delivered = $this->delivery->deliver($notification, $receipt);
            $record['in_app'] = true;
            $record['push_devices'] = min(255, $delivered['push']);

            // SMS first; email when SMS is off, not set up, the member has no phone, or it fails.
            $phone = $user->phone_verified_at ? $user->phone : null;
            if ($this->smsEnabled() && $this->sms->isConfigured() && filled($phone)) {
                $record['sms_status'] = $this->sms->send((string) $phone, $message) ? 'sent' : 'failed';
            } else {
                $record['sms_status'] = 'skipped';
            }

            if ($record['sms_status'] !== 'sent') {
                $record['email_status'] = filled($user->email) ? $this->email($user, $title, $message) : 'skipped';
            }
        } catch (Throwable $e) {
            report($e);
            $record['error'] = mb_substr($e->getMessage(), 0, 500);
        }

        $reached = $record['sms_status'] === 'sent' || $record['email_status'] === 'sent' || $record['push_devices'] > 0;

        return BirthdayGreeting::query()->updateOrCreate(
            ['user_id' => $user->id, 'year' => $day->year],
            $record + [
                'organisation_unit_id' => $profile->organisation_unit_id,
                'birthday_on' => $day->toDateString(),
                'status' => $record['error'] ? 'failed' : ($reached ? 'sent' : 'app_only'),
                'sent_by' => $sentBy?->id,
                'sent_at' => now(),
            ],
        );
    }

    private function email(User $user, string $title, string $message): string
    {
        try {
            Mail::to($user->email, $user->name)->send(new BrandedMessage(
                subjectLine: $title,
                heading: $title,
                messageBody: $message,
                recipientName: null,
                actionUrl: route('youth.dashboard'),
                actionLabel: 'Open the youth platform',
            ));

            return 'sent';
        } catch (Throwable $e) {
            report($e);

            return 'failed';
        }
    }
}
