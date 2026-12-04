<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademyCertification;
use App\Models\AcademyTrack;
use App\Models\Course;
use App\Models\Mentorship;
use App\Models\User;
use App\Services\Academy\AcademyProgress;
use App\Services\Access\HierarchyScopeService;
use App\Services\Notifications\PlatformUpdateNotificationService;
use App\Support\MemberLookup;
use App\View\Components\Admin\UserSelect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Leadership academy: tracks (ordered courses ending in a signed-off certificate)
 * and one-to-one mentorships assigned by administrators.
 */
final class AcademyController extends Controller
{
    public function __construct(
        private readonly HierarchyScopeService $scope,
        private readonly AcademyProgress $progress,
        private readonly PlatformUpdateNotificationService $notifications,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $tracks = AcademyTrack::query()
            ->tap(fn ($q) => $this->scope->scopeQuery($q, $user))
            ->with(['courses', 'organisationUnit'])
            ->withCount(['certifications as certified_count' => fn ($q) => $q->where('status', 'certified')])
            ->orderBy('title')
            ->get();

        $pending = AcademyCertification::query()
            ->with(['track.courses', 'user'])
            ->whereIn('academy_track_id', $tracks->pluck('id'))
            ->where('status', 'awaiting_signoff')
            ->oldest('requested_at')
            ->get()
            ->each(fn (AcademyCertification $c) => $c->setAttribute('progress', $c->track && $c->user ? $this->progress->for($c->track, $c->user) : null));

        $mentorships = Mentorship::query()
            ->tap(fn ($q) => $this->scope->scopeQuery($q, $user))
            ->with(['mentor', 'mentee', 'track', 'organisationUnit'])
            ->withCount('checkins')
            ->withMax('checkins', 'met_on')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $courses = Course::query()->withCount('lessons')->orderBy('title')->limit(300)->get(['id', 'title', 'is_published']);

        return view('admin.academy.index', [
            'tracks' => $tracks,
            'pending' => $pending,
            'mentorships' => $mentorships,
            'courses' => $courses,
            'stats' => [
                'tracks' => $tracks->count(),
                'certified' => (int) $tracks->sum('certified_count'),
                'pending' => $pending->count(),
                'active_mentorships' => Mentorship::query()->tap(fn ($q) => $this->scope->scopeQuery($q, $user))->where('status', 'active')->count(),
            ],
        ]);
    }

    public function storeTrack(Request $request): RedirectResponse
    {
        $data = $this->validatedTrack($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        DB::transaction(function () use ($data, $request): void {
            $track = AcademyTrack::query()->create(collect($data)->except('course_ids')->all() + ['created_by' => $request->user()->id]);
            $this->syncCourses($track, $data['course_ids'] ?? []);
        });

        return redirect()->route('admin.academy.index')->with('success', 'Leadership track created.');
    }

    public function updateTrack(Request $request, AcademyTrack $track): RedirectResponse
    {
        $this->authoriseUnit($request, $track->organisation_unit_id);
        $data = $this->validatedTrack($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        DB::transaction(function () use ($track, $data): void {
            $track->update(collect($data)->except('course_ids')->all());
            $this->syncCourses($track, $data['course_ids'] ?? []);
        });

        return back()->with('success', 'Leadership track updated.');
    }

    public function reviewCertification(Request $request, AcademyCertification $certification): RedirectResponse
    {
        $certification->loadMissing(['track', 'user']);
        $this->authoriseUnit($request, $certification->track?->organisation_unit_id);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['certify', 'decline'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['decision'] === 'certify') {
            // Re-check at sign-off: courses or quizzes may have changed since the request.
            if (! $certification->track || ! $certification->user || ! $this->progress->for($certification->track, $certification->user)['complete']) {
                return back()->withErrors(['certification' => 'This member has not yet completed every course and quiz in the track.']);
            }

            $certification->update([
                'status' => 'certified',
                'signed_off_by' => $request->user()->id,
                'signed_off_at' => now(),
                'notes' => $data['notes'] ?? null,
                'certificate_number' => sprintf('COU-LA-%s-%04d-%06d', now()->format('Y'), $certification->academy_track_id, $certification->user_id),
            ]);

            $this->notifications->notifyUsers(
                [$certification->user_id],
                'You are certified: '.$certification->track->title,
                'Congratulations! A leader has signed off your leadership certificate ('.$certification->certificate_number.').',
                route('youth.academy'),
                'discipleship',
                $request->user()->id,
            );

            return back()->with('success', $certification->user->name.' is now certified.');
        }

        $certification->update([
            'status' => 'declined',
            'signed_off_by' => $request->user()->id,
            'signed_off_at' => now(),
            'notes' => $data['notes'] ?? null,
        ]);

        $this->notifications->notifyUsers(
            [$certification->user_id],
            'Certificate request returned: '.($certification->track?->title ?? 'Leadership track'),
            'A leader has looked at your request'.(! empty($data['notes']) ? ' and left a note: '.$data['notes'] : '.').' Open the academy to see what to do next.',
            route('youth.academy'),
            'discipleship',
            $request->user()->id,
        );

        return back()->with('success', 'Certification request returned with your note.');
    }

    public function storeMentorship(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // Chosen from the lists of members; an email or phone number still works for older clients.
            'mentor_id' => ['nullable', 'required_without:mentor', 'integer', 'exists:users,id'],
            'mentee_id' => ['nullable', 'required_without:mentee', 'integer', 'exists:users,id'],
            'mentor' => ['nullable', 'string', 'max:254'],
            'mentee' => ['nullable', 'string', 'max:254'],
            'organisation_unit_id' => ['nullable', 'exists:organisation_units,id'],
            'academy_track_id' => ['nullable', 'exists:academy_tracks,id'],
            'goals' => ['nullable', 'string', 'max:3000'],
            'started_on' => ['nullable', 'date'],
        ], [
            'mentor_id.required_without' => 'Choose a mentor.',
            'mentee_id.required_without' => 'Choose a mentee.',
        ]);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        $mentor = ! empty($data['mentor_id']) ? User::query()->find($data['mentor_id']) : MemberLookup::find((string) ($data['mentor'] ?? ''));
        $mentee = ! empty($data['mentee_id']) ? User::query()->find($data['mentee_id']) : MemberLookup::find((string) ($data['mentee'] ?? ''));

        $errors = [];
        if (! $mentor) {
            $errors['mentor'] = 'No account matches the mentor email or phone number.';
        }
        if (! $mentee) {
            $errors['mentee'] = 'No account matches the mentee email or phone number.';
        }
        // Scoped administrators may only pair people in the church units they manage.
        if (! $this->scope->isSuperAdmin($request->user())) {
            $unitIds = $this->scope->allowedUnitIds($request->user())->all();
            if ($mentor && ! UserSelect::poolQuery('members', $unitIds)->whereKey($mentor->id)->exists()) {
                $errors['mentor'] = $mentor->name.' is not in a church unit you manage.';
            }
            if ($mentee && ! UserSelect::poolQuery('members', $unitIds)->whereKey($mentee->id)->exists()) {
                $errors['mentee'] = $mentee->name.' is not in a church unit you manage.';
            }
        }
        if ($mentor && $mentee && $mentor->is($mentee)) {
            $errors['mentee'] = 'A member cannot mentor themselves.';
        }
        // Safeguarding: mentors must be adults, and teen mentees need guardian consent.
        if ($mentor && $mentor->youthProfile?->age_category === 'teen') {
            $errors['mentor'] = 'Mentors must be adults. '.$mentor->name.' is registered as a teen.';
        }
        if ($mentee && MemberLookup::blockedByGuardianConsent($mentee)) {
            $errors['mentee'] = $mentee->name.' can be mentored once their parent or guardian confirms consent.';
        }
        if ($mentor && $mentee && Mentorship::query()->where('mentor_id', $mentor->id)->where('mentee_id', $mentee->id)->where('status', '!=', 'ended')->exists()) {
            $errors['mentee'] = 'These two members are already paired.';
        }
        if ($errors !== []) {
            return back()->withErrors($errors)->withInput();
        }

        Mentorship::query()->create([
            'mentor_id' => $mentor->id,
            'mentee_id' => $mentee->id,
            'organisation_unit_id' => $data['organisation_unit_id'] ?? null,
            'academy_track_id' => $data['academy_track_id'] ?? null,
            'goals' => $data['goals'] ?? null,
            'started_on' => $data['started_on'] ?? now()->toDateString(),
            'status' => 'active',
            'assigned_by' => $request->user()->id,
        ]);

        $this->notifications->notifyUsers([$mentor->id], 'New mentee: '.$mentee->name, 'You have been asked to mentor '.$mentee->name.'. Open Mentoring to see their goals.', route('youth.mentoring'), 'discipleship', $request->user()->id);
        $this->notifications->notifyUsers([$mentee->id], 'Meet your mentor: '.$mentor->name, $mentor->name.' will be mentoring you. Open Mentoring to see your goals.', route('youth.mentoring'), 'discipleship', $request->user()->id);

        return back()->with('success', $mentor->name.' is now mentoring '.$mentee->name.'.');
    }

    public function updateMentorship(Request $request, Mentorship $mentorship): RedirectResponse
    {
        $this->authoriseUnit($request, $mentorship->organisation_unit_id);

        $data = $request->validate([
            'status' => ['required', Rule::in(Mentorship::STATUSES)],
            'goals' => ['nullable', 'string', 'max:3000'],
        ]);

        $mentorship->update($data + [
            'ended_on' => $data['status'] === 'ended' ? ($mentorship->ended_on ?? now()->toDateString()) : null,
        ]);

        return back()->with('success', 'Mentorship updated.');
    }

    /** @param list<int|string> $courseIds */
    private function syncCourses(AcademyTrack $track, array $courseIds): void
    {
        $sync = [];
        foreach (array_values(array_unique(array_map('intval', $courseIds))) as $index => $courseId) {
            $sync[$courseId] = ['position' => $index + 1];
        }
        $track->courses()->sync($sync);
    }

    /** @return array<string, mixed> */
    private function validatedTrack(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'level' => ['required', Rule::in(array_keys(AcademyTrack::LEVELS))],
            'organisation_unit_id' => ['nullable', 'exists:organisation_units,id'],
            'is_published' => ['boolean'],
            'course_ids' => ['nullable', 'array', 'max:30'],
            'course_ids.*' => ['integer', 'exists:courses,id'],
        ]);
    }

    private function authoriseUnit(Request $request, mixed $unitId): void
    {
        $normalised = $unitId === null || $unitId === '' ? null : (int) $unitId;
        abort_unless($this->scope->canManage($request->user(), $normalised), 403);
    }
}
