<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\MissionTeam;
use App\Models\MissionUpdate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Public mission pages and the youth "My missions" area. Public pages never show
 * member names: only team details, prayer points and approved stories.
 */
final class MissionPortalController extends Controller
{
    public function index(): View
    {
        $teams = MissionTeam::query()
            ->publiclyVisible()
            ->with(['organisationUnit', 'event'])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'forming' THEN 1 ELSE 2 END")
            ->orderBy('starts_on')
            ->paginate(12);

        $stories = MissionUpdate::query()
            ->with('team')
            ->where('kind', 'story')
            ->where('status', 'approved')
            ->whereHas('team', fn ($q) => $q->publiclyVisible())
            ->latest('reviewed_at')
            ->limit(6)
            ->get();

        $upcomingEvents = Event::query()
            ->where('status', 'published')
            ->where('category', 'mission')
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(3)
            ->get();

        return view('public.missions', compact('teams', 'stories', 'upcomingEvents'));
    }

    public function show(MissionTeam $team): View
    {
        abort_unless(in_array($team->status, MissionTeam::PUBLIC_STATUSES, true), 404);

        $team->loadMissing(['organisationUnit', 'event']);
        $stories = $team->approvedStories()->get();

        return view('public.mission-show', compact('team', 'stories'));
    }

    public function mine(Request $request): View
    {
        $user = $request->user();

        $teams = MissionTeam::query()
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id))
            ->where('status', '!=', 'archived')
            ->with(['organisationUnit', 'event', 'coordinator', 'members' => fn ($q) => $q->where('user_id', $user->id)])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'forming' THEN 1 ELSE 2 END")
            ->get();

        $mySubmissions = MissionUpdate::query()
            ->with('team')
            ->where('user_id', $user->id)
            ->latest()
            ->limit(20)
            ->get();

        return view('youth.missions', compact('teams', 'mySubmissions'));
    }

    public function submit(Request $request, MissionTeam $team): RedirectResponse
    {
        abort_unless($team->status !== 'archived' && $team->hasMember($request->user()), 403);

        $data = $request->validate([
            'kind' => ['required', Rule::in(MissionUpdate::KINDS)],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'people_reached' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        MissionUpdate::query()->create([
            'mission_team_id' => $team->id,
            'user_id' => $request->user()->id,
            'kind' => $data['kind'],
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'people_reached' => $data['kind'] === 'report' ? ($data['people_reached'] ?? null) : null,
            'status' => 'pending',
        ]);

        $message = $data['kind'] === 'story'
            ? 'Thank you! Your story will appear publicly once a coordinator has reviewed it.'
            : 'Thank you! Your report has been sent to the mission coordinators.';

        return redirect()->route('youth.missions')->with('success', $message);
    }
}
