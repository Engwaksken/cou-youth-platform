<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\LifeGroup;
use App\Models\LifeGroupAttendance;
use App\Models\LifeGroupMeeting;
use App\Models\LifeGroupMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Life Group leaders record each meeting and who came (concept module 3).
 * The records feed Life Group statistics in admin reports.
 */
final class LifeGroupMeetingController extends Controller
{
    public function index(Request $request, LifeGroup $lifeGroup): View
    {
        abort_unless($lifeGroup->isLedBy($request->user()), 403);

        $members = LifeGroupMember::query()
            ->where('life_group_id', $lifeGroup->id)
            ->where('status', 'active')
            ->join('users', 'users.id', '=', 'life_group_members.user_id')
            ->orderBy('users.name')
            ->get(['life_group_members.user_id', 'users.name']);

        $meetings = $lifeGroup->meetings()
            ->withCount(['attendances as present_count' => fn ($query) => $query->where('status', 'present')])
            ->withCount('attendances')
            ->limit(20)
            ->get();

        return view('youth.life-group-meetings', compact('lifeGroup', 'members', 'meetings'));
    }

    public function store(Request $request, LifeGroup $lifeGroup): RedirectResponse
    {
        abort_unless($lifeGroup->isLedBy($request->user()), 403);

        $memberIds = LifeGroupMember::query()
            ->where('life_group_id', $lifeGroup->id)
            ->where('status', 'active')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $data = $request->validate([
            'held_on' => [
                'required', 'date', 'before_or_equal:today',
                Rule::unique('life_group_meetings', 'held_on')->where('life_group_id', $lifeGroup->id),
            ],
            'topic' => ['nullable', 'string', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'attendance' => ['array'],
            'attendance.*' => ['required', Rule::in(LifeGroupAttendance::STATUSES)],
        ], ['held_on.unique' => 'A meeting is already recorded for that date.']);

        DB::transaction(function () use ($request, $lifeGroup, $data, $memberIds): void {
            $meeting = LifeGroupMeeting::create([
                'life_group_id' => $lifeGroup->id,
                'held_on' => $data['held_on'],
                'topic' => $data['topic'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $request->user()->id,
            ]);

            // Every active member gets a row; anyone not marked counts as absent.
            foreach ($memberIds as $userId) {
                LifeGroupAttendance::create([
                    'life_group_meeting_id' => $meeting->id,
                    'user_id' => $userId,
                    'status' => $data['attendance'][$userId] ?? 'absent',
                ]);
            }
        });

        return redirect()->route('life-groups.meetings.index', $lifeGroup)->with('success', 'Meeting and attendance saved.');
    }
}
