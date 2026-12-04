<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\{NotificationPreference, PlatformNotification, PlatformNotificationReceipt, User};
use App\Services\Branding\BrandingService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class NotificationDeliveryService
{
    public function __construct(private BrandingService $branding) {}

    public function deliver(PlatformNotification $notification, PlatformNotificationReceipt $receipt): void
    {
        $user = User::find($receipt->user_id);
        if (! $user) {
            return;
        }

        $preferences = NotificationPreference::forUser($user->id);
        $channel = $notification->channel ?: 'in_app';

        // With "In the app" off the update is still kept in their list, but it never adds to the unread count.
        if (! $preferences->in_app && $receipt->read_at === null) {
            $receipt->update(['read_at' => now()]);
        }

        // Members on a daily or weekly summary get this update in that email instead (notifications:send-digests).
        if (in_array($channel, ['email', 'all'], true) && $preferences->email && $preferences->sendsInstantEmail() && $user->email) {
            $brand = $this->branding->data();

            Mail::send('emails.branded-message', [
                'brand' => $brand,
                'subjectLine' => $notification->title,
                'heading' => $notification->title,
                'recipientName' => $user->name,
                'messageBody' => $notification->body,
                'actionUrl' => $notification->action_url,
                'actionLabel' => $notification->action_url ? 'View on COU Youth Platform' : null,
            ], function ($message) use ($user, $notification, $brand): void {
                $message->to($user->email, $user->name)
                    ->subject($notification->title.' | '.($brand['short_name'] ?? 'COU Youth Platform'));
            });
        }

        if (in_array($channel, ['push', 'all'], true) && $preferences->push && ! $preferences->inQuietHours()) {
            $tokens = DB::table('user_devices')
                ->where('user_id', $user->id)
                ->whereNotNull('push_token')
                ->pluck('push_token');

            foreach ($tokens as $token) {
                try {
                    $plaintextToken = Crypt::decryptString((string) $token);
                } catch (\Throwable) {
                    // A corrupt device record must not prevent delivery to other devices.
                    continue;
                }

                $this->sendPush($plaintextToken, $notification);
            }
        }

        $receipt->update(['delivered_at' => now()]);
    }

    private function sendPush(string $token, PlatformNotification $notification): void
    {
        $bridge = config('services.cou_push.bridge_url');
        $secret = config('services.cou_push.secret');
        if (! $bridge) {
            return;
        }

        $brand = $this->branding->data();

        Http::timeout(15)
            ->withToken((string) $secret)
            ->post($bridge, [
                'token' => $token,
                'title' => $notification->title,
                'body' => $notification->body,
                'action_url' => $notification->action_url,
                'brand_name' => $brand['short_name'] ?? 'COU Youth Platform',
                'image_url' => $brand['logo_url'] ?? null,
                'primary_color' => $brand['primary_color'] ?? '#4B2E83',
            ])
            ->throw();
    }
}
