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
    public function __construct(private BrandingService $branding, private FcmSender $fcm) {}

    /**
     * @return array{email: bool, push: int} what went out besides the in-app copy: whether an email
     *                                       was sent, and to how many devices a push was sent
     */
    public function deliver(PlatformNotification $notification, PlatformNotificationReceipt $receipt): array
    {
        $result = ['email' => false, 'push' => 0];
        $user = User::find($receipt->user_id);
        if (! $user) {
            return $result;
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
            $result['email'] = true;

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
            $devices = DB::table('user_devices')
                ->where('user_id', $user->id)
                ->whereNotNull('push_token')
                ->get(['id', 'push_token']);

            foreach ($devices as $device) {
                try {
                    $plaintextToken = Crypt::decryptString((string) $device->push_token);
                } catch (\Throwable) {
                    // A corrupt device record must not prevent delivery to other devices.
                    continue;
                }

                try {
                    $outcome = $this->sendPush($plaintextToken, $notification);
                } catch (\Throwable $e) {
                    report($e);
                    continue;
                }

                if ($outcome === FcmSender::SENT) {
                    $result['push']++;
                } elseif ($outcome === FcmSender::INVALID_TOKEN) {
                    // The app was uninstalled or signed out on that phone.
                    DB::table('user_devices')->where('id', $device->id)->update(['push_token' => null, 'push_token_hash' => null]);
                }
            }
        }

        $receipt->update(['delivered_at' => now()]);

        return $result;
    }

    /** Through Firebase when it is set up, else the optional push relay. */
    private function sendPush(string $token, PlatformNotification $notification): string
    {
        $data = [
            'type' => $notification->topic ?: 'general',
            'notification_id' => $notification->id,
            'action_url' => $notification->action_url,
        ];

        if ($this->fcm->isConfigured()) {
            return $this->fcm->send($token, (string) $notification->title, (string) $notification->body, $data);
        }

        $bridge = config('services.cou_push.bridge_url');
        $secret = config('services.cou_push.secret');
        if (! $bridge) {
            return FcmSender::FAILED;
        }

        $brand = $this->branding->data();

        Http::timeout(15)
            ->withToken((string) $secret)
            ->post($bridge, [
                'token' => $token,
                'title' => $notification->title,
                'body' => $notification->body,
                'action_url' => $notification->action_url,
                'data' => $data,
                'brand_name' => $brand['short_name'] ?? 'COU Youth Platform',
                'image_url' => $brand['logo_url'] ?? null,
                'primary_color' => $brand['primary_color'] ?? '#4B2E83',
            ])
            ->throw();

        return FcmSender::SENT;
    }
}
