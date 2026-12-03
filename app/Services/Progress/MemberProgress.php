<?php

declare(strict_types=1);

namespace App\Services\Progress;

use App\Models\AcademyCertification;
use App\Models\AcademyTrack;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Academy\AcademyProgress;
use App\Services\Engagement\DailyEngagementService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One place that works out how a member is getting on: how complete their
 * profile is, where they are in each course, and how involved they are.
 * Used by the youth "My progress" page and the admin progress tracker.
 */
final class MemberProgress
{
    public function __construct(
        private readonly AcademyProgress $academy,
        private readonly DailyEngagementService $daily,
    ) {}

    /**
     * The profile checklist shown to members and admins.
     *
     * @return array{checks: array<string, bool>, percent: int, missing: list<string>}
     */
    public function profile(User $user, ?YouthProfile $profile = null): array
    {
        $profile ??= $user->relationLoaded('youthProfile') ? $user->youthProfile : $user->youthProfile()->first();

        $checks = [
            'Profile photo' => filled($user->profile_photo) || filled($profile?->profile_photo),
            'Birthday' => (bool) $profile?->date_of_birth,
            'Diocese' => (bool) $profile?->diocese_id,
            'Local church' => (bool) $profile?->organisation_unit_id,
            'School or work' => filled($profile?->school_institution),
            'Interests' => count(array_filter($profile?->interests ?? [])) > 0,
            'Verified contact' => $user->hasVerifiedContact(),
        ];

        return [
            'checks' => $checks,
            'percent' => (int) round(count(array_filter($checks)) / count($checks) * 100),
            'missing' => array_keys(array_filter($checks, fn (bool $done): bool => ! $done)),
        ];
    }

    /**
     * Every course the member has enrolled in, with lesson, quiz and certificate detail.
     *
     * @return Collection<int, array{enrolment: CourseEnrolment, course: ?Course, percent: int, status: string, lessons_done: int, lessons_total: int, quizzes_passed: int, quizzes_total: int, best_score: ?int, attempts: int, certificate: ?CourseCertificate, last_activity: ?Carbon}>
     */
    public function courses(User $user): Collection
    {
        $enrolments = CourseEnrolment::query()
            ->with(['course' => fn ($q) => $q->withCount(['lessons as published_lessons_count' => fn ($l) => $l->where('is_published', true)])])
            ->where('user_id', $user->id)
            ->orderByRaw('CASE WHEN completed_at IS NULL THEN 0 ELSE 1 END')
            ->latest('updated_at')
            ->get();

        $courseIds = $enrolments->pluck('course_id');

        $lessonsDone = DB::table('lesson_progress')
            ->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')
            ->where('lesson_progress.user_id', $user->id)
            ->where('lessons.is_published', true)
            ->whereNotNull('lesson_progress.completed_at')
            ->whereIn('lessons.course_id', $courseIds)
            ->groupBy('lessons.course_id')
            ->selectRaw('lessons.course_id, COUNT(*) AS done, MAX(lesson_progress.completed_at) AS last_done')
            ->get()
            ->keyBy('course_id');

        $quizzes = CourseQuiz::query()->whereIn('course_id', $courseIds)->where('is_published', true)->get(['id', 'course_id']);
        $attempts = QuizAttempt::query()
            ->where('user_id', $user->id)
            ->whereIn('course_quiz_id', $quizzes->pluck('id'))
            ->get(['course_quiz_id', 'percentage', 'passed']);

        $certificates = CourseCertificate::query()->where('user_id', $user->id)->whereIn('course_id', $courseIds)->get()->keyBy('course_id');

        return $enrolments->map(function (CourseEnrolment $enrolment) use ($lessonsDone, $quizzes, $attempts, $certificates): array {
            $courseQuizIds = $quizzes->where('course_id', $enrolment->course_id)->pluck('id');
            $courseAttempts = $attempts->whereIn('course_quiz_id', $courseQuizIds);
            $percent = max(0, min(100, (int) $enrolment->progress_percent));
            $lessons = $lessonsDone->get($enrolment->course_id);
            $lastDone = $lessons?->last_done ? Carbon::parse($lessons->last_done) : null;

            return [
                'enrolment' => $enrolment,
                'course' => $enrolment->course,
                'percent' => $enrolment->completed_at ? 100 : $percent,
                'status' => $enrolment->completed_at ? 'completed' : ($percent > 0 || $lessons ? 'in_progress' : 'not_started'),
                'lessons_done' => (int) ($lessons->done ?? 0),
                'lessons_total' => (int) ($enrolment->course?->published_lessons_count ?? 0),
                'quizzes_passed' => $courseAttempts->where('passed', true)->pluck('course_quiz_id')->unique()->count(),
                'quizzes_total' => $courseQuizIds->count(),
                'best_score' => $courseAttempts->isEmpty() ? null : (int) $courseAttempts->max('percentage'),
                'attempts' => $courseAttempts->count(),
                'certificate' => $certificates->get($enrolment->course_id),
                'last_activity' => $lastDone ?? $enrolment->updated_at,
            ];
        });
    }

    /**
     * Leadership tracks the member has started or asked to be certified in.
     *
     * @return Collection<int, array{track: AcademyTrack, done: int, total: int, complete: bool, certification: ?AcademyCertification}>
     */
    public function academy(User $user): Collection
    {
        $certifications = AcademyCertification::query()->where('user_id', $user->id)->get()->keyBy('academy_track_id');
        $enrolledCourseIds = CourseEnrolment::query()->where('user_id', $user->id)->pluck('course_id');

        return AcademyTrack::query()
            ->with('courses')
            ->where(fn ($q) => $q
                ->whereIn('id', $certifications->keys())
                ->orWhere(fn ($published) => $published
                    ->where('is_published', true)
                    ->whereHas('courses', fn ($c) => $c->whereIn('courses.id', $enrolledCourseIds))))
            ->orderBy('title')
            ->get()
            ->map(function (AcademyTrack $track) use ($user, $certifications): array {
                $progress = $this->academy->for($track, $user);

                return [
                    'track' => $track,
                    'done' => $progress['done'],
                    'total' => $progress['total'],
                    'complete' => $progress['complete'],
                    'certification' => $certifications->get($track->id),
                ];
            });
    }

    /**
     * Involvement beyond courses.
     *
     * @return array{streak: array, checkins_30: int, last_checkin: ?string, events_registered: int, events_attended: int, groups: int, group_meetings: int, mentorships: int, mentor_checkins: int, missions: int, surveys: int}
     */
    public function engagement(User $user): array
    {
        $since = now()->subDays(30)->toDateString();
        $count = fn (string $table, ?callable $scope = null): int => (int) DB::table($table)
            ->where('user_id', $user->id)
            ->when($scope, fn ($q) => $scope($q))
            ->count();

        $mentorshipIds = DB::table('mentorships')->where('mentee_id', $user->id)->pluck('id');

        return [
            'streak' => $this->daily->streak($user),
            'checkins_30' => $count('youth_checkins', fn ($q) => $q->where('checked_in_on', '>=', $since)),
            'last_checkin' => DB::table('youth_checkins')->where('user_id', $user->id)->max('checked_in_on'),
            'events_registered' => $count('event_registrations'),
            'events_attended' => $count('event_registrations', fn ($q) => $q->where('attendance_status', 'attended')),
            'groups' => $count('life_group_members', fn ($q) => $q->where('status', 'active')),
            'group_meetings' => $count('life_group_attendances', fn ($q) => $q->where('status', 'present')),
            'mentorships' => (int) DB::table('mentorships')->where('mentee_id', $user->id)->where('status', 'active')->count(),
            'mentor_checkins' => (int) DB::table('mentorship_checkins')->whereIn('mentorship_id', $mentorshipIds)->count(),
            'missions' => $count('mission_team_members'),
            'surveys' => $count('survey_responses'),
        ];
    }

    /**
     * Everything shown on a single member's progress page.
     *
     * @return array{profile: array, courses: Collection, academy: Collection, engagement: array, totals: array, next_steps: list<array{icon: string, text: string, route: string, params: array}>}
     */
    public function report(User $user): array
    {
        $profile = $this->profile($user);
        $courses = $this->courses($user);
        $academy = $this->academy($user);
        $engagement = $this->engagement($user);

        $totals = [
            'enrolled' => $courses->count(),
            'in_progress' => $courses->where('status', 'in_progress')->count(),
            'completed' => $courses->where('status', 'completed')->count(),
            'average' => $courses->isEmpty() ? 0 : (int) round($courses->avg('percent')),
            'lessons_done' => (int) $courses->sum('lessons_done'),
            'quizzes_passed' => (int) $courses->sum('quizzes_passed'),
            'certificates' => (int) CourseCertificate::query()->where('user_id', $user->id)->count(),
            'academy_certified' => $academy->filter(fn (array $row): bool => $row['certification']?->status === 'certified')->count(),
        ];

        return [
            'profile' => $profile,
            'courses' => $courses,
            'academy' => $academy,
            'engagement' => $engagement,
            'totals' => $totals,
            'next_steps' => $this->nextSteps($profile, $courses, $academy, $engagement),
        ];
    }

    /**
     * Light per-member figures for the admin list, worked out for a whole page at once.
     *
     * @param  Collection<int, User>  $users  With youthProfile loaded.
     * @return array<int, array{profile: array, enrolled: int, completed: int, average: int, lessons_done: int, certificates: int, last_checkin: ?string, last_activity: ?Carbon}>
     */
    public function summaries(Collection $users): array
    {
        $ids = $users->pluck('id');

        $courses = CourseEnrolment::query()
            ->whereIn('user_id', $ids)
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) AS enrolled, SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) AS completed, AVG(CASE WHEN completed_at IS NOT NULL THEN 100 ELSE progress_percent END) AS average, MAX(updated_at) AS last_course')
            ->get()
            ->keyBy('user_id');

        $lessons = DB::table('lesson_progress')
            ->whereIn('user_id', $ids)
            ->whereNotNull('completed_at')
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) AS done, MAX(completed_at) AS last_done')
            ->get()
            ->keyBy('user_id');

        $certificates = CourseCertificate::query()->whereIn('user_id', $ids)->groupBy('user_id')->selectRaw('user_id, COUNT(*) AS total')->pluck('total', 'user_id');
        $checkins = DB::table('youth_checkins')->whereIn('user_id', $ids)->groupBy('user_id')->selectRaw('user_id, MAX(checked_in_on) AS last_day')->pluck('last_day', 'user_id');

        $rows = [];
        foreach ($users as $user) {
            $course = $courses->get($user->id);
            $lesson = $lessons->get($user->id);
            $dates = array_filter([$course?->last_course, $lesson?->last_done, $checkins->get($user->id)]);

            $rows[$user->id] = [
                'profile' => $this->profile($user, $user->youthProfile),
                'enrolled' => (int) ($course->enrolled ?? 0),
                'completed' => (int) ($course->completed ?? 0),
                'average' => (int) round((float) ($course->average ?? 0)),
                'lessons_done' => (int) ($lesson->done ?? 0),
                'certificates' => (int) ($certificates->get($user->id) ?? 0),
                'last_checkin' => $checkins->get($user->id),
                'last_activity' => collect($dates)->map(fn ($date): Carbon => Carbon::parse($date))->max(),
            ];
        }

        return $rows;
    }

    /** @return list<array{icon: string, text: string, route: string, params: array}> */
    private function nextSteps(array $profile, Collection $courses, Collection $academy, array $engagement): array
    {
        $steps = [];

        if ($profile['missing'] !== []) {
            $steps[] = ['icon' => 'fa-user-pen', 'text' => 'Finish your profile: add '.mb_strtolower(implode(', ', array_slice($profile['missing'], 0, 3))).'.', 'route' => 'youth.profile', 'params' => []];
        }

        $current = $courses->firstWhere('status', 'in_progress') ?? $courses->firstWhere('status', 'not_started');
        if ($current && $current['course']) {
            $steps[] = ['icon' => 'fa-book-open', 'text' => 'Carry on with '.$current['course']->title.' ('.$current['percent'].'% done).', 'route' => 'public.courses.show', 'params' => [$current['course']]];
        } elseif ($courses->isEmpty()) {
            $steps[] = ['icon' => 'fa-book-open', 'text' => 'Start your first course.', 'route' => 'public.courses', 'params' => []];
        }

        $quizDue = $courses->first(fn (array $row): bool => $row['status'] === 'completed' && $row['quizzes_passed'] < $row['quizzes_total']);
        if ($quizDue && $quizDue['course']) {
            $steps[] = ['icon' => 'fa-circle-question', 'text' => 'Pass the quiz for '.$quizDue['course']->title.'.', 'route' => 'public.courses.show', 'params' => [$quizDue['course']]];
        }

        $ready = $academy->first(fn (array $row): bool => $row['complete'] && $row['certification'] === null);
        if ($ready) {
            $steps[] = ['icon' => 'fa-award', 'text' => 'Request your certificate for '.$ready['track']->title.'.', 'route' => 'youth.academy', 'params' => []];
        }

        if ($engagement['groups'] === 0) {
            $steps[] = ['icon' => 'fa-people-group', 'text' => 'Join a life group to grow with others.', 'route' => 'youth.life-groups', 'params' => []];
        }

        if (! $engagement['streak']['checked_in_today']) {
            $steps[] = ['icon' => 'fa-fire', 'text' => 'Check in today to keep your streak going.', 'route' => 'youth.dashboard', 'params' => []];
        }

        return $steps;
    }
}
