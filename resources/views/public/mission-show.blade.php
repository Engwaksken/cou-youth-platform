@extends(\App\Support\PortalLayout::layout())
@section('title', $team->name.' | Missions')
@section(\App\Support\PortalLayout::section())
<nav class="detail-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('public.missions') }}"><i class="fas fa-arrow-left"></i> All missions</a></nav>

<article class="mission-detail">
    <header>
        <span class="badge badge-mission">{{ ['forming' => 'Forming', 'active' => 'On mission', 'completed' => 'Completed'][$team->status] ?? ucfirst($team->status) }}</span>
        <h1>{{ $team->name }}</h1>
        <p class="muted">
            @if($team->location)<i class="fas fa-location-dot"></i> {{ $team->location }} &middot; @endif
            @if($team->starts_on)<i class="fas fa-calendar"></i> {{ $team->starts_on->format('d M Y') }}@if($team->ends_on) to {{ $team->ends_on->format('d M Y') }}@endif &middot; @endif
            <i class="fas fa-church"></i> {{ $team->organisationUnit?->name ?: 'Church of Uganda Youth' }}
        </p>
    </header>

    @if($team->description)
        <section class="card detail-section"><h2>About this mission</h2><div class="prose">{!! nl2br(e($team->description)) !!}</div></section>
    @endif

    @if($team->prayer_points)
        <section class="card detail-section prayer-points">
            <h2><i class="fas fa-hands-praying"></i> Pray for the team</h2>
            <ul>@foreach(preg_split('/\R+/', trim($team->prayer_points)) as $point)@if(trim($point) !== '')<li>{{ trim($point) }}</li>@endif @endforeach</ul>
        </section>
    @endif

    @if($team->event && $team->event->status === 'published')
        <section class="card detail-section">
            <h2>Take part</h2>
            <p>{{ $team->event->title }}: {{ $team->event->starts_at?->format('D, d M Y') }}. {{ $team->event->registrationStateLabel() }}.</p>
            <a class="btn btn-primary" href="{{ route('public.events.show', $team->event) }}">View the mission event</a>
        </section>
    @endif

    <section id="stories" class="detail-section">
        <h2>Stories from the team</h2>
        @forelse($stories as $story)
            <article class="card story">
                <h3>{{ $story->title }}</h3>
                <small class="muted">{{ $story->reviewed_at?->format('d M Y') }}</small>
                <div class="prose">{!! nl2br(e($story->body)) !!}</div>
            </article>
        @empty
            <p class="muted">No stories shared yet. Check back once the team is on the ground.</p>
        @endforelse
    </section>
</article>

<style>
.detail-breadcrumb{margin-bottom:20px}.detail-breadcrumb a{display:inline-flex;gap:8px;align-items:center;color:var(--primary);font-weight:800}
.mission-detail{max-width:820px;margin:0 auto}.mission-detail h1{font-size:clamp(1.6rem,3.6vw,2.3rem);margin:10px 0 6px}
.detail-section{margin-top:16px}.detail-section h2{margin:0 0 10px;font-size:1.15rem}.prose{line-height:1.75;overflow-wrap:anywhere}
.prayer-points ul{margin:0;padding-left:20px;line-height:1.8}.story{margin-bottom:12px}.story h3{margin:0 0 4px}.story .prose{margin-top:8px}
.badge-mission{background:#fff4e5;color:#9a3412}
</style>
@endsection
