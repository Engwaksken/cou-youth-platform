<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\MissionTeam;
use App\Models\MissionTeamMember;
use App\Models\MissionUpdate;
use App\Services\Access\HierarchyScopeService;
use App\Services\Notifications\PlatformUpdateNotificationService;
use App\Support\MemberLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Mission teams: coordinators create teams, assign members, and review the
 * stories (published once approved) and reports (internal) members submit.
 */
final class MissionController extends Controller
{
    public function __construct(
        private readonly HierarchyScopeService $scope,
        private readonly PlatformUpdateNotificationService $notifications,
    ) {}

    public function index(Request $request): View
    {
        $base = MissionTeam::query();
        $this->scope->scopeQuery($base, $request->user());

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $teams = (clone $base)
            ->with(['organisationUnit', 'event', 'coordinator', 'members.user'])
            ->withCount(['members', 'updates as pending_updates_count' => fn ($q) => $q->where('status', 'pending')])
            ->when($search !== '', fn ($q) => $q->where(fn ($b) => $b->where('name', 'like', "%{$search}%")->orWhere('location', 'like', "%{$search}%")))
            ->when(in_array($status, MissionTeam::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'forming' THEN 1 WHEN 'completed' THEN 2 ELSE 3 END")
            ->orderBy('starts_on')
            ->paginate(12)
            ->withQueryString();

        $teamIds = (clone $base)->select('id');

        $pending = MissionUpdate::query()
            ->with(['team', 'author'])
            ->whereIn('mission_team_id', $teamIds)
            ->where('status', 'pending')
            ->oldest()
            ->limit(50)
            ->get();

        $missionEvents = Event::query()
            ->tap(fn ($q) => $this->scope->scopeQuery($q, $request->user()))
            ->where('category', 'mission')
            ->orderByDesc('starts_at')
            ->limit(100)
            ->get(['id', 'title', 'starts_at']);

        return view('admin.missions.index', [
            'teams' => $teams,
            'pending' => $pending,
            'missionEvents' => $missionEvents,
            'stats' => [
                'teams' => (clone $base)->count(),
                'active' => (clone $base)->where('status', 'active')->count(),
                'members' => MissionTeamMember::query()->whereIn('mission_team_id', $teamIds)->count(),
                'pending' => $pending->count(),
                'reached' => (int) MissionUpdate::query()->whereIn('mission_team_id', $teamIds)->where('kind', 'report')->where('status', 'approved')->sum('people_reached'),
            ],
            'filters' => ['q' => $search, 'status' => $status],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedTeam($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        MissionTeam::query()->create($data + ['created_by' => $request->user()->id]);

        return redirect()->route('admin.missions.index')->with('success', 'Mission team created.');
    }

    public function update(Request $request, MissionTeam $team): RedirectResponse
    {
        $this->authoriseUnit($request, $team->organisation_unit_id);
        $data = $this->validatedTeam($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        $team->update($data);

        return back()->with('success', 'Mission team updated.');
    }

    public function addMember(Request $request, MissionTeam $team): RedirectResponse
    {
        $this->authoriseUnit($request, $team->organisation_unit_id);

        $data = $request->validate([
            'member' => ['required', 'string', 'max:254'],
            'role' => ['required', Rule::in(MissionTeamMember::ROLES)],
        ]);

        $user = MemberLookup::find($data['member']);

        if (! $user) {
            return back()->withErrors(['member' => 'No member account matches that email or phone number.']);
        }

        // Same rule as events and groups: teens join activities only once a guardian has consented.
        if (MemberLookup::blockedByGuardianConsent($user)) {
            return back()->withErrors(['member' => $user->name.' cannot join a mission team until their parent or guardian confirms consent.']);
        }

        $membership = MissionTeamMember::query()->updateOrCreate(
            ['mission_team_id' => $team->id, 'user_id' => $user->id],
            ['role' => $data['role'], 'assigned_by' => $request->user()->id],
        );

        if ($membership->wasRecentlyCreated) {
            $this->notifications->notifyUsers(
                [$user->id],
                'You have joined '.$team->name,
                'You are now part of this mission team. Open My missions for the team details and to share stories.',
                route('youth.missions'),
                'missions',
                $request->user()->id,
            );
        }

        return back()->with('success', $user->name.' added to '.$team->name.'.');
    }

    public function removeMember(Request $request, MissionTeam $team, MissionTeamMember $member): RedirectResponse
    {
        $this->authoriseUnit($request, $team->organisation_unit_id);
        abort_unless($member->mission_team_id === $team->id, 404);

        $member->delete();

        return back()->with('success', 'Member removed from the team.');
    }

    public function review(Request $request, MissionUpdate $update): RedirectResponse
    {
        $update->loadMissing('team');
        $this->authoriseUnit($request, $update->team?->organisation_unit_id);

        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $update->update($data + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        $label = $update->kind === 'story' ? 'Story' : 'Report';

        if ($update->user_id) {
            $approved = $data['status'] === 'approved';
            $this->notifications->notifyUsers(
                [$update->user_id],
                $label.($approved ? ' approved: ' : ' returned: ').$update->title,
                $approved
                    ? ($update->kind === 'story' ? 'Your story is now on the team page. Thank you for sharing!' : 'Your coordinators have received your report. Thank you!')
                    : 'A coordinator has returned this to you'.(! empty($data['review_notes']) ? ' with a note: '.$data['review_notes'] : '.'),
                $approved && $update->kind === 'story' ? route('public.missions.show', $update->mission_team_id) : route('youth.missions'),
                'missions',
                $request->user()->id,
            );
        }

        return back()->with('success', $label.($data['status'] === 'approved' ? ' approved.' : ' returned to the team.'));
    }

    /** @return array<string, mixed> */
    private function validatedTeam(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'organisation_unit_id' => ['nullable', 'exists:organisation_units,id'],
            'event_id' => ['nullable', 'exists:events,id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'prayer_points' => ['nullable', 'string', 'max:3000'],
            'location' => ['nullable', 'string', 'max:200'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::in(MissionTeam::STATUSES)],
            'coordinator_id' => ['nullable', 'exists:users,id'],
        ]);
    }

    private function authoriseUnit(Request $request, mixed $unitId): void
    {
        $normalised = $unitId === null || $unitId === '' ? null : (int) $unitId;
        abort_unless($this->scope->canManage($request->user(), $normalised), 403);
    }
}
