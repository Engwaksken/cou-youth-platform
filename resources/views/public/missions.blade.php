@extends(\App\Support\PortalLayout::layout())
@section('title', 'Missions')
@section(\App\Support\PortalLayout::section())
<section class="hero page-hero">
    <span class="section-kicker">MISSIONS &amp; OUTREACH</span>
    <h1>Go and <span class="scribble">serve</span></h1>
    <p>Youth mission teams across the Church of Uganda: where they're going, how to pray for them, and stories from the field.</p>
</section>

<div class="mission-links">
    <a class="btn btn-primary" href="{{ route('public.events', ['category' => 'mission']) }}"><i class="fas fa-calendar-days"></i> Mission events</a>
    <a class="btn" href="{{ route('public.news', ['type' => 'mission']) }}"><i class="fas fa-book-open"></i> Mission resources</a>
</div>

@if($upcomingEvents->isNotEmpty())
<section class="mission-section">
    <h2>Coming up</h2>
    <div class="grid">
        @foreach($upcomingEvents as $event)
            <a class="card mission-card" href="{{ route('public.events.show', $event) }}">
                <span class="badge badge-mission">Mission event</span>
                <h3>{{ $event->title }}</h3>
                <p class="muted"><i class="fas fa-calendar"></i> {{ $event->starts_at?->format('d M Y, H:i') }}</p>
                <p class="muted"><i class="fas fa-circle-info"></i> {{ $event->registrationStateLabel() }}</p>
            </a>
        @endforeach
    </div>
</section>
@endif

<section class="mission-section">
    <h2>Mission teams</h2>
    <div class="grid">
        @forelse($teams as $team)
            <a class="card mission-card" href="{{ route('public.missions.show', $team) }}">
                <span class="badge {{ $team->status === 'active' ? 'badge-mission' : '' }}">{{ ['forming' => 'Forming', 'active' => 'On mission', 'completed' => 'Completed'][$team->status] ?? ucfirst($team->status) }}</span>
                <h3>{{ $team->name }}</h3>
                @if($team->location)<p class="muted"><i class="fas fa-location-dot"></i> {{ $team->location }}</p>@endif
                @if($team->starts_on)<p class="muted"><i class="fas fa-calendar"></i> {{ $team->starts_on->format('d M Y') }}@if($team->ends_on) to {{ $team->ends_on->format('d M Y') }}@endif</p>@endif
                <p class="muted"><i class="fas fa-church"></i> {{ $team->organisationUnit?->name ?: 'Church of Uganda Youth' }}</p>
                <span class="detail-link">How to pray <i class="fas fa-arrow-right"></i></span>
            </a>
        @empty
            <div class="card empty-card"><i class="fas fa-hands-praying"></i><h3>No mission teams yet</h3><p class="muted">Teams appear here once coordinators set them up.</p></div>
        @endforelse
    </div>
    <div class="pagination">{{ $teams->links() }}</div>
</section>

@if($stories->isNotEmpty())
<section class="mission-section">
    <h2>Stories from the field</h2>
    <div class="grid">
        @foreach($stories as $story)
            <article class="card mission-card">
                <span class="badge">{{ $story->team?->name }}</span>
                <h3>{{ $story->title }}</h3>
                <p class="muted">{{ \Illuminate\Support\Str::limit($story->body, 180) }}</p>
                <a class="detail-link" href="{{ route('public.missions.show', $story->team) }}#stories">Read more <i class="fas fa-arrow-right"></i></a>
            </article>
        @endforeach
    </div>
</section>
@endif

<style>
.section-kicker{display:inline-block;color:var(--primary);font-size:.72rem;font-weight:900;letter-spacing:.12em;margin-bottom:6px}
.mission-links{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 24px}.mission-section{margin-bottom:32px}.mission-section h2{margin:0 0 14px}
.mission-card{display:block;color:inherit}.mission-card h3{margin:10px 0 8px}.mission-card p{margin:6px 0}.badge-mission{background:#fff4e5;color:#9a3412}
.detail-link{display:inline-block;color:var(--primary);font-weight:800;margin-top:8px}.empty-card{text-align:center;grid-column:1/-1;padding:34px}.empty-card>i{font-size:2rem;color:var(--primary);margin-bottom:10px}
</style>
@endsection
