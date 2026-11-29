<?php

/*
|--------------------------------------------------------------------------
| Identity, verification and sign-in
|--------------------------------------------------------------------------
|
| Implements section 8 of the platform concept note: phone OTP verification,
| two-step sign-in for leaders and administrators, step-up checks before
| sensitive actions, guardian OTP consent for 12-17s, and biometric sign-in
| (WebAuthn passkeys on the web, device-bound keys in the mobile app).
|
| Each control can be switched off by environment variable so a mobile app
| release that does not yet support it can be rolled out first.
|
*/

return [

    // Youth accounts must verify their email address or mobile number with a one-time code
    // before using the portal. (The key keeps its old name so existing .env files still work.)
    'require_phone_verification' => (bool) env('COU_REQUIRE_PHONE_VERIFICATION', true),

    'verification' => [
        // Method offered first on the verify screen: "email" or "phone".
        'default_channel' => env('COU_VERIFY_DEFAULT_CHANNEL', 'email') === 'phone' ? 'phone' : 'email',
        // Methods members may choose from.
        'channels' => array_values(array_intersect(
            ['email', 'phone'],
            array_map('trim', explode(',', (string) env('COU_VERIFY_CHANNELS', 'email,phone'))),
        )) ?: ['email', 'phone'],
    ],

    // Accounts with an active CMS role must pass a second factor after their password.
    'admin_two_factor' => (bool) env('COU_ADMIN_TWO_FACTOR', true),

    // Sensitive actions need a fresh OTP or passkey check within this window.
    'step_up' => [
        'enabled' => (bool) env('COU_STEP_UP_ENABLED', true),
        'minutes' => (int) env('COU_STEP_UP_MINUTES', 15),
    ],

    // Teens (12-17) stay in limited mode until a guardian confirms consent.
    'require_guardian_consent' => (bool) env('COU_REQUIRE_GUARDIAN_CONSENT', true),

    'otp' => [
        'length' => 6,
        'sms_minutes' => 5,            // validity of an SMS code
        'guardian_hours' => 48,        // guardians often see the SMS later
        'max_attempts' => 5,           // wrong tries before a code is void
        'resend_seconds' => 60,        // wait before another code is sent
        'max_per_hour' => 5,           // codes per account and purpose per hour
    ],

    'sms' => [
        // "africastalking" sends through the credentials saved in Admin > Settings;
        // "log" writes messages to the application log (local development, tests).
        'driver' => env('COU_SMS_DRIVER', 'africastalking'),
        'endpoint' => env('COU_SMS_ENDPOINT', 'https://api.africastalking.com/version1/messaging'),
    ],

    // Mobile biometric sign-in with a device-bound key (Android Keystore / iOS Secure Enclave).
    'device_keys' => [
        'challenge_seconds' => 120,
        'max_per_user' => 5,
    ],

];
