<?php

use App\Http\Controllers\Api\V1\{
    AnnualThemeController,
    AuthController,
    AuthRecoveryController,
    BiometricAuthController,
    BrandingController,
    CertificateController,
    CertificatePdfController,
    ChatbotController,
    ChurchLocatorController,
    ContentController,
    CourseController,
    DeviceController,
    DonationController,
    EventController,
    GuardianConsentController,
    HealthController,
    LifeGroupController,
    MediaController,
    ModerationController,
    NotificationController,
    NotificationPreferenceController,
    OrganisationController,
    PhoneVerificationController,
    PaymentWebhookController,
    PrayerController,
    QuizController,
    ReceiptController,
    RegistrationController,
    ReleaseController,
};
use App\Http\Controllers\Admin\OrganisationRoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserOrganisationRoleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->middleware('throttle:60,1');
    Route::get('/release', [ReleaseController::class, 'show'])->middleware('throttle:60,1');
    Route::get('/branding', BrandingController::class)->middleware('throttle:120,1');
    Route::get('/annual-theme', AnnualThemeController::class)->middleware('throttle:120,1');
    Route::get('/daily-verse', \App\Http\Controllers\Api\V1\DailyVerseController::class)->middleware('throttle:120,1');

    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:registration');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:youth-login');
    Route::post('/auth/password/request', [AuthRecoveryController::class, 'requestPasswordReset'])->middleware('throttle:password-recovery');
    Route::post('/auth/password/reset', [AuthRecoveryController::class, 'resetPassword'])->middleware('throttle:password-recovery');
    Route::post('/auth/otp/request', [AuthRecoveryController::class, 'requestLoginOtp'])->middleware('throttle:otp-request');
    Route::post('/auth/otp/verify', [AuthRecoveryController::class, 'verifyLoginOtp'])->middleware('throttle:otp-verify');

    // Two-step sign-in for leaders and admins: login returns 202 + challenge, then exchange it with the SMS code.
    Route::post('/auth/two-factor/verify', [AuthController::class, 'verifyTwoFactor'])->middleware('throttle:otp-verify');
    Route::post('/auth/two-factor/resend', [AuthController::class, 'resendTwoFactor'])->middleware('throttle:otp-request');

    // Biometric sign-in with a device-bound key (fingerprint / face unlocks the key on the phone).
    Route::post('/auth/biometric/challenge', [BiometricAuthController::class, 'challenge'])->middleware('throttle:20,1');
    Route::post('/auth/biometric/login', [BiometricAuthController::class, 'login'])->middleware('throttle:otp-verify');

    Route::post('/payments/webhooks/{gatewaySlug}', [PaymentWebhookController::class, 'handle'])
        ->middleware('throttle:120,1');
    // A provider's "test callback" (or a browser) checking the address.
    Route::match(['get', 'head'], '/payments/webhooks/{gatewaySlug}', [PaymentWebhookController::class, 'ping'])
        ->middleware('throttle:60,1');

    Route::get('/organisation-units', [OrganisationController::class, 'index']);
    // Dioceses and local churches for the profile and sign-up forms.
    Route::get('/profile-options', [AuthController::class, 'profileOptions'])->name('api.v1.profile-options');
    Route::get('/profile-options/churches', [AuthController::class, 'profileChurches'])->name('api.v1.profile-options.churches');
    Route::get('/content', [ContentController::class, 'index'])->name('api.v1.content.index');
    Route::get('/content/{content}', [ContentController::class, 'show'])->name('api.v1.content.show');
    Route::get('/events', [EventController::class, 'index'])->name('api.v1.events.index');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('api.v1.events.show');
    Route::get('/life-groups', [LifeGroupController::class, 'index']);
    Route::get('/donation-campaigns', [DonationController::class, 'campaigns']);
    Route::get('/payment-gateways', [DonationController::class, 'gateways']);
    Route::get('/courses', [CourseController::class, 'index']);
    Route::get('/courses/{course}', [CourseController::class, 'show']);
    Route::get('/courses/{course}/lessons/{lesson}/media', [CourseController::class, 'media'])->middleware('throttle:120,1')->name('api.v1.lessons.media');
    Route::get('/media', [MediaController::class, 'index']);
    Route::get('/church-locator', [ChurchLocatorController::class, 'index']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::middleware('cms.access')->prefix('admin')->name('api.v1.admin.')->group(function (): void {
            Route::get('youth-progress', [\App\Http\Controllers\Api\V1\ProgressController::class, 'index'])->name('youth-progress.index');
            Route::get('youth-progress/{user}', [\App\Http\Controllers\Api\V1\ProgressController::class, 'show'])->whereNumber('user')->name('youth-progress.show');
            Route::middleware('can:viewAny,'.App\Models\OrganisationRole::class)->group(function (): void {
                Route::apiResource('roles', OrganisationRoleController::class)->except(['show'])->parameters(['roles' => 'organisationRole']);
            });
            Route::middleware('can:viewAny,'.App\Models\User::class)->group(function (): void {
                Route::get('users', [UserController::class, 'index'])->name('users.index');
                Route::post('users', [UserController::class, 'store'])->name('users.store');
            });
            Route::middleware('can:update,user')->group(function (): void {
                Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
                Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update.patch');
            });
            Route::middleware('can:delete,user')->group(function (): void {
                Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
            });
            Route::middleware('can:viewAny,'.App\Models\UserOrganisationRole::class)->group(function (): void {
                Route::apiResource('user-organisation-roles', UserOrganisationRoleController::class)
                    ->except(['show'])
                    ->parameters(['user-organisation-roles' => 'userOrganisationRole']);
            });
        });

        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/me/progress', [\App\Http\Controllers\Api\V1\ProgressController::class, 'mine'])->name('api.v1.me.progress');
        Route::patch('/me', [AuthController::class, 'updateProfile']);
        Route::delete('/me', [\App\Http\Controllers\Api\V1\AccountDeletionController::class, 'destroy'])->middleware('throttle:5,1');
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/email/request', [AuthRecoveryController::class, 'requestEmailVerification'])->middleware('throttle:otp-request');
        Route::post('/auth/email/verify', [AuthRecoveryController::class, 'verifyEmail'])->middleware('throttle:otp-verify');
        Route::post('/auth/phone/request', [PhoneVerificationController::class, 'request'])->middleware('throttle:otp-request');
        Route::post('/auth/phone/verify', [PhoneVerificationController::class, 'verify'])->middleware('throttle:otp-verify');

        Route::get('/auth/biometric/devices', [BiometricAuthController::class, 'index']);
        Route::post('/auth/biometric/devices', [BiometricAuthController::class, 'store'])->middleware('phone.verified');
        Route::delete('/auth/biometric/devices/{credentialId}', [BiometricAuthController::class, 'destroy']);

        Route::post('/devices', [DeviceController::class, 'store']);
        Route::delete('/devices', [DeviceController::class, 'destroy']);

        Route::get('/guardian-consent', [GuardianConsentController::class, 'show']);
        Route::post('/guardian-consent', [GuardianConsentController::class, 'store'])->middleware('throttle:otp-request');
        Route::post('/guardian-consent/resend', [GuardianConsentController::class, 'resend'])->middleware('throttle:otp-request');

        Route::post('/events/{event}/register', [EventController::class, 'register'])->middleware(['phone.verified', 'guardian.consent'])->name('api.v1.events.register');
        Route::post('/life-groups/{lifeGroup}/join', [LifeGroupController::class, 'join'])->middleware(['phone.verified', 'guardian.consent']);

        Route::get('/membership-contributions', [DonationController::class, 'contributions']);
        Route::post('/donations', [DonationController::class, 'store'])->middleware(['phone.verified', 'guardian.consent']);
        Route::get('/donations/{donation}', [DonationController::class, 'show']);
        Route::post('/donations/{donation}/verify', [DonationController::class, 'verify'])
            ->middleware('throttle:20,1');
        Route::get('/donations/{donation}/receipt', [ReceiptController::class, 'show']);

        Route::post('/chatbot', [ChatbotController::class, 'reply'])->middleware('phone.verified');
        Route::post('/chatbot/reports', [\App\Http\Controllers\Api\V1\ChatbotReportController::class, 'store'])->middleware('throttle:10,1');

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{receipt}/read', [NotificationController::class, 'read']);
        Route::get('/notification-preferences', [NotificationPreferenceController::class, 'show']);
        Route::put('/notification-preferences', [NotificationPreferenceController::class, 'update']);

        Route::post('/courses/{course}/enrol', [CourseController::class, 'enrol']);
        Route::post('/lessons/{lesson}/complete', [CourseController::class, 'completeLesson']);
        Route::post('/lessons/{lesson}/assignment', [CourseController::class, 'submitAssignment'])->middleware('throttle:20,1');
        Route::get('/quizzes/{quiz}', [QuizController::class, 'show']);
        Route::post('/quizzes/{quiz}/submit', [QuizController::class, 'submit']);
        Route::get('/certificates', [CertificateController::class, 'index']);
        Route::get('/certificates/events/{certificate}', [CertificateController::class, 'showEvent'])->whereNumber('certificate');
        Route::post('/certificates/{kind}/{id}/links', [CertificateController::class, 'links'])->whereIn('kind', ['course', 'event'])->whereNumber('id')->middleware('throttle:30,1');
        Route::get('/certificates/{certificate}', [CertificateController::class, 'show'])->whereNumber('certificate');
        Route::get('/certificates/{certificate}/pdf', [CertificatePdfController::class, 'show'])->whereNumber('certificate');

        Route::get('/prayer-requests', [PrayerController::class, 'index']);
        Route::post('/prayer-requests', [PrayerController::class, 'store'])->middleware(['phone.verified', 'guardian.consent']);

        Route::post('/moderation/reports', [ModerationController::class, 'report']);
        Route::get('/moderation/blocked', [ModerationController::class, 'blocked']);
        Route::post('/moderation/users/{user}/block', [ModerationController::class, 'block']);
        Route::delete('/moderation/users/{user}/block', [ModerationController::class, 'unblock']);
    });
});
