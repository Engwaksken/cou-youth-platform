@extends('youth.layout')
@section('title', 'My Missions | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>My <span class="scribble">missions</span></h1>
    <p>The mission teams you're part of. Share a story from the field or send your coordinators a report.</p>
</section>

@if($errors->any())<div class="flash" role="alert" style="background:#fef2f2;color:#991b1b"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@forelse($teams as $team)
    @php($myRole = $team->members->first()?->role)
    <section class="card mission-team">
        <div class="team-head">
            <div>
                <h2>{{ $team->name }}</h2>
                <p class="muted">
                    {{ ['forming' => 'Forming', 'active' => 'On mission', 'completed' => 'Completed'][$team->status] ?? ucfirst($team->status) }}
                    @if($team->location) · {{ $team->location }}@endif
                    @if($team->starts_on) · {{ $team->starts_on->format('j M Y') }}@if($team->ends_on) to {{ $team->ends_on->format('j M Y') }}@endif @endif
                </p>
            </div>
            @if($myRole === 'leader')<span class="badge badge-sun">Team leader</span>@endif
        </div>
        @if($team->coordinator)<p class="muted">Coordinator: {{ $team->coordinator->name }}</p>@endif
        @if($team->event)<p><a href="{{ route('public.events.show', $team->event) }}">{{ $team->event->title }} <i class="fas fa-arrow-right"></i></a></p>@endif
        <p><a href="{{ route('public.missions.show', $team) }}">Team page and prayer points <i class="fas fa-arrow-right"></i></a></p>

        <details class="submit-box">
            <summary class="btn btn-primary"><i class="fas fa-pen"></i> Share a story or report</summary>
            <form method="POST" action="{{ route('youth.missions.updates.store', $team) }}" class="submit-form">
                @csrf
                <fieldset>
                    <legend>What are you sharing?</legend>
                    <label><input type="radio" name="kind" value="story" checked> A story, shown publicly after a coordinator approves it</label>
                    <label><input type="radio" name="kind" value="report"> A report, seen only by coordinators</label>
                </fieldset>
                <label>Title<input placeholder="e.g. Outreach in Gulu" name="title" required maxlength="200"></label>
                <label>What happened?<textarea placeholder="Tell us what happened" name="body" rows="5" required maxlength="5000"></textarea></label>
                <label>People reached (reports only)<input placeholder="e.g. 120" name="people_reached" type="number" min="0" inputmode="numeric"></label>
                <p class="muted safety-note"><i class="fas fa-shield-halved" aria-hidden="true"></i> Please don't include names, photos or details that identify children or vulnerable people.</p>
                <button class="btn btn-primary" type="submit">Send</button>
            </form>
        </details>
    </section>
@empty
    <div class="card empty-card">
        <span class="empty-emoji" aria-hidden="true"><i class="fas fa-hands-praying"></i></span>
        <h3>You're not on a mission team yet</h3>
        <p class="muted">Coordinators add members to teams. Look out for mission events, or talk to your youth leader.</p>
        <a class="btn btn-primary" href="{{ route('youth.events', ['category' => 'mission']) }}">See mission events</a>
    </div>
@endforelse

@if($mySubmissions->isNotEmpty())
<section class="activity-section">
    <h2>What you've shared</h2>
    <div class="submission-list">
        @foreach($mySubmissions as $item)
            <article class="card submission">
                <div>
                    <strong>{{ $item->title }}</strong>
                    <small class="muted">{{ ucfirst($item->kind) }} · {{ $item->team?->name }} · {{ $item->created_at->format('j M Y') }}</small>
                    @if($item->status === 'rejected' && $item->review_notes)<p class="muted">Coordinator note: {{ $item->review_notes }}</p>@endif
                </div>
                <span class="badge {{ $item->status === 'approved' ? 'badge-good' : ($item->status === 'rejected' ? '' : 'badge-sun') }}">{{ ['pending' => 'Awaiting review', 'approved' => $item->kind === 'story' ? 'Published' : 'Received', 'rejected' => 'Returned'][$item->status] ?? ucfirst($item->status) }}</span>
            </article>
        @endforeach
    </div>
</section>
@endif

<style>
.mission-team{margin-bottom:16px}.team-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.team-head h2{margin:0 0 4px}
.submit-box{margin-top:12px}.submit-box summary{list-style:none;cursor:pointer;display:inline-flex}.submit-box summary::-webkit-details-marker{display:none}
.submit-form{display:grid;gap:12px;margin-top:14px}.submit-form label{display:grid;gap:6px;font-weight:700}.submit-form fieldset{border:0;padding:0;margin:0;display:grid;gap:6px}.submit-form fieldset label{display:flex;gap:8px;font-weight:500}
.safety-note{font-size:.88rem}.activity-section{margin-top:24px}.submission-list{display:grid;gap:10px}.submission{display:flex;justify-content:space-between;gap:12px;align-items:center}.submission small{display:block}
.empty-card{text-align:center}
</style>
@endsection
