<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends single transactional SMS messages (OTP codes, security alerts).
 *
 * Uses the Africa's Talking credentials saved in Admin > Settings. With the
 * "log" driver, or when no credentials are saved outside production, the
 * message is written to the log instead so local sign-up still works.
 */
class SmsSender
{
    /** Whether SMS can really be delivered: the log driver (development) or saved Africa's Talking credentials. */
    public function isConfigured(): bool
    {
        if (config('cou_auth.sms.driver') === 'log') {
            return true;
        }

        return (string) SiteSetting::get('sms_username', '') !== '' && (string) SiteSetting::get('sms_api_key', '') !== '';
    }

    public function send(string $phone, string $message): bool
    {
        $to = '+'.ltrim($phone, '+');

        if (config('cou_auth.sms.driver') === 'log') {
            Log::info('SMS (log driver)', ['to' => $this->mask($to), 'message' => $message]);

            return true;
        }

        $username = (string) SiteSetting::get('sms_username', '');
        $apiKey = (string) SiteSetting::get('sms_api_key', '');

        if ($username === '' || $apiKey === '') {
            if (app()->environment('production')) {
                Log::error('SMS not sent: Africa\'s Talking is not configured.', ['to' => $this->mask($to)]);

                return false;
            }

            Log::info('SMS (not configured, logged instead)', ['to' => $this->mask($to), 'message' => $message]);

            return true;
        }

        $payload = ['username' => $username, 'to' => $to, 'message' => $message];
        $sender = trim((string) SiteSetting::get('sms_sender', ''));
        if ($sender !== '') {
            $payload['from'] = $sender;
        }

        try {
            Http::timeout(15)
                ->withHeaders(['apiKey' => $apiKey, 'Accept' => 'application/json'])
                ->asForm()
                ->post((string) config('cou_auth.sms.endpoint'), $payload)
                ->throw();

            return true;
        } catch (\Throwable $exception) {
            Log::warning('SMS send failed: '.$exception->getMessage(), ['to' => $this->mask($to)]);

            return false;
        }
    }

    public function mask(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return strlen($digits) <= 5 ? '***' : substr($digits, 0, 3).str_repeat('*', strlen($digits) - 5).substr($digits, -2);
    }
}
