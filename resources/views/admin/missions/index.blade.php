@extends('admin.layout')
@section('title','Missions')
@section('content')
@php
    $statusLabels = ['forming' => 'Forming', 'active' => 'Active', 'completed' => 'Completed', 'archived' => 'Archived'];
    $statusBadge = fn ($s) => match ($s) { 'active' => 'badge-success', 'archived' => 'badge-danger', default => 'badge-warning' };
@endphp

<div class="page-head">
    <div>
        <h1><i class="fas fa-hands-praying"></i> Missions</h1>
        <p>Mission teams, member assignments, and stories and reports waiting for review.</p>
    </div>
    <button class="btn btn-primary" data-open-modal="mission-create"><i class="fas fa-plus"></i> Add Team</button>
</div>

<div class="grid stats-grid mission-stats">
    @foreach([['Teams',$stats['teams'],'fa-people-group'],['Active',$stats['active'],'fa-circle-play'],['Members',$stats['members'],'fa-user-check'],['Awaiting review',$stats['pending'],'fa-inbox'],['People reached',$stats['reached'],'fa-earth-africa']] as [$label,$value,$icon])
        <div class="card stat-card"><div class="stat-icon"><i class="fas {{ $icon }}"></i></div><div><strong>{{ number_format((int) $value) }}</strong><span>{{ $label }}</span></div></div>
    @endforeach
</div>

<div data-tabs>
    <div class="tabs">
        <button class="tab active" data-tab-target="missions-teams"><i class="fas fa-people-group"></i> Teams <span class="tab-count">{{ $teams->total() }}</span></button>
        <button class="tab" data-tab-target="missions-review"><i class="fas fa-inbox"></i> Review queue <span class="tab-count">{{ $pending->count() }}</span></button>
    </div>

    <section id="missions-teams" class="tab-panel active">
        <div class="card">
            <form method="get" class="filters">
                <input name="q" value="{{ $filters['q'] }}" placeholder="Search team or location">
                <select name="status"><option value="">All statuses</option>@foreach($statusLabels as $value => $label)<option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>@endforeach</select>
                <button class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
                <a class="btn btn-light" href="{{ route('admin.missions.index') }}">Reset</a>
            </form>
        </div>
        <div class="card table-card"><div class="table-wrap"><table>
            <thead><tr><th>Team</th><th>Dates</th><th>Church unit</th><th>Members</th><th>Pending</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse($teams as $team)
                <tr>
                    <td><strong>{{ $team->name }}</strong><small>{{ $team->location ?: 'Location to be confirmed' }}@if($team->event) · {{ $team->event->title }}@endif @if($team->coordinator) · Coordinator: {{ $team->coordinator->name }}@endif</small></td>
                    <td>{{ $team->starts_on?->format('d M Y') ?: '—' }}@if($team->ends_on)<small>to {{ $team->ends_on->format('d M Y') }}</small>@endif</td>
                    <td>{{ $team->organisationUnit?->name ?: 'All Church' }}</td>
                    <td>{{ $team->members_count }}</td>
                    <td>{{ $team->pending_updates_count ?: '—' }}</td>
                    <td><span class="badge {{ $statusBadge($team->status) }}">{{ $statusLabels[$team->status] ?? ucfirst($team->status) }}</span></td>
                    <td><div class="actions">
                        <button class="icon-btn" title="Members" data-open-modal="mission-members-{{ $team->id }}"><i class="fas fa-users"></i></button>
                        <button class="icon-btn" title="Edit" data-open-modal="mission-edit-{{ $team->id }}"><i class="fas fa-pen"></i></button>
                        @if(in_array($team->status, \App\Models\MissionTeam::PUBLIC_STATUSES, true))<a class="icon-btn" title="View public page" href="{{ route('public.missions.show', $team) }}" target="_blank" rel="noopener"><i class="fas fa-arrow-up-right-from-square"></i></a>@endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No mission teams yet.</td></tr>
            @endforelse
            </tbody>
        </table></div><div class="pagination">{{ $teams->links() }}</div></div>
    </section>

    <section id="missions-review" class="tab-panel">
        @forelse($pending as $update)
            <article class="card review-card">
                <div class="review-head">
                    <div>
                        <span class="badge {{ $update->kind === 'story' ? 'badge-success' : '' }}">{{ $update->kind === 'story' ? 'Story (public once approved)' : 'Report (internal)' }}</span>
                        <h3>{{ $update->title }}</h3>
                        <small>{{ $update->team?->name }} · by {{ $update->author?->name ?: 'Former member' }} · {{ $update->created_at->format('d M Y H:i') }}@if($update->people_reached !== null) · {{ number_format($update->people_reached) }} people reached @endif</small>
                    </div>
                </div>
                <div class="review-body">{!! nl2br(e($update->body)) !!}</div>
                <form method="post" action="{{ route('admin.missions.updates.review', $update) }}" class="review-form">
                    @csrf @method('PUT')
                    <input name="review_notes" maxlength="2000" placeholder="Note to the team (optional)">
                    <button class="btn btn-primary" name="status" value="approved"><i class="fas fa-check"></i> Approve</button>
                    <button class="btn btn-light" name="status" value="rejected"><i class="fas fa-rotate-left"></i> Return</button>
                </form>
            </article>
        @empty
            <div class="card empty">Nothing waiting for review.</div>
        @endforelse
    </section>
</div>


<div id="mission-create" class="modal"><div class="modal-card large"><div class="modal-head"><h2><i class="fas fa-plus"></i> Add Mission Team</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.missions.teams.store') }}">@csrf @include('admin.missions._team-form', ['team' => null])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save Team</button></div></form>
</div></div>

@foreach($teams as $team)
<div id="mission-edit-{{ $team->id }}" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Edit {{ $team->name }}</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.missions.teams.update', $team) }}">@csrf @method('PUT') @include('admin.missions._team-form', ['team' => $team])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Update Team</button></div></form>
</div></div>

<div id="mission-members-{{ $team->id }}" class="modal"><div class="modal-card large"><div class="modal-head"><div><h2>{{ $team->name }}: members</h2><p>Members can submit stories and reports from their "My missions" page.</p></div><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.missions.members.store', $team) }}" class="member-form">
        @csrf
        <input name="member" required maxlength="254" placeholder="Member email or phone number">
        <select name="role">@foreach(\App\Models\MissionTeamMember::ROLES as $role)<option value="{{ $role }}">{{ ucfirst($role) }}</option>@endforeach</select>
        <button class="btn btn-primary"><i class="fas fa-user-plus"></i> Add</button>
    </form>
    <div class="table-wrap"><table class="member-table"><thead><tr><th>Name</th><th>Role</th><th>Added</th><th></th></tr></thead><tbody>
        @forelse($team->members as $member)
            <tr>
                <td><strong>{{ $member->user?->name ?: 'Removed account' }}</strong><small>{{ $member->user?->email }}</small></td>
                <td>{{ ucfirst($member->role) }}</td>
                <td>{{ $member->created_at->format('d M Y') }}</td>
                <td><form method="post" action="{{ route('admin.missions.members.destroy', [$team, $member]) }}">@csrf @method('DELETE')<button class="icon-btn" title="Remove from team"><i class="fas fa-user-minus"></i></button></form></td>
            </tr>
        @empty
            <tr><td colspan="4" class="empty">No members yet.</td></tr>
        @endforelse
    </tbody></table></div>
</div></div>
@endforeach

<style>
.mission-stats{grid-template-columns:repeat(5,minmax(0,1fr))}
.review-card{margin-bottom:12px}.review-head h3{margin:8px 0 4px}.review-head small{color:var(--muted)}.review-body{margin:12px 0;line-height:1.6;white-space:normal;overflow-wrap:anywhere}
.review-form{display:flex;gap:8px;flex-wrap:wrap}.review-form input{flex:1;min-width:200px;border:1px solid #d0d5dd;border-radius:10px;padding:10px 11px}
.member-form{display:grid;grid-template-columns:1fr 140px auto;gap:8px;margin-bottom:14px}.member-form input,.member-form select{border:1px solid #d0d5dd;border-radius:10px;padding:10px 11px}
.member-table{min-width:0}
@media(max-width:900px){.mission-stats{grid-template-columns:repeat(2,1fr)}.member-form{grid-template-columns:1fr}}
</style>
@endsection
