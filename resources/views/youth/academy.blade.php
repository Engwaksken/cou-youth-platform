@extends('youth.layout')
@section('title', 'Leadership Academy | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>Leadership <span class="scribble">academy</span></h1>
    <p>Grow as a servant leader, one track at a time. Finish the courses, pass the quizzes, and a leader will sign off your certificate.</p>
</section>

@if($errors->any())<div class="flash" role="alert" style="background:#fef2f2;color:#991b1b">{{ $errors->first() }}</div>@endif

<div class="track-list">
@forelse($tracks as $track)
    @php($p = $progress[$track->id])
    @php($cert = $certifications->get($track->id))
    <section class="card track">
        <div class="track-head">
            <div>
                <span class="badge badge-sun">{{ $track->levelLabel() }}</span>
                <h2>{{ $track->title }}</h2>
                @if($track->description)<p class="muted">{{ $track->description }}</p>@endif
            </div>
            <div class="track-meter" aria-label="{{ $p['done'] }} of {{ $p['total'] }} courses done">
                <strong>{{ $p['done'] }}/{{ $p['total'] }}</strong><small>courses done</small>
            </div>
        </div>

        <ol class="track-courses">
            @foreach($p['courses'] as $row)
                <li class="{{ $row['done'] ? 'is-done' : '' }}">
                    <i class="fas {{ $row['done'] ? 'fa-circle-check' : ($row['enrolled'] ? 'fa-circle-half-stroke' : 'fa-circle') }}" aria-hidden="true"></i>
                    <a href="{{ route('public.courses.show', $row['course']) }}">{{ $row['course']->title }}</a>
                    <small class="muted">
                        @if($row['done']) Done
                        @elseif($row['completed']) Quizzes {{ $row['quizzes_passed'] }}/{{ $row['quizzes_total'] }} passed
                        @elseif($row['enrolled']) In progress
                        @else Not started
                        @endif
                    </small>
                </li>
            @endforeach
        </ol>

        <div class="track-foot">
            @if($cert?->status === 'certified')
                <p class="cert-ok"><i class="fas fa-award" aria-hidden="true"></i> Certified {{ $cert->signed_off_at?->format('j M Y') }} · Certificate {{ $cert->certificate_number }}</p>
                <a class="btn" href="{{ route('youth.academy.certificate', $cert) }}"><i class="fas fa-print"></i> View &amp; print certificate</a>
            @elseif($cert?->status === 'awaiting_signoff')
                <p class="muted"><i class="fas fa-hourglass-half" aria-hidden="true"></i> Waiting for a leader to sign off your certificate.</p>
            @elseif($p['complete'])
                @if($cert?->status === 'declined' && $cert->notes)<p class="muted">Leader's note: {{ $cert->notes }}</p>@endif
                <form method="POST" action="{{ route('youth.academy.certify', $track) }}">@csrf<button class="btn btn-primary" type="submit"><i class="fas fa-award"></i> Request my certificate</button></form>
            @else
                <p class="muted">Finish every course and quiz to request your certificate.</p>
            @endif
        </div>
    </section>
@empty
    <div class="card empty-card">
        <span class="empty-emoji" aria-hidden="true"><i class="fas fa-graduation-cap"></i></span>
        <h3>No leadership tracks yet</h3>
        <p class="muted">Tracks appear here once your church publishes them. In the meantime, try a course.</p>
        <a class="btn btn-primary" href="{{ route('public.courses') }}">Browse courses</a>
    </div>
@endforelse
</div>

<style>
.track-list{display:grid;gap:16px}.track-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start}.track-head h2{margin:8px 0 4px}
.track-meter{text-align:center;min-width:90px;padding:10px;border-radius:12px;background:var(--sun-soft)}.track-meter strong{display:block;font-size:1.4rem}.track-meter small{color:var(--muted)}
.track-courses{list-style:none;padding:0;margin:14px 0;display:grid;gap:8px}.track-courses li{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.track-courses li.is-done i{color:#15803d}.track-courses small{margin-left:auto}
.track-foot form{margin:0}.cert-ok{font-weight:800;color:#166534}
@media(max-width:560px){.track-head{flex-direction:column}.track-courses small{margin-left:0;width:100%}}
</style>
@endsection
