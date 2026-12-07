<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseEnrolment;
use App\Models\Content;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\GuardianConsent;
use App\Models\LifeGroup;
use App\Models\LifeGroupMember;
use App\Models\User;
use App\Models\MediaAsset;
use App\Models\PlatformNotificationReceipt;
use App\Models\YouthProfile;
use App\Support\ChurchOfUgandaDioceses;
use App\Support\UserProfilePhoto;
use App\Services\Auth\PhoneNumber;
use App\Services\Engagement\DailyEngagementService;
use App\Services\Safeguarding\AgeCategoryService;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use App\Services\Progress\MemberProgress;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

final class YouthPortalController extends Controller
{
    public function __construct(private readonly AgeCategoryService $ages) {}

    public function dashboard(Request $request, DailyEngagementService $daily): View
    {
        $user = $request->user();
        $profile = YouthProfile::with('organisationUnit')->where('user_id', $user->id)->first();

        // "Pick up where you left off": the unfinished course touched most recently.
        $continueCourse = CourseEnrolment::query()
            ->where('user_id', $user->id)
            ->whereNull('completed_at')
            ->whereHas('course')
            ->with('course')
            ->orderByDesc('updated_at')
            ->first();

        $enrolledCourseIds = CourseEnrolment::query()->where('user_id', $user->id)->pluck('course_id');
        $suggestedCourse = $continueCourse === null && Schema::hasTable('courses')
            ? Course::query()
                ->when(Schema::hasColumn('courses', 'is_published'), fn ($query) => $query->where('is_published', true))
                ->whereNotIn('id', $enrolledCourseIds)
                ->latest()
                ->first()
            : null;

        $registeredEventIds = Schema::hasTable('event_registrations')
            ? EventRegistration::query()->where('user_id', $user->id)->pluck('event_id')->all()
            : [];
        $upcomingEvents = Schema::hasTable('events')
            ? Event::query()
                ->where('status', 'published')
                ->where('starts_at', '>=', now()->subHours(3))
                ->orderBy('starts_at')
                ->limit(3)
                ->get()
            : collect();

        $services = Schema::hasTable('online_services')
            ? DB::table('online_services')
                ->where(function ($query): void {
                    $query->where('status', 'live')
                        ->orWhere(function ($scheduled): void {
                            $scheduled->where('status', 'scheduled')
                                ->whereBetween('starts_at', [now()->subHours(3), now()->addDays(14)]);
                        });
                })
                ->orderByRaw("case when status = 'live' then 0 else 1 end")
                ->orderBy('starts_at')
                ->limit(2)
                ->get()
            : collect();

        $notifications = PlatformNotificationReceipt::query()
            ->with('notification')
            ->where('user_id', $user->id)
            ->whereHas('notification')
            ->latest()
            ->limit(4)
            ->get();

        $dailyDevotion = Schema::hasTable('contents')
            ? Content::query()->where('status', 'published')->where('type', 'devotion')->latest('published_at')->first()
            : null;
        $featuredOpportunity = Schema::hasTable('contents')
            ? Content::query()->where('status', 'published')->where('type', 'opportunity')->latest('published_at')->first()
            : null;

        $currentTheme = Schema::hasTable('annual_themes')
            ? DB::table('annual_themes')
                ->where('is_published', true)
                ->where('year', now()->year)
                ->first()
            : null;

        return view('youth.dashboard', [
            'profile' => $profile,
            'profileCompletion' => app(MemberProgress::class)->profile($request->user(), $profile)['percent'],
            'continueCourse' => $continueCourse,
            'suggestedCourse' => $suggestedCourse,
            'upcomingEvents' => $upcomingEvents,
            'registeredEventIds' => $registeredEventIds,
            'services' => $services,
            'notifications' => $notifications,
            'dailyDevotion' => $dailyDevotion,
            'featuredOpportunity' => $featuredOpportunity,
            'currentTheme' => $currentTheme,
            'greeting' => $daily->greeting(),
            'streak' => $daily->streak($user),
            'verse' => app(\App\Services\Engagement\DailyVerseService::class)->forPlace('portal', $daily->today()),
            'stats' => [
                'life_groups' => LifeGroupMember::query()->where('user_id', $user->id)->where('status', 'active')->count(),
                'courses_done' => CourseEnrolment::query()->where('user_id', $user->id)->whereNotNull('completed_at')->count(),
                'certificates' => Schema::hasTable('course_certificates')
                    ? DB::table('course_certificates')->where('user_id', $user->id)->count()
                    : 0,
                'events' => count($registeredEventIds),
                'unread' => PlatformNotificationReceipt::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
            ],
        ]);
    }

    public function checkIn(Request $request, DailyEngagementService $daily): RedirectResponse
    {
        $isNew = $daily->checkIn($request->user());
        $streak = $daily->streak($request->user());

        $message = match (true) {
            ! $isNew => "You're already checked in for today. See you tomorrow!",
            $streak['current'] === 1 => "Checked in. Day one, let's go!",
            in_array($streak['current'], [3, 7, 14, 30, 50, 100, 200, 365], true) => "{$streak['current']} days in a row. That's a milestone, well done!",
            default => "Checked in. That's {$streak['current']} days in a row.",
        };

        return redirect()->route('youth.dashboard')->with('success', $message);
    }

    public function profile(Request $request, SmsSender $sms): View
    {
        $profile = YouthProfile::with(['organisationUnit', 'diocese'])->where('user_id', $request->user()->id)->first();
        $units = Schema::hasTable('organisation_units') ? \App\Support\LocalChurches::all() : collect();
        $dioceses = ChurchOfUgandaDioceses::options();

        return view('youth.profile', [
            'profile' => $profile,
            'units' => $units,
            'dioceses' => $dioceses,
            'user' => $request->user(),
            'maskedPhone' => $request->user()->phone ? $sms->mask((string) $request->user()->phone) : null,
            'passkeys' => $request->user()->passkeys()->latest()->get(),
            'devices' => $request->user()->deviceCredentials()->latest()->get(),
            'consent' => $profile?->age_category === 'teen' ? $request->user()->guardianConsent : null,
            'activity' => $this->profileActivity((int) $request->user()->id),
            'profileProgress' => app(MemberProgress::class)->profile($request->user(), $profile),
        ]);
    }

    /** The member's own progress: profile, courses, academy and involvement. */
    public function progress(Request $request, MemberProgress $progress): View
    {
        $user = $request->user()->loadMissing('youthProfile');

        return view('youth.progress', ['report' => $progress->report($user), 'user' => $user]);
    }

    /** Counts shown on the profile overview. */
    private function profileActivity(int $userId): array
    {
        $count = static fn (string $table, ?callable $scope = null): int => Schema::hasTable($table)
            ? (int) tap(DB::table($table)->where('user_id', $userId), fn ($q) => $scope ? $scope($q) : null)->count()
            : 0;

        return [
            'groups' => $count('life_group_members', fn ($q) => $q->where('status', 'active')),
            'courses' => $count('course_enrolments'),
            'events' => $count('event_registrations'),
            'certificates' => $count('course_certificates'),
        ];
    }

    public function updateProfile(Request $request, PhoneNumber $phones): RedirectResponse
    {
        $data = $request->validate([
            'date_of_birth' => ['required', 'date', 'before:today'],
            'organisation_unit_id' => ['nullable', 'string', 'max:20'],
            'other_church_name' => ['nullable', 'string', 'max:190'],
            'diocese_id' => ['required', 'integer', ChurchOfUgandaDioceses::existsRule()],
            'school_institution' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'interests' => ['nullable', 'string', 'max:2000'],
            'talents' => ['nullable', 'string', 'max:2000'],
            'skills' => ['nullable', 'string', 'max:2000'],
            'ministry_interests' => ['nullable', 'string', 'max:2000'],
            'profile_public' => ['sometimes', 'boolean'],
            ...UserProfilePhoto::rules(),
        ], [], ['diocese_id' => 'diocese']);

        $data = array_merge($data, \App\Support\LocalChurches::resolveChoice(
            $data['organisation_unit_id'] ?? null,
            $data['other_church_name'] ?? null,
            (int) $data['diocese_id'],
        ));

        try {
            $data['age_category'] = $this->ages->resolve($data['date_of_birth']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'date_of_birth' => $exception->getMessage(),
            ]);
        }

        if ($data['age_category'] === 'teen'
            && ! GuardianConsent::query()->where('user_id', $request->user()->id)->exists()) {
            throw ValidationException::withMessages([
                'date_of_birth' => 'Guardian consent is required for accounts in the teen age category.',
            ]);
        }

        foreach (['interests', 'talents', 'skills', 'ministry_interests'] as $field) {
            $data[$field] = collect(explode(',', (string) ($data[$field] ?? '')))
                ->map(fn (string $value) => trim($value))
                ->filter()
                ->values()
                ->all();
        }

        $data['profile_public'] = $request->boolean('profile_public');

        // The phone lives on the user. A verified number is only changed through the
        // SMS verification flow, so here it is saved only while it is not verified.
        $user = $request->user();
        if (array_key_exists('phone', $data) && ! $user->hasVerifiedPhone()) {
            $user->phone = filled($data['phone']) ? $phones->normalise((string) $data['phone']) : null;
            $user->phone_verified_at = null;
            $user->save();
        }
        unset($data['phone']);

        YouthProfile::updateOrCreate(
            ['user_id' => $user->id],
            $data,
        );

        UserProfilePhoto::updateUser($request->user(), array_intersect_key($data, array_flip(['photo', 'remove_photo'])));

        return back()->with('success', 'Your youth profile has been updated.');
    }

    public function lifeGroups(Request $request): View
    {
        $userId = $request->user()->id;
        $groups = LifeGroup::query()
            ->with('organisationUnit')
            ->withCount(['members' => fn ($query) => $query->where('status', 'active')])
            ->where('is_active', true)
            ->orderBy('name')
            ->paginate(12);

        $membershipIds = LifeGroupMember::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->pluck('life_group_id')
            ->all();

        $ledIds = LifeGroup::query()
            ->where('leader_user_id', $userId)
            ->orWhereIn('id', LifeGroupMember::query()->where('user_id', $userId)->where('role', 'leader')->where('status', 'active')->select('life_group_id'))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return view('youth.life-groups', compact('groups', 'membershipIds', 'ledIds'));
    }

    public function joinLifeGroup(Request $request, LifeGroup $lifeGroup): RedirectResponse
    {
        $userId = (int) $request->user()->id;

        DB::transaction(function () use ($lifeGroup, $userId): void {
            $lockedGroup = LifeGroup::query()->whereKey($lifeGroup->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedGroup->is_active, 404);

            if (User::query()->find($userId)?->youthProfile?->age_category === 'teen' && ! $lockedGroup->hasAdultLeader()) {
                throw ValidationException::withMessages([
                    'life_group' => 'This group needs an adult leader before teens can join. Ask your youth leader.',
                ]);
            }

            $existing = LifeGroupMember::query()
                ->where('life_group_id', $lockedGroup->id)
                ->where('user_id', $userId)
                ->first();

            if ($existing?->status === 'active') {
                return;
            }

            if ($lockedGroup->member_limit) {
                $activeCount = LifeGroupMember::query()
                    ->where('life_group_id', $lockedGroup->id)
                    ->where('status', 'active')
                    ->count();

                if ($activeCount >= $lockedGroup->member_limit) {
                    throw ValidationException::withMessages([
                        'life_group' => 'This Life Group has reached its member limit.',
                    ]);
                }
            }

            LifeGroupMember::query()->updateOrCreate(
                ['life_group_id' => $lockedGroup->id, 'user_id' => $userId],
                ['role' => 'member', 'status' => 'active'],
            );
        });

        return back()->with('success', 'You have joined '.$lifeGroup->name.'.');
    }

    public function leaveLifeGroup(Request $request, LifeGroup $lifeGroup): RedirectResponse
    {
        LifeGroupMember::query()
            ->where('life_group_id', $lifeGroup->id)
            ->where('user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'active'])
            ->update(['status' => 'left']);

        return back()->with('success', 'You have left '.$lifeGroup->name.'.');
    }

    public function notifications(Request $request): View
    {
        $receipts = PlatformNotificationReceipt::query()
            ->with('notification')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(15);

        return view('youth.notifications', compact('receipts'));
    }

    public function readNotification(Request $request, PlatformNotificationReceipt $receipt): RedirectResponse
    {
        abort_unless((int) $receipt->user_id === (int) $request->user()->id, 403);
        $receipt->update(['read_at' => $receipt->read_at ?: now()]);

        $url = trim((string) ($receipt->notification?->action_url ?? ''));
        if ($url === '') {
            return back()->with('success', 'Notification marked as read.');
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return redirect()->to($url);
        }

        if (filter_var($url, FILTER_VALIDATE_URL)
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https') {
            return redirect()->away($url);
        }

        return back()->with('success', 'Notification marked as read.');
    }

    public function readAllNotifications(Request $request): RedirectResponse
    {
        PlatformNotificationReceipt::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function learning(Request $request): View
    {
        $profile = YouthProfile::where('user_id', $request->user()->id)->first();
        $enrolments = CourseEnrolment::query()
            ->with('course')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(12);

        $availableCourses = Course::query()
            ->where('is_published', true)
            ->when($profile?->age_category, fn ($query, $age) => $query->whereIn('age_category', [$age, 'all']))
            // Courses already enrolled in show above, not as suggestions.
            ->whereNotIn('id', CourseEnrolment::query()->where('user_id', $request->user()->id)->select('course_id'))
            ->latest()
            ->limit(8)
            ->get();

        return view('youth.learning', compact('enrolments', 'availableCourses'));
    }

    /** An enrolled course inside the portal: every lesson in full, with progress. */
    public function course(Request $request, Course $course): View|RedirectResponse
    {
        abort_unless((bool) $course->is_published, 404);

        $enrolment = CourseEnrolment::query()
            ->where('course_id', $course->id)
            ->where('user_id', $request->user()->id)
            ->first();

        // Not enrolled yet: the public course page has the "Enrol" button.
        if (! $enrolment) {
            return redirect()->route('public.courses.show', $course);
        }

        $lessons = $course->lessons()->where('is_published', true)->get();
        $completedLessonIds = DB::table('lesson_progress')
            ->where('user_id', $request->user()->id)
            ->whereIn('lesson_id', $lessons->pluck('id'))
            ->whereNotNull('completed_at')
            ->pluck('lesson_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Open the first unfinished lesson unless the youth picked one.
        $selectedId = (int) $request->query('lesson', 0);
        $current = $lessons->firstWhere('id', $selectedId)
            ?? $lessons->first(fn ($lesson) => ! in_array((int) $lesson->id, $completedLessonIds, true))
            ?? $lessons->first();
        $current?->load('quiz');

        $summary = app(\App\Services\Courses\CourseProgress::class)->summary($course, $request->user());
        $finalQuizzes = $course->quizzes()->practiceQuizzes()->where('is_published', true)->whereNull('lesson_id')->whereHas('questions')->get();
        $exams = $course->quizzes()->exams()->where('is_published', true)->whereHas('questions')->withCount('questions')->get();
        $bestScores = \App\Models\QuizAttempt::query()->where('user_id', $request->user()->id)
            ->whereIn('course_quiz_id', $course->quizzes()->select('id'))
            ->selectRaw('course_quiz_id, MAX(percentage) as best')->groupBy('course_quiz_id')
            ->pluck('best', 'course_quiz_id')->map(fn ($v) => (int) $v)->all();

        $tuition = app(\App\Services\Courses\CourseTuition::class)->status($course, $request->user());

        return view('youth.course', compact('course', 'enrolment', 'lessons', 'completedLessonIds', 'current', 'summary', 'finalQuizzes', 'exams', 'bestScores', 'tuition'));
    }

    /** A lesson's uploaded file, for enrolled youth while the lesson is open. */
    public function lessonMedia(Request $request, Course $course, \App\Models\Lesson $lesson, \App\Services\Courses\LessonMedia $media)
    {
        abort_unless($course->is_published && $lesson->is_published && $lesson->course_id === $course->id, 404);
        abort_unless(CourseEnrolment::query()->where('course_id', $course->id)->where('user_id', $request->user()->id)->exists(), 403);
        abort_if($course->availability() === 'upcoming', 403, $course->lockedMessage() ?? '');

        return $media->respond($lesson);
    }

    public function quiz(Request $request, Course $course, \App\Models\CourseQuiz $quiz, \App\Services\Courses\CourseProgress $progress): View|RedirectResponse
    {
        $this->authoriseQuiz($request, $course, $quiz);
        $quiz->load('questions', 'lesson');
        $attempts = \App\Models\QuizAttempt::query()->where('course_quiz_id', $quiz->id)->where('user_id', $request->user()->id)->latest('id')->get();
        $lockReason = $progress->lockReason($quiz, $request->user());

        return view('youth.quiz', [
            'course' => $course,
            'quiz' => $quiz,
            'attempts' => $attempts,
            'attemptsLeft' => $progress->attemptsLeft($quiz, $request->user()),
            'passMark' => $course->passMark(),
            'lockReason' => $lockReason,
            // The clock starts when the youth opens an exam they may sit.
            'secondsLeft' => $lockReason === null && $quiz->isExam() ? $progress->startTimer($quiz, $request->user()) : null,
        ]);
    }

    public function submitQuiz(Request $request, Course $course, \App\Models\CourseQuiz $quiz, \App\Services\Courses\CourseProgress $progress): RedirectResponse
    {
        $this->authoriseQuiz($request, $course, $quiz);
        if ($reason = $progress->lockReason($quiz, $request->user())) {
            return back()->with('error', $reason);
        }
        // A timed exam that runs out hands in whatever was answered.
        $data = $request->validate(['answers' => $quiz->time_limit_minutes ? 'nullable|array' : 'required|array'], ['answers.required' => 'Answer at least one question.']);

        $late = $progress->isLate($quiz, $request->user());
        $attempt = $progress->gradeQuiz($quiz, $request->user(), $data['answers'] ?? []);
        $summary = $progress->refresh($course, $request->user());

        $message = match (true) {
            $late => 'Time ran out before your answers arrived, so this attempt scores 0%.',
            $attempt->passed => 'You scored '.$attempt->percentage.'%. Well done, you passed!',
            default => 'You scored '.$attempt->percentage.'%. The pass mark is '.$course->passMark().'%. Review the '.($quiz->isExam() ? 'lessons' : 'lesson').' and try again.',
        };
        if ($summary['certificate_issued']) {
            $message .= ' Course completed: your certificate is ready.';
        } elseif ($summary['certificate_awaiting_payment']) {
            $message .= ' Course completed: pay the course tuition to receive your certificate.';
        }

        return redirect()->route('youth.courses.quiz', [$course, $quiz])->with($attempt->passed ? 'success' : 'error', $message);
    }

    private function authoriseQuiz(Request $request, Course $course, \App\Models\CourseQuiz $quiz): void
    {
        abort_unless($course->is_published && $quiz->is_published && $quiz->course_id === $course->id, 404);
        abort_unless(CourseEnrolment::query()->where('course_id', $course->id)->where('user_id', $request->user()->id)->exists(), 403);
        abort_if($course->availability() === 'upcoming', 403, $course->lockedMessage() ?? '');
    }

    public function media(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'type' => array_key_exists((string) $request->query('type'), MediaAsset::TYPES) ? (string) $request->query('type') : '',
            'category' => array_key_exists((string) $request->query('category'), MediaAsset::CATEGORIES) ? (string) $request->query('category') : '',
        ];

        $media = Schema::hasTable('media_assets')
            ? MediaAsset::query()->library($filters['q'], $filters['type'] ?: null, $filters['category'] ?: null)->latest()->paginate(12)->withQueryString()
            : new LengthAwarePaginator([], 0, 12, 1, ['path' => request()->url(), 'query' => request()->query()]);

        $services = Schema::hasTable('online_services')
            ? DB::table('online_services')
                ->whereIn('status', ['scheduled', 'live', 'completed'])
                ->orderByRaw("CASE WHEN status = 'live' THEN 0 WHEN status = 'scheduled' THEN 1 ELSE 2 END")
                ->orderByDesc('starts_at')
                ->limit(12)
                ->get()
            : collect();

        return view('youth.media', compact('media', 'services', 'filters'));
    }

    public function annualTheme(): View
    {
        $themes = Schema::hasTable('annual_themes')
            ? DB::table('annual_themes')->where('is_published', true)->orderByDesc('year')->get()
            : collect();

        return view('youth.annual-theme', compact('themes'));
    }

    /** Event levels in the youth menu, by the type of church unit hosting the event. */
    public const EVENT_LEVELS = [
        'provincial' => ['province'],
        'diocesan' => ['diocese'],
        'local' => ['archdeaconry', 'parish', 'local_church', 'fellowship', 'chaplaincy', 'institution'],
    ];

    /** Event categories the youth menu can filter on (matched case-insensitively). */
    public const EVENT_CATEGORIES = ['mission', 'training'];

    public function calendar(Request $request): View
    {
        $category = in_array($request->query('category'), self::EVENT_CATEGORIES, true) ? (string) $request->query('category') : null;
        $level = array_key_exists((string) $request->query('level'), self::EVENT_LEVELS) ? (string) $request->query('level') : null;

        $eventsQuery = Schema::hasTable('events')
            ? DB::table('events')
                ->where('status', 'published')
                ->where('starts_at', '>=', now()->startOfMonth()->subMonth())
                ->when($category, fn ($query) => $query->whereRaw('LOWER(TRIM(category)) = ?', [$category]))
                ->when($level, function ($query) use ($level): void {
                    $unitIds = DB::table('organisation_units')->whereIn('type', self::EVENT_LEVELS[$level])->select('id');
                    // Events with no church unit belong to the whole Province.
                    $level === 'provincial'
                        ? $query->where(fn ($q) => $q->whereNull('organisation_unit_id')->orWhereIn('organisation_unit_id', $unitIds))
                        : $query->whereIn('organisation_unit_id', $unitIds);
                })
                ->orderBy('starts_at')
                ->limit(100)
            : null;
        $events = $eventsQuery?->get() ?? collect();

        $services = Schema::hasTable('online_services')
            ? DB::table('online_services')
                ->whereIn('status', ['scheduled', 'live'])
                ->where('starts_at', '>=', now()->startOfMonth()->subMonth())
                ->orderBy('starts_at')
                ->limit(100)
                ->get()
            : collect();

        return view('youth.calendar', compact('events', 'services', 'category', 'level'));
    }
}
