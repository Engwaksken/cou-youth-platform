<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AiSettingController;
use App\Http\Controllers\Admin\BulkMessageController;
use App\Http\Controllers\Admin\ChurchLocationController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DonationController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\GuardianConsentController;
use App\Http\Controllers\Admin\LifeGroupController;
use App\Http\Controllers\Admin\MediaAssetController;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrganisationRoleController;
use App\Http\Controllers\Admin\OrganisationUnitController;
use App\Http\Controllers\Admin\PageContentController;
use App\Http\Controllers\Admin\PaymentGatewayController;
use App\Http\Controllers\Admin\PlanningFinanceController;
use App\Http\Controllers\Admin\PrayerRequestController;
use App\Http\Controllers\Admin\QuizController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SiteSettingController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserOrganisationRoleController;
use App\Http\Controllers\Api\V1\ChatbotController as YouthAssistantController;
use App\Http\Controllers\Auth\AdminAuthController;
use App\Http\Controllers\Auth\AccountVerificationController;
use App\Http\Controllers\Auth\SecuritySettingsController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\GuardianConsentConfirmationController;
use App\Http\Controllers\Auth\YouthAuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\YouthPortalController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/news', [PublicSiteController::class, 'news'])->name('public.news');
Route::get('/news/{content:slug}', [PublicSiteController::class, 'newsShow'])->name('public.news.show');
Route::get('/events', [PublicSiteController::class, 'events'])->name('public.events');
Route::get('/events/{event}', [PublicSiteController::class, 'eventShow'])->name('public.events.show');
// Tickets and event galleries: signed links from emails/SMS work without an account (checked in the controller).
Route::get('/tickets/{registration}', [\App\Http\Controllers\EventParticipantController::class, 'ticket'])->middleware('throttle:60,1')->name('events.ticket');
Route::get('/events/{event}/photos', [\App\Http\Controllers\EventParticipantController::class, 'gallery'])->middleware('throttle:60,1')->name('events.gallery');
Route::get('/events/{event}/photos/download-all', [\App\Http\Controllers\EventParticipantController::class, 'downloadAll'])->middleware('throttle:10,1')->name('events.gallery.zip');
Route::get('/events/{event}/photos/{media}', [\App\Http\Controllers\EventParticipantController::class, 'media'])->middleware('throttle:300,1')->name('events.gallery.media');
Route::get('/missions', [\App\Http\Controllers\MissionPortalController::class, 'index'])->name('public.missions');
Route::get('/missions/{team}', [\App\Http\Controllers\MissionPortalController::class, 'show'])->whereNumber('team')->name('public.missions.show');
Route::get('/courses', [PublicSiteController::class, 'courses'])->name('public.courses');
Route::get('/courses/{course}', [PublicSiteController::class, 'courseShow'])->name('public.courses.show');
Route::get('/life-groups', [PublicSiteController::class, 'lifeGroups'])->name('public.life-groups');
Route::get('/churches', [PublicSiteController::class, 'churches'])->name('public.churches');
Route::get('/donate', [PublicSiteController::class, 'donate'])->name('public.donate');
Route::get('/about', [PublicSiteController::class, 'about'])->name('public.about');
Route::get('/privacy', \App\Http\Controllers\PrivacyPolicyController::class)->name('public.privacy');
// A member's certificate opened from the app: a short-lived signed link, no website sign-in.
Route::get('/certificates/shared/{kind}/{id}', [\App\Http\Controllers\YouthCertificateController::class, 'shared'])
    ->whereIn('kind', ['course', 'event'])->whereNumber('id')
    ->middleware(['signed', 'throttle:30,1'])->name('certificates.shared');
Route::get('/account/delete', [\App\Http\Controllers\AccountDeletionController::class, 'show'])->name('account.delete');
Route::delete('/account/delete', [\App\Http\Controllers\AccountDeletionController::class, 'destroy'])
    ->middleware(['auth', 'two-factor', 'throttle:5,1'])->name('account.delete.destroy');
Route::get('/search', \App\Http\Controllers\SearchController::class)->middleware('throttle:60,1')->name('public.search');
Route::get('/e/{token}', [PublicSiteController::class, 'registerByToken'])->name('public.event.register');
Route::post('/e/{token}', [PublicSiteController::class, 'storeRegistrationByToken'])->middleware(['throttle:event-registration', 'guardian.consent'])->name('public.event.register.store');

// Parent/guardian consent page opened from the consent SMS (signed, expiring link + SMS code).
Route::middleware(['signed', 'throttle:10,1'])->group(function (): void {
    Route::get('/guardian/consent/{consent}', [GuardianConsentConfirmationController::class, 'show'])->name('guardian.consent.show');
    Route::post('/guardian/consent/{consent}', [GuardianConsentConfirmationController::class, 'store'])->name('guardian.consent.store');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [YouthAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [YouthAuthController::class, 'login'])->middleware('throttle:youth-login')->name('login.attempt');
    Route::get('/signup', [YouthAuthController::class, 'showRegister'])->name('register');
    Route::post('/signup', [YouthAuthController::class, 'register'])->middleware('throttle:registration')->name('register.store');
    Route::get('/forgot-password', [YouthAuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [YouthAuthController::class, 'requestReset'])->middleware('throttle:password-recovery')->name('password.email');
    Route::get('/reset-password', [YouthAuthController::class, 'showReset'])->name('password.reset.form');
    Route::post('/reset-password', [YouthAuthController::class, 'resetPassword'])->middleware('throttle:password-recovery')->name('password.update');
    Route::get('/admin/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
    Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:admin-login')->name('admin.login.attempt');
});

// Identity steps that must work before the phone is verified or two-step sign-in is done.
// Logging out works even when already signed out (e.g. the session ran out): it always ends on the website.
Route::post('/logout', [YouthAuthController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function (): void {

    // Verify the account by email (default) or mobile number.
    Route::get('/verify', [AccountVerificationController::class, 'show'])->name('verify.show');
    Route::post('/verify/email/send', [AccountVerificationController::class, 'sendEmail'])->middleware('throttle:otp-request')->name('verify.email.send');
    Route::post('/verify/email', [AccountVerificationController::class, 'verifyEmail'])->middleware('throttle:otp-verify')->name('verify.email.check');
    Route::post('/verify/phone/send', [AccountVerificationController::class, 'sendPhone'])->middleware('throttle:otp-request')->name('verify.phone.send');
    Route::post('/verify/phone', [AccountVerificationController::class, 'verifyPhone'])->middleware('throttle:otp-verify')->name('verify.phone.check');
    Route::post('/verify/restart', [AccountVerificationController::class, 'restart'])->name('verify.restart');
    // Old address, kept for links already sent or bookmarked.
    Route::get('/verify-phone', fn (\Illuminate\Http\Request $request) => redirect()->route('verify.show', array_filter(['method' => 'phone', 'change' => $request->boolean('change') ? 1 : null])))->name('phone.verify');

    // A child in danger must never be blocked by phone verification, so this sits outside phone.verified.
    Route::get('/report-a-concern', [\App\Http\Controllers\SafeguardingConcernController::class, 'create'])->name('safeguarding.concerns.create');
    Route::post('/report-a-concern', [\App\Http\Controllers\SafeguardingConcernController::class, 'store'])->middleware('throttle:5,1')->name('safeguarding.concerns.store');

    Route::get('/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.challenge');
    Route::post('/two-factor/send', [TwoFactorController::class, 'send'])->middleware('throttle:otp-request')->name('two-factor.send');
    Route::post('/two-factor', [TwoFactorController::class, 'verify'])->middleware('throttle:otp-verify')->name('two-factor.verify');
});

Route::middleware(['auth', 'phone.verified', 'two-factor'])->group(function (): void {
    Route::get('/account/security', [SecuritySettingsController::class, 'show'])->name('account.security');
    Route::put('/account/security/password', [SecuritySettingsController::class, 'updatePassword'])->middleware('throttle:5,1')->name('account.security.password');
    Route::delete('/account/security/devices/{deviceCredential}', [SecuritySettingsController::class, 'destroyDevice'])->middleware('step.up')->name('account.security.devices.destroy');
    Route::post('/account/security/guardian-sms', [SecuritySettingsController::class, 'resendGuardianSms'])->middleware('throttle:otp-request')->name('account.security.guardian-sms');
});

Route::middleware(['auth', 'phone.verified'])->group(function (): void {
    Route::post('/youth-assistant', [YouthAssistantController::class, 'reply'])->middleware('throttle:30,1')->name('youth-assistant.reply');

    Route::get('/dashboard', [YouthPortalController::class, 'dashboard'])->name('youth.dashboard');
    Route::post('/check-in', [YouthPortalController::class, 'checkIn'])->middleware('throttle:20,1')->name('youth.check-in');
    Route::post('/news/{content:slug}/comments', [\App\Http\Controllers\ContentCommentController::class, 'store'])->middleware('throttle:10,1')->name('content.comments.store');
    Route::delete('/comments/{comment}', [\App\Http\Controllers\ContentCommentController::class, 'destroy'])->name('content.comments.destroy');
    Route::get('/profile', [YouthPortalController::class, 'profile'])->name('youth.profile');
    Route::put('/profile', [YouthPortalController::class, 'updateProfile'])->name('youth.profile.update');
    Route::get('/my-life-groups', [YouthPortalController::class, 'lifeGroups'])->name('youth.life-groups');
    Route::post('/my-life-groups/{lifeGroup}/join', [YouthPortalController::class, 'joinLifeGroup'])->middleware('guardian.consent')->name('youth.life-groups.join');
    Route::get('/my-life-groups/{lifeGroup}/meetings', [\App\Http\Controllers\LifeGroupMeetingController::class, 'index'])->name('life-groups.meetings.index');
    Route::post('/my-life-groups/{lifeGroup}/meetings', [\App\Http\Controllers\LifeGroupMeetingController::class, 'store'])->name('life-groups.meetings.store');
    Route::delete('/my-life-groups/{lifeGroup}/leave', [YouthPortalController::class, 'leaveLifeGroup'])->name('youth.life-groups.leave');
    Route::get('/notifications', [YouthPortalController::class, 'notifications'])->name('youth.notifications');
    Route::patch('/notifications/read-all', [YouthPortalController::class, 'readAllNotifications'])->name('youth.notifications.read-all');
    Route::patch('/notifications/{receipt}/read', [YouthPortalController::class, 'readNotification'])->name('youth.notifications.read');
    Route::get('/my-learning', [YouthPortalController::class, 'learning'])->name('youth.learning');
    Route::get('/my-learning/{course}', [YouthPortalController::class, 'course'])->name('youth.courses.show');
    Route::get('/my-learning/{course}/lessons/{lesson}/media', [YouthPortalController::class, 'lessonMedia'])->name('youth.lessons.media');
    Route::post('/my-learning/{course}/lessons/{lesson}/assignment', [\App\Http\Controllers\LessonAssignmentController::class, 'store'])->middleware('throttle:20,1')->name('youth.lessons.assignment');
    Route::get('/my-learning/{course}/lessons/{lesson}/assignment/file', [\App\Http\Controllers\LessonAssignmentController::class, 'file'])->name('youth.lessons.assignment.file');
    Route::get('/my-learning/{course}/quizzes/{quiz}', [YouthPortalController::class, 'quiz'])->name('youth.courses.quiz');
    Route::post('/my-learning/{course}/quizzes/{quiz}', [YouthPortalController::class, 'submitQuiz'])->middleware('throttle:20,1')->name('youth.courses.quiz.submit');
    Route::get('/my-progress', [YouthPortalController::class, 'progress'])->name('youth.progress');
    Route::get('/media-services', [YouthPortalController::class, 'media'])->name('youth.media');
    Route::get('/annual-theme', [YouthPortalController::class, 'annualTheme'])->name('youth.annual-theme');
    Route::get('/youth-directory', [\App\Http\Controllers\YouthHubController::class, 'directory'])->name('youth.directory');
    Route::get('/volunteering', [\App\Http\Controllers\YouthHubController::class, 'volunteering'])->name('youth.volunteering');
    Route::get('/community-transformation', [\App\Http\Controllers\YouthHubController::class, 'community'])->name('youth.community');
    Route::get('/advocacy', [\App\Http\Controllers\YouthHubController::class, 'advocacy'])->name('youth.advocacy');
    Route::get('/talent', [\App\Http\Controllers\YouthHubController::class, 'talent'])->name('youth.talent');
    Route::get('/podcasts', [\App\Http\Controllers\YouthHubController::class, 'podcasts'])->name('youth.podcasts');
    Route::get('/skills', [\App\Http\Controllers\YouthHubController::class, 'skills'])->name('youth.skills');
    Route::get('/entrepreneurship', [\App\Http\Controllers\YouthHubController::class, 'entrepreneurship'])->name('youth.entrepreneurship');
    Route::get('/careers', [\App\Http\Controllers\YouthHubController::class, 'careers'])->name('youth.careers');
    Route::get('/scholarships', [\App\Http\Controllers\YouthHubController::class, 'scholarships'])->name('youth.scholarships');
    Route::get('/pastoral-messages', [\App\Http\Controllers\YouthHubController::class, 'pastoralMessages'])->name('youth.pastoral-messages');

    // Messages: inbox, sent and a compose window (replaces mailto links in the portal).
    Route::get('/messages', [\App\Http\Controllers\MessageController::class, 'index'])->name('youth.messages');
    Route::post('/messages', [\App\Http\Controllers\MessageController::class, 'store'])->middleware('throttle:10,1')->name('youth.messages.store');
    Route::get('/messages/compose', [\App\Http\Controllers\MessageController::class, 'compose'])->name('youth.messages.compose');
    Route::get('/messages/{message}', [\App\Http\Controllers\MessageController::class, 'show'])->name('youth.messages.show');
    Route::delete('/messages/{message}', [\App\Http\Controllers\MessageController::class, 'destroy'])->name('youth.messages.destroy');
    Route::get('/calendar', [YouthPortalController::class, 'calendar'])->name('youth.calendar');

    Route::get('/prayer', [PublicSiteController::class, 'prayer'])->name('public.prayer');
    Route::post('/prayer', [PublicSiteController::class, 'storePrayer'])->middleware(['throttle:10,1', 'guardian.consent'])->name('public.prayer.store');
});

Route::middleware(['auth', 'cms.access', 'two-factor'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::middleware('can:viewAny,'.\App\Models\OrganisationRole::class)->group(function (): void {
    Route::get('roles', [OrganisationRoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [OrganisationRoleController::class, 'store'])->middleware('step.up')->name('roles.store');
    Route::put('roles/{organisationRole}', [OrganisationRoleController::class, 'update'])->middleware('step.up')->name('roles.update');
    Route::delete('roles/{organisationRole}', [OrganisationRoleController::class, 'destroy'])->middleware('step.up')->name('roles.destroy');
    });

    Route::middleware('can:viewAny,'.\App\Models\User::class)->group(function (): void {
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/export/csv', [UserController::class, 'exportCsv'])->middleware('step.up')->name('users.export.csv');
    Route::get('users/export/pdf', [UserController::class, 'exportPdf'])->middleware('step.up')->name('users.export.pdf');
    });
    Route::get('users/{user}', [UserController::class, 'show'])->middleware('can:view,user')->whereNumber('user')->name('users.show');
    Route::get('profile', [\App\Http\Controllers\Admin\ProfileController::class, 'show'])->name('profile.show');
    Route::put('profile', [\App\Http\Controllers\Admin\ProfileController::class, 'update'])->name('profile.update');
    Route::get('profile/signature', [\App\Http\Controllers\Admin\SignatureController::class, 'show'])->name('profile.signature');
    Route::put('profile/signature', [\App\Http\Controllers\Admin\SignatureController::class, 'update'])->middleware('throttle:20,1')->name('profile.signature.update');
    Route::delete('profile/signature', [\App\Http\Controllers\Admin\SignatureController::class, 'destroy'])->name('profile.signature.destroy');
    Route::get('profile/signature/image', [\App\Http\Controllers\Admin\SignatureController::class, 'image'])->name('profile.signature.image');
    Route::put('users/{user}', [UserController::class, 'update'])->middleware('can:update,user')->name('users.update');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('can:delete,user')->middleware('step.up')->name('users.destroy');

    Route::middleware('can:viewAny,'.\App\Models\UserOrganisationRole::class)->group(function (): void {
    Route::get('user-organisation-roles', [UserOrganisationRoleController::class, 'index'])->name('user-organisation-roles.index');
    Route::post('user-organisation-roles', [UserOrganisationRoleController::class, 'store'])->middleware('step.up')->name('user-organisation-roles.store');
    Route::get('user-organisation-roles/{userOrganisationRole}', [UserOrganisationRoleController::class, 'show'])->name('user-organisation-roles.show');
    Route::put('user-organisation-roles/{userOrganisationRole}', [UserOrganisationRoleController::class, 'update'])->middleware('step.up')->name('user-organisation-roles.update');
    Route::delete('user-organisation-roles/{userOrganisationRole}', [UserOrganisationRoleController::class, 'destroy'])->middleware('step.up')->name('user-organisation-roles.destroy');
    });

    Route::get('organisation-units/import-template', [OrganisationUnitController::class, 'importTemplate'])->name('organisation-units.import-template');
    Route::post('organisation-units/import', [OrganisationUnitController::class, 'import'])->middleware('step.up')->name('organisation-units.import');
    Route::post('organisation-units/import/confirm', [OrganisationUnitController::class, 'confirmImport'])->middleware('step.up')->name('organisation-units.import.confirm');
    Route::resource('organisation-units', OrganisationUnitController::class)->except(['show', 'create', 'edit']);
    Route::resource('content', ContentController::class)->except(['show', 'create', 'edit']);
    Route::resource('events', EventController::class)->except(['show', 'create', 'edit']);
    Route::put('events/{event}/registrations/{registration}/attendance', [EventController::class, 'updateAttendance'])->name('events.attendance.update');
    Route::get('birthdays', [\App\Http\Controllers\Admin\BirthdayController::class, 'index'])->name('birthdays.index');
    Route::post('birthdays/{profile}/send', [\App\Http\Controllers\Admin\BirthdayController::class, 'resend'])->middleware('throttle:30,1')->name('birthdays.resend');
    Route::put('birthdays/settings', [\App\Http\Controllers\Admin\BirthdayController::class, 'updateSettings'])->name('birthdays.settings');
    Route::get('events/{event}/check-in', [\App\Http\Controllers\Admin\EventCheckInController::class, 'desk'])->name('events.check-in');
    Route::post('events/{event}/check-in', [\App\Http\Controllers\Admin\EventCheckInController::class, 'lookup'])->middleware('throttle:120,1')->name('events.check-in.lookup');
    Route::get('events/check-in/{code}', [\App\Http\Controllers\Admin\EventCheckInController::class, 'ticket'])->name('events.check-in.ticket');
    Route::post('events/check-in/{code}', [\App\Http\Controllers\Admin\EventCheckInController::class, 'confirm'])->middleware('throttle:120,1')->name('events.check-in.confirm');
    Route::post('events/{event}/media', [\App\Http\Controllers\Admin\EventCheckInController::class, 'storeMedia'])->name('events.media.store');
    Route::delete('events/{event}/media/{media}', [\App\Http\Controllers\Admin\EventCheckInController::class, 'destroyMedia'])->name('events.media.destroy');
    Route::post('events/{event}/thank-you', [\App\Http\Controllers\Admin\EventCheckInController::class, 'sendThankYou'])->middleware('throttle:5,1')->name('events.thank-you');
    Route::post('events/{event}/certificates', [EventController::class, 'issueCertificates'])->middleware('throttle:20,1')->name('events.certificates.issue');
    Route::get('events/{event}/certificates/{certificate}', [EventController::class, 'certificate'])->name('events.certificates.show');
    Route::get('surveys', [\App\Http\Controllers\Admin\SurveyController::class, 'index'])->name('surveys.index');
    Route::post('surveys', [\App\Http\Controllers\Admin\SurveyController::class, 'store'])->name('surveys.store');
    Route::put('surveys/{survey}', [\App\Http\Controllers\Admin\SurveyController::class, 'update'])->name('surveys.update');
    Route::get('surveys/{survey}/results', [\App\Http\Controllers\Admin\SurveyController::class, 'results'])->name('surveys.results');
    Route::get('feedback', [\App\Http\Controllers\Admin\FeedbackController::class, 'index'])->name('feedback.index');
    Route::put('feedback/{feedback}', [\App\Http\Controllers\Admin\FeedbackController::class, 'update'])->name('feedback.update');
    Route::get('academy', [\App\Http\Controllers\Admin\AcademyController::class, 'index'])->name('academy.index');
    Route::post('academy/tracks', [\App\Http\Controllers\Admin\AcademyController::class, 'storeTrack'])->name('academy.tracks.store');
    Route::put('academy/tracks/{track}', [\App\Http\Controllers\Admin\AcademyController::class, 'updateTrack'])->name('academy.tracks.update');
    Route::put('academy/certifications/{certification}', [\App\Http\Controllers\Admin\AcademyController::class, 'reviewCertification'])->name('academy.certifications.review');
    Route::post('academy/mentorships', [\App\Http\Controllers\Admin\AcademyController::class, 'storeMentorship'])->name('academy.mentorships.store');
    Route::put('academy/mentorships/{mentorship}', [\App\Http\Controllers\Admin\AcademyController::class, 'updateMentorship'])->name('academy.mentorships.update');
    Route::get('missions', [\App\Http\Controllers\Admin\MissionController::class, 'index'])->name('missions.index');
    Route::post('missions/teams', [\App\Http\Controllers\Admin\MissionController::class, 'store'])->name('missions.teams.store');
    Route::put('missions/teams/{team}', [\App\Http\Controllers\Admin\MissionController::class, 'update'])->name('missions.teams.update');
    Route::post('missions/teams/{team}/members', [\App\Http\Controllers\Admin\MissionController::class, 'addMember'])->name('missions.members.store');
    Route::delete('missions/teams/{team}/members/{member}', [\App\Http\Controllers\Admin\MissionController::class, 'removeMember'])->name('missions.members.destroy');
    Route::put('missions/updates/{update}/review', [\App\Http\Controllers\Admin\MissionController::class, 'review'])->name('missions.updates.review');
    Route::resource('life-groups', LifeGroupController::class)->except(['show', 'create', 'edit']);
    Route::resource('courses', CourseController::class)->except(['show', 'create', 'edit']);

    Route::get('work-plans', [PlanningFinanceController::class, 'workPlans'])->name('work-plans.index');
    Route::post('work-plans', [PlanningFinanceController::class, 'storeWorkPlan'])->name('work-plans.store');
    Route::put('work-plans/{id}', [PlanningFinanceController::class, 'updateWorkPlan'])->name('work-plans.update');
    Route::delete('work-plans/{id}', [PlanningFinanceController::class, 'destroyWorkPlan'])->name('work-plans.destroy');
    Route::get('work-plans/{id}', [\App\Http\Controllers\Admin\WorkPlanController::class, 'show'])->whereNumber('id')->name('work-plans.show');
    Route::post('work-plans/{id}/{section}', [\App\Http\Controllers\Admin\WorkPlanController::class, 'storeItem'])->whereNumber('id')->whereIn('section', ['outcomes', 'milestones', 'activities', 'risks'])->name('work-plans.items.store');
    Route::put('work-plans/{id}/{section}/{item}', [\App\Http\Controllers\Admin\WorkPlanController::class, 'updateItem'])->whereNumber(['id', 'item'])->whereIn('section', ['outcomes', 'milestones', 'activities', 'risks'])->name('work-plans.items.update');
    Route::delete('work-plans/{id}/{section}/{item}', [\App\Http\Controllers\Admin\WorkPlanController::class, 'destroyItem'])->whereNumber(['id', 'item'])->whereIn('section', ['outcomes', 'milestones', 'activities', 'risks'])->name('work-plans.items.destroy');

    Route::get('annual-themes', [PlanningFinanceController::class, 'themes'])->name('annual-themes.index');
    Route::post('annual-themes', [PlanningFinanceController::class, 'storeTheme'])->name('annual-themes.store');
    Route::put('annual-themes/{id}', [PlanningFinanceController::class, 'updateTheme'])->name('annual-themes.update');
    Route::delete('annual-themes/{id}', [PlanningFinanceController::class, 'destroyTheme'])->name('annual-themes.destroy');
    Route::get('calendar', [PlanningFinanceController::class, 'calendar'])->name('calendar.index');

    Route::get('certificate-templates', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'index'])->name('certificate-templates.index');
    Route::put('certificate-templates/{type}', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'update'])->name('certificate-templates.update');
    Route::match(['get', 'post'], 'certificate-templates/{type}/preview', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'preview'])->middleware('throttle:60,1')->name('certificate-templates.preview');
    Route::get('certificate-templates/{type}/signatures/{slot}', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'signature'])->whereNumber('slot')->name('certificate-templates.signature');
    Route::post('certificate-templates/{type}/designs', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'storeDesign'])->middleware('throttle:20,1')->name('certificate-templates.designs.store');
    Route::post('certificate-templates/{type}/designs/standard', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'useStandardDesign'])->name('certificate-templates.designs.standard');
    Route::put('certificate-templates/designs/{design}', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'updateDesign'])->name('certificate-templates.designs.update');
    Route::post('certificate-templates/designs/{design}/activate', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'activateDesign'])->name('certificate-templates.designs.activate');
    Route::delete('certificate-templates/designs/{design}', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'destroyDesign'])->name('certificate-templates.designs.destroy');
    Route::get('certificate-templates/designs/{design}/preview', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'previewDesign'])->middleware('throttle:60,1')->name('certificate-templates.designs.preview');
    Route::get('certificate-templates/designs/{design}/image', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'designImage'])->name('certificate-templates.designs.image');
    Route::get('daily-verse', [\App\Http\Controllers\Admin\DailyVerseController::class, 'index'])->name('daily-verse.index');
    Route::put('daily-verse/settings', [\App\Http\Controllers\Admin\DailyVerseController::class, 'updateSettings'])->name('daily-verse.settings');
    Route::post('daily-verse', [\App\Http\Controllers\Admin\DailyVerseController::class, 'store'])->middleware('throttle:20,1')->name('daily-verse.store');
    Route::put('daily-verse/{verse}', [\App\Http\Controllers\Admin\DailyVerseController::class, 'update'])->name('daily-verse.update');
    Route::delete('daily-verse/{verse}', [\App\Http\Controllers\Admin\DailyVerseController::class, 'destroy'])->name('daily-verse.destroy');
    Route::post('courses/{course}/lessons', [CourseController::class, 'storeLesson'])->name('courses.lessons.store');
    Route::put('courses/{course}/lessons/{lesson}', [CourseController::class, 'updateLesson'])->name('courses.lessons.update');
    Route::get('courses/{course}/lessons/{lesson}/media', [CourseController::class, 'lessonMedia'])->name('courses.lessons.media');
    Route::delete('courses/{course}/lessons/{lesson}', [CourseController::class, 'destroyLesson'])->name('courses.lessons.destroy');
    Route::get('courses/{course}/quizzes', [QuizController::class, 'index'])->name('courses.quizzes.index');
    Route::get('courses/{course}/learners', [CourseController::class, 'learners'])->name('courses.learners');
    Route::get('course-departments', [\App\Http\Controllers\Admin\CourseDepartmentController::class, 'index'])->name('course-departments.index');
    Route::post('course-departments', [\App\Http\Controllers\Admin\CourseDepartmentController::class, 'store'])->name('course-departments.store');
    Route::put('course-departments/{courseDepartment}', [\App\Http\Controllers\Admin\CourseDepartmentController::class, 'update'])->name('course-departments.update');
    Route::delete('course-departments/{courseDepartment}', [\App\Http\Controllers\Admin\CourseDepartmentController::class, 'destroy'])->name('course-departments.destroy');
    Route::get('courses/{course}/assignments', [\App\Http\Controllers\Admin\LessonAssignmentController::class, 'index'])->name('courses.assignments.index');
    Route::put('courses/{course}/assignments/{submission}', [\App\Http\Controllers\Admin\LessonAssignmentController::class, 'review'])->name('courses.assignments.review');
    Route::get('courses/{course}/assignments/{submission}/file', [\App\Http\Controllers\Admin\LessonAssignmentController::class, 'file'])->name('courses.assignments.file');
    Route::post('courses/{course}/quizzes', [QuizController::class, 'store'])->name('courses.quizzes.store');
    Route::put('quizzes/{quiz}', [QuizController::class, 'update'])->name('quizzes.update');
    Route::post('quizzes/{quiz}/questions', [QuizController::class, 'storeQuestion'])->name('quizzes.questions.store');
    Route::put('quizzes/{quiz}/questions/{question}', [QuizController::class, 'updateQuestion'])->name('quizzes.questions.update');
    Route::delete('quizzes/{quiz}', [QuizController::class, 'destroy'])->name('quizzes.destroy');
    Route::delete('quizzes/{quiz}/questions/{question}', [QuizController::class, 'destroyQuestion'])->name('quizzes.questions.destroy');

    Route::resource('media', MediaAssetController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('online-services', [PlanningFinanceController::class, 'onlineServices'])->name('online-services.index');
    Route::post('online-services', [PlanningFinanceController::class, 'storeOnlineService'])->name('online-services.store');
    Route::put('online-services/{id}', [PlanningFinanceController::class, 'updateOnlineService'])->name('online-services.update');
    Route::delete('online-services/{id}', [PlanningFinanceController::class, 'destroyOnlineService'])->name('online-services.destroy');

    Route::resource('church-locations', ChurchLocationController::class)->except(['show', 'create', 'edit']);
    Route::resource('payment-gateways', PaymentGatewayController::class)->except(['show', 'create', 'edit']);

    // Social media: connect COU Youth's handles once, write each post once.
    Route::get('social', [\App\Http\Controllers\Admin\SocialMediaController::class, 'index'])->name('social.index');
    Route::post('social/posts', [\App\Http\Controllers\Admin\SocialMediaController::class, 'storePost'])->middleware('throttle:20,1')->name('social.posts.store');
    Route::post('social/targets/{target}/retry', [\App\Http\Controllers\Admin\SocialMediaController::class, 'retryTarget'])->middleware('throttle:20,1')->name('social.posts.retry');
    Route::delete('social/posts/{post}', [\App\Http\Controllers\Admin\SocialMediaController::class, 'destroyPost'])->name('social.posts.destroy');
    Route::post('social/accounts', [\App\Http\Controllers\Admin\SocialMediaController::class, 'storeAccount'])->name('social.accounts.store');
    Route::put('social/accounts/{account}', [\App\Http\Controllers\Admin\SocialMediaController::class, 'updateAccount'])->name('social.accounts.update');
    Route::delete('social/accounts/{account}', [\App\Http\Controllers\Admin\SocialMediaController::class, 'destroyAccount'])->name('social.accounts.destroy');
    Route::post('social/accounts/{account}/verify', [\App\Http\Controllers\Admin\SocialMediaController::class, 'verifyAccount'])->middleware('throttle:20,1')->name('social.accounts.verify');

    Route::get('donations', [DonationController::class, 'index'])->name('donations.index');
    // Merchant code / bank transfer payments: confirmed or rejected after checking the statement.
    Route::post('donations/{donation}/confirm', [DonationController::class, 'confirmPayment'])->name('donations.confirm');
    Route::post('donations/{donation}/reject', [DonationController::class, 'rejectPayment'])->name('donations.reject');
    Route::post('donations/campaigns', [DonationController::class, 'storeCampaign'])->name('donations.campaigns.store');
    Route::put('donations/campaigns/{campaign}', [DonationController::class, 'updateCampaign'])->name('donations.campaigns.update');
    Route::delete('donations/campaigns/{campaign}', [DonationController::class, 'destroyCampaign'])->name('donations.campaigns.destroy');

    Route::get('membership-fees', [PlanningFinanceController::class, 'membershipFees'])->name('membership-fees.index');
    Route::post('membership-fees', [PlanningFinanceController::class, 'storeMembershipFee'])->name('membership-fees.store');
    Route::put('membership-fees/{id}', [PlanningFinanceController::class, 'updateMembershipFee'])->name('membership-fees.update');
    Route::delete('membership-fees/{id}', [PlanningFinanceController::class, 'destroyMembershipFee'])->name('membership-fees.destroy');
    Route::post('membership-fees/payments', [PlanningFinanceController::class, 'recordMembershipPayment'])->name('membership-fees.payments.store');
    Route::get('financial-reports', [PlanningFinanceController::class, 'financialReports'])->name('financial-reports.index');

    Route::get('ai', [AiSettingController::class, 'index'])->name('ai.index');
    Route::post('ai/settings', [AiSettingController::class, 'store'])->name('ai.settings.store');
    Route::put('ai/settings/{aiSetting}', [AiSettingController::class, 'update'])->name('ai.settings.update');
    Route::post('ai/settings/{aiSetting}/activate', [AiSettingController::class, 'activate'])->name('ai.settings.activate');
    Route::delete('ai/settings/{aiSetting}', [AiSettingController::class, 'destroy'])->name('ai.settings.destroy');
    Route::delete('ai/settings', [AiSettingController::class, 'bulkDestroySettings'])->name('ai.settings.bulk-destroy');
    Route::delete('ai/usage', [AiSettingController::class, 'bulkDestroyUsage'])->name('ai.usage.bulk-destroy');
    Route::post('ai/test', [AiSettingController::class, 'test'])->name('ai.test');
    Route::post('ai/reports/{report}/review', [AiSettingController::class, 'reviewReport'])->name('ai.reports.review');
    Route::delete('ai/reports', [AiSettingController::class, 'bulkDestroyReports'])->name('ai.reports.bulk-destroy');

    Route::get('prayer', [PrayerRequestController::class, 'index'])->name('prayer.index');
    Route::put('prayer/{prayerRequest}', [PrayerRequestController::class, 'update'])->name('prayer.update');
    Route::get('moderation', [ModerationController::class, 'index'])->name('moderation.index');
    Route::put('moderation/{report}', [ModerationController::class, 'resolve'])->name('moderation.resolve');
    Route::post('comments/{comment}/approve', [ModerationController::class, 'approveComment'])->name('comments.approve');
    Route::post('comments/{comment}/hide', [ModerationController::class, 'hideComment'])->name('comments.hide');
    Route::delete('comments/{comment}', [ModerationController::class, 'destroyComment'])->name('comments.destroy');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('youth-progress', [\App\Http\Controllers\Admin\YouthProgressController::class, 'index'])->name('youth-progress.index');
    Route::get('youth-progress/export/csv', [\App\Http\Controllers\Admin\YouthProgressController::class, 'exportCsv'])->middleware('step.up')->name('youth-progress.export.csv');
    Route::get('youth-progress/{user}', [\App\Http\Controllers\Admin\YouthProgressController::class, 'show'])->whereNumber('user')->name('youth-progress.show');
    Route::get('system/health', [SystemHealthController::class, 'index'])->name('system.health');
    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('activity-logs/archives/{file}', [ActivityLogController::class, 'downloadArchive'])
        ->where('file', 'audit-logs-\d{4}-\d{2}\.jsonl\.gz')
        ->name('activity-logs.archives.download');
    Route::get('guardian-consents', [GuardianConsentController::class, 'index'])->name('guardian-consents.index');
    Route::get('safeguarding-concerns', [\App\Http\Controllers\Admin\SafeguardingConcernController::class, 'index'])->name('safeguarding-concerns.index');
    Route::get('safeguarding-concerns/{concern}', [\App\Http\Controllers\Admin\SafeguardingConcernController::class, 'show'])->middleware('step.up')->name('safeguarding-concerns.show');
    Route::put('safeguarding-concerns/{concern}', [\App\Http\Controllers\Admin\SafeguardingConcernController::class, 'update'])->middleware('step.up')->name('safeguarding-concerns.update');
    Route::post('guardian-consents/{guardianConsent}/approve', [GuardianConsentController::class, 'approve'])->middleware('step.up')->name('guardian-consents.approve');
    Route::post('guardian-consents/{guardianConsent}/reject', [GuardianConsentController::class, 'reject'])->middleware('step.up')->name('guardian-consents.reject');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications', [NotificationController::class, 'store'])->name('notifications.store');
    Route::put('notifications/{notification}', [NotificationController::class, 'update'])->name('notifications.update');
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::get('page-content', [PageContentController::class, 'index'])->name('page-content.index');
    Route::put('page-content/texts/{page}', [PageContentController::class, 'updateTexts'])->name('page-content.texts.update');
    Route::post('page-content/slides', [PageContentController::class, 'storeSlide'])->name('page-content.slides.store');
    Route::put('page-content/slides/{slide}', [PageContentController::class, 'updateSlide'])->name('page-content.slides.update');
    Route::delete('page-content/slides/{slide}', [PageContentController::class, 'destroySlide'])->name('page-content.slides.destroy');
    Route::post('page-content/cards', [PageContentController::class, 'storeCard'])->name('page-content.cards.store');
    Route::put('page-content/cards/{card}', [PageContentController::class, 'updateCard'])->name('page-content.cards.update');
    Route::delete('page-content/cards/{card}', [PageContentController::class, 'destroyCard'])->name('page-content.cards.destroy');
    Route::get('settings', [SiteSettingController::class, 'index'])->name('settings.index');
    Route::put('settings', [SiteSettingController::class, 'update'])->middleware('step.up')->name('settings.update');
    Route::get('settings/backup', [SiteSettingController::class, 'backup'])->middleware('step.up')->name('settings.backup');
    Route::post('settings/backup-remote', [SiteSettingController::class, 'backupRemote'])->middleware(['step.up', 'throttle:6,1'])->name('settings.backup-remote');
    Route::post('settings/backup-test', [SiteSettingController::class, 'backupTest'])->middleware(['step.up', 'throttle:10,1'])->name('settings.backup-test');
    Route::get('bulk-messages', [BulkMessageController::class, 'index'])->name('bulk.index');
    Route::post('bulk-messages', [BulkMessageController::class, 'store'])->middleware('step.up')->name('bulk.store');
});

// The payment callback address without the /api/v1 prefix, for when it is typed that way
// into a provider's portal. Providers cannot send a CSRF token.
Route::post('/payments/webhooks/{gatewaySlug}', [\App\Http\Controllers\Api\V1\PaymentWebhookController::class, 'handle'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->middleware('throttle:120,1');
Route::get('/payments/webhooks/{gatewaySlug}', [\App\Http\Controllers\Api\V1\PaymentWebhookController::class, 'ping'])
    ->middleware('throttle:60,1');
