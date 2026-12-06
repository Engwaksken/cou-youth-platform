<?php

declare(strict_types=1);

use App\Http\Controllers\YouthDonationController;
use App\Http\Controllers\YouthPaymentStatusController;
use App\Http\Controllers\YouthEngagementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'phone.verified'])->group(function (): void {
    Route::post('/courses/{course}/enrol', [YouthEngagementController::class, 'enrolCourse'])->name('youth.courses.enrol');
    Route::post('/lessons/{lesson}/complete', [YouthEngagementController::class, 'completeLesson'])->name('youth.lessons.complete');

    Route::get('/my-events', [YouthEngagementController::class, 'events'])->name('youth.events');
    Route::post('/my-events/{event}/register', [YouthEngagementController::class, 'registerEvent'])->middleware(['guardian.consent', 'throttle:event-registration'])->name('youth.events.register');

    Route::get('/surveys', [\App\Http\Controllers\SurveyPortalController::class, 'index'])->name('youth.surveys');
    Route::get('/surveys/{survey}', [\App\Http\Controllers\SurveyPortalController::class, 'show'])->name('youth.surveys.show');
    Route::post('/surveys/{survey}', [\App\Http\Controllers\SurveyPortalController::class, 'submit'])->middleware(['guardian.consent', 'throttle:10,1'])->name('youth.surveys.submit');
    // Feedback stays open to everyone signed in, including teens awaiting consent: it may carry a concern.
    Route::get('/feedback', [\App\Http\Controllers\SurveyPortalController::class, 'feedback'])->name('youth.feedback');
    Route::post('/feedback', [\App\Http\Controllers\SurveyPortalController::class, 'storeFeedback'])->middleware('throttle:5,1')->name('youth.feedback.store');

    Route::get('/academy', [\App\Http\Controllers\AcademyPortalController::class, 'index'])->name('youth.academy');
    Route::post('/academy/{track}/certificate', [\App\Http\Controllers\AcademyPortalController::class, 'requestCertification'])->middleware('throttle:10,1')->name('youth.academy.certify');
    Route::get('/academy/certificates/{certification}', [\App\Http\Controllers\AcademyPortalController::class, 'certificate'])->name('youth.academy.certificate');
    Route::get('/my-mentoring', [\App\Http\Controllers\AcademyPortalController::class, 'mentoring'])->name('youth.mentoring');
    Route::post('/my-mentoring/{mentorship}/checkins', [\App\Http\Controllers\AcademyPortalController::class, 'logCheckin'])->middleware('throttle:20,1')->name('youth.mentoring.checkins.store');

    Route::get('/my-missions', [\App\Http\Controllers\MissionPortalController::class, 'mine'])->name('youth.missions');
    Route::post('/my-missions/{team}/updates', [\App\Http\Controllers\MissionPortalController::class, 'submit'])->middleware(['guardian.consent', 'throttle:10,1'])->name('youth.missions.updates.store');

    Route::get('/my-certificates', [YouthEngagementController::class, 'certificates'])->name('youth.certificates');
    Route::get('/my-certificates/course/{certificate}', [\App\Http\Controllers\YouthCertificateController::class, 'course'])->name('youth.certificates.course');
    Route::get('/my-certificates/event/{certificate}', [\App\Http\Controllers\YouthCertificateController::class, 'event'])->name('youth.certificates.event');

    Route::get('/notification-preferences', [YouthEngagementController::class, 'preferences'])->name('youth.notification-preferences');
    Route::put('/notification-preferences', [YouthEngagementController::class, 'updatePreferences'])->name('youth.notification-preferences.update');

    Route::get('/my-contributions', [YouthDonationController::class, 'index'])->name('youth.donations');
    Route::post('/my-contributions/donate', [YouthDonationController::class, 'store'])
        ->middleware(['throttle:10,1', 'guardian.consent'])
        ->name('youth.donations.store');
    Route::get('/my-contributions/payments/{donation}/status', [YouthPaymentStatusController::class, 'status'])
        ->middleware('throttle:60,1')->name('youth.donations.status');
    Route::get('/my-contributions/payments/{donation}/receipt', [YouthPaymentStatusController::class, 'receipt'])->name('youth.donations.receipt');
    Route::get('/my-contributions/payments/return/{reference}', [YouthPaymentStatusController::class, 'returned'])->name('youth.donations.return');
});
