@extends('youth.layout')
@section('title', 'Mentoring | COU Youth')
@section('youth_content')
<section class="hero">
    <h1><span class="scribble">Mentoring</span></h1>
    <p>Your mentoring relationships, the goals you're working on, and the times you've met.</p>
</section>

@if($errors->any())<div class="flash" role="alert" style="background:#fef2f2;color:#991b1b">{{ $errors->first() }}</div>@endif

@if($asMentee->isEmpty() && $asMentor->isEmpty())
    <div class="card empty-card">
        <span class="empty-emoji" aria-hidden="true"><i class="fas fa-handshake"></i></span>
        <h3>No mentoring yet</h3>
        <p class="muted">Youth leaders pair mentors and mentees. If you'd like a mentor, talk to your youth leader.</p>
        <a class="btn btn-primary" href="{{ route('youth.academy') }}">Explore the leadership academy</a>
    </div>
@endif

@foreach($asMentee as $m)
    <section class="card pair">
        <span class="badge badge-sun">Your mentor</span>
        <h2>{{ $m->mentor?->name }}</h2>
        <p class="muted">Since {{ $m->started_on?->format('j M Y') ?: $m->created_at->format('j M Y') }}@if($m->track) · {{ $m->track->title }}@endif @if($m->status === 'paused') · Paused @endif</p>
        @if($m->goals)<div class="goals"><strong>Goals</strong><p>{!! nl2br(e($m->goals)) !!}</p></div>@endif
        @include('youth.partials.mentoring-checkins', ['checkins' => $m->checkins])
    </section>
@endforeach

@foreach($asMentor as $m)
    <section class="card pair">
        <span class="badge">You're mentoring</span>
        <h2>{{ $m->mentee?->name }}</h2>
        <p class="muted">Since {{ $m->started_on?->format('j M Y') ?: $m->created_at->format('j M Y') }}@if($m->track) · {{ $m->track->title }}@endif @if($m->status === 'paused') · Paused @endif</p>
        @if($m->goals)<div class="goals"><strong>Goals</strong><p>{!! nl2br(e($m->goals)) !!}</p></div>@endif
        @if($m->status === 'active')
            <details class="log-box">
                <summary class="btn btn-primary"><i class="fas fa-plus"></i> Log a check-in</summary>
                <form method="POST" action="{{ route('youth.mentoring.checkins.store', $m) }}" class="log-form">
                    @csrf
                    <label>Date<input type="date" name="met_on" required max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}"></label>
                    <label>How you met<select name="mode">@foreach(\App\Models\MentorshipCheckin::MODES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                    <label class="wide">Notes<textarea name="notes" rows="3" maxlength="3000" placeholder="What you talked about and next steps"></textarea></label>
                    <p class="muted wide safety-note"><i class="fas fa-shield-halved" aria-hidden="true"></i> Your mentee and youth leaders can read these notes. Meet in public or church settings and follow your church's safeguarding policy.</p>
                    <button class="btn btn-primary" type="submit">Save check-in</button>
                </form>
            </details>
        @endif
        @include('youth.partials.mentoring-checkins', ['checkins' => $m->checkins])
    </section>
@endforeach

<style>
.pair{margin-bottom:16px}.pair h2{margin:8px 0 4px}.goals{margin:12px 0;padding:12px;border-radius:12px;background:var(--paper-2)}.goals p{margin:6px 0 0}
.log-box{margin:12px 0}.log-box summary{list-style:none;cursor:pointer;display:inline-flex}.log-box summary::-webkit-details-marker{display:none}
.log-form{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px}.log-form label{display:grid;gap:6px;font-weight:700}.log-form .wide{grid-column:1/-1}.safety-note{font-size:.88rem;margin:0}
.checkins{list-style:none;padding:0;margin:12px 0 0;display:grid;gap:8px}.checkins li{padding:10px 12px;border:1px solid var(--edge);border-radius:12px}.checkins p{margin:4px 0 0}
.empty-card{text-align:center}
@media(max-width:560px){.log-form{grid-template-columns:1fr}}
</style>
@endsection
