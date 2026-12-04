<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\NotificationPreference;
use App\Models\PlatformNotificationReceipt;
use App\Models\User;
use App\Services\Branding\BrandingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * One summary email of a member's updates, for members who chose a daily or weekly summary
 * instead of an email per update. Runs each morning; weekly summaries go out on Mondays.
 */
final class SendNotificationDigests extends Command
{
    protected $signature = 'notifications:send-digests {--weekly : Send weekly summaries too, whatever the day}';

    protected $description = 'Email daily and weekly notification summaries to members who chose them';

    private const MAX_ITEMS = 20;

    public function handle(BrandingService $branding): int
    {
        if (! NotificationPreference::hasPersonalSettings()) {
            $this->warn('Summary emails are not set up yet: run php artisan migrate.');

            return self::SUCCESS;
        }

        $today = now()->setTimezone(NotificationPreference::timezone());
        $frequencies = ['daily'];
        if ($this->option('weekly') || $today->isMonday()) {
            $frequencies[] = 'weekly';
        }

        $brand = $branding->data();
        $sent = 0;

        NotificationPreference::query()
            ->where('email', true)
            ->whereIn('email_frequency', $frequencies)
            ->chunkById(200, function ($preferences) use (&$sent, $brand): void {
                foreach ($preferences as $preference) {
                    try {
                        $sent += $this->sendTo($preference, $brand) ? 1 : 0;
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });

        $this->info("Summary emails sent: {$sent}");

        return self::SUCCESS;
    }

    private function sendTo(NotificationPreference $preference, array $brand): bool
    {
        $user = User::find($preference->user_id);
        if (! $user || ! $user->email) {
            return false;
        }

        // Never reach back further than one period, so switching to a summary does not resend old news.
        $period = $preference->email_frequency === 'weekly' ? now()->subWeek() : now()->subDay();
        $since = $preference->email_digest_sent_at && $preference->email_digest_sent_at->gt($period)
            ? $preference->email_digest_sent_at
            : $period;

        $receipts = PlatformNotificationReceipt::query()
            ->with('notification')
            ->where('user_id', $user->id)
            ->where('created_at', '>', $since)
            ->latest()
            ->get()
            ->filter(fn ($receipt) => $receipt->notification !== null);

        $preference->update(['email_digest_sent_at' => now()]);

        if ($receipts->isEmpty()) {
            return false;
        }

        $lines = $receipts->take(self::MAX_ITEMS)->map(function ($receipt): string {
            $note = $receipt->notification;

            return '• '.$note->title."\n  ".Str::limit(trim((string) $note->body), 160);
        });
        if ($receipts->count() > self::MAX_ITEMS) {
            $lines->push('…and '.($receipts->count() - self::MAX_ITEMS).' more on the platform.');
        }

        $span = $preference->email_frequency === 'weekly' ? 'this week' : 'today';
        $count = $receipts->count();
        $intro = 'Here '.($count === 1 ? 'is the 1 update' : "are the {$count} updates")." you had {$span}:";
        $siteName = $brand['short_name'] ?? 'COU Youth Platform';

        Mail::send('emails.branded-message', [
            'brand' => $brand,
            'subjectLine' => 'Your updates '.$span,
            'heading' => 'Your updates '.$span,
            'recipientName' => $user->name,
            'messageBody' => $intro."\n\n".$lines->implode("\n\n")."\n\nYou get this summary because of your notification settings. You can change them under Settings.",
            'actionUrl' => route('youth.notifications'),
            'actionLabel' => 'See all updates',
        ], function ($message) use ($user, $span, $siteName): void {
            $message->to($user->email, $user->name)->subject('Your updates '.$span.' | '.$siteName);
        });

        return true;
    }
}
