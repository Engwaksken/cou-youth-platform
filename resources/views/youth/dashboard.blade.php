@extends('youth.layout')
@section('title', 'Home | COU Youth')
@section('youth_content')
@use('Illuminate\Support\Str')
@php
    $firstName = Str::of(auth()->user()->name)->trim()->explode(' ')->first() ?: auth()->user()->name;
    $localNow = \Carbon\CarbonImmutable::now(config('cou_youth.engagement_timezone', 'Africa/Kampala'));
    $current = $streak['current'];

    $streakLine = match (true) {
        $streak['checked_in_today'] && $current > 1 => 'Come back tomorrow to make it '.($current + 1).'.',
        $streak['checked_in_today'] => 'Come back tomorrow to start a streak.',
        $current > 0 => "Check in to keep your {$current}-day streak going.",
        $streak['total'] > 0 => 'Fresh start today. Every streak begins with day one.',
        default => 'Check in once a day and watch your streak grow.',
    };

    $nextMine = $upcomingEvents->first(fn ($event) => in_array($event->id, $registeredEventIds, true));
    $heroLine = match (true) {
        $nextMine !== null && $nextMine->starts_at?->isToday() => "{$nextMine->title} is today. Don't be late!",
        $nextMine !== null && $nextMine->starts_at?->lessThan(now()->addDays(7)) => "{$nextMine->title} is ".$nextMine->starts_at->diffForHumans().'.',
        $stats['unread'] > 0 => 'You have '.$stats['unread'].' new '.Str::plural('update', $stats['unread']).' waiting.',
        default => "Here's what's good today.",
    };

    $shareText = $verse ? '"'.$verse['text'].'" '.$verse['ref'] : '';

    // Coming up: live or scheduled online services first, then events. Three at most.
    $comingUp = collect();
    foreach ($services as $service) {
        $comingUp->push(['kind' => 'service', 'item' => $service, 'starts' => \Illuminate\Support\Carbon::parse($service->starts_at)]);
    }
    foreach ($upcomingEvents as $event) {
        $comingUp->push(['kind' => 'event', 'item' => $event, 'starts' => $event->starts_at]);
    }
    $comingUp = $comingUp->take(3);
    $latestUpdates = $notifications->take(3);
@endphp

{{-- 1. Greeting and today's check-in --}}
<header class="dash-head">
    <div class="dash-hello">
        <p class="dash-date">{{ $localNow->format('l, j F') }}</p>
        <h1>{{ $greeting }}, <span class="scribble">{{ $firstName }}</span>.</h1>
        <p class="dash-line">{{ $heroLine }}</p>
    </div>

    <section class="checkin {{ $streak['checked_in_today'] ? 'is-done' : '' }}" aria-labelledby="streak-title">
        <div class="checkin-top">
            <span class="flame" aria-hidden="true"><i class="fas fa-fire"></i></span>
            <p class="streak-count"><strong id="streak-title">{{ $current }}</strong> day streak</p>
            @if($streak['checked_in_today'])
                <p class="checked"><i class="fas fa-circle-check" aria-hidden="true"></i> Checked in today</p>
            @else
                <form method="POST" action="{{ route('youth.check-in') }}">
                    @csrf
                    <button class="btn btn-sun btn-sm" type="submit"><i class="fas fa-hand-sparkles" aria-hidden="true"></i> I'm here today</button>
                </form>
            @endif
        </div>
        <ol class="week" aria-label="This week">
            @foreach($streak['week'] as $day)
                <li class="{{ $day['done'] ? 'done' : '' }} {{ $day['today'] ? 'today' : '' }} {{ $day['future'] ? 'future' : '' }}">
                    <span class="pip" aria-hidden="true">@if($day['done'])<i class="fas fa-check"></i>@endif</span>
                    <small aria-hidden="true">{{ Str::substr($day['label'], 0, 1) }}</small>
                    <span class="sr-only">{{ $day['label'] }}: {{ $day['done'] ? 'checked in' : ($day['future'] ? 'coming up' : 'missed') }}</span>
                </li>
            @endforeach
        </ol>
        <p class="checkin-foot">
            {{ $streakLine }}
            @if($streak['next_milestone'])<span class="sr-only">{{ $streak['next_milestone'] - $current }} more days to your {{ $streak['next_milestone'] }}-day badge.</span><span class="milestone" aria-hidden="true"><i class="fas fa-trophy"></i> {{ $streak['next_milestone'] - $current }} to go</span>@endif
        </p>
    </section>
</header>

{{-- 2. Today: the word and the devotion. The one coloured card on the page. --}}
@if($verse || $dailyDevotion)
<section class="today-card {{ $verse && $dailyDevotion ? 'has-both' : '' }}" aria-label="Today">
    @if($verse)
    <div class="today-verse">
        <p class="today-tag"><i class="fas fa-book-bible" aria-hidden="true"></i> Today's word</p>
        <blockquote>
            <p>{{ $verse['text'] }}</p>
            <cite>{{ $verse['ref'] }} @if($verse['translation'])<small>{{ $verse['translation'] }}</small>@endif</cite>
        </blockquote>
        <div class="today-actions">
            <a class="btn btn-sm" href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener noreferrer" data-share-verse data-share-text="{{ $shareText }}"><i class="fab fa-whatsapp" aria-hidden="true"></i> Share</a>
            <button class="btn btn-sm btn-ghost" type="button" data-copy-verse data-copy-text="{{ $shareText }}"><i class="fas fa-copy" aria-hidden="true"></i> <span>Copy</span></button>
        </div>
    </div>
    @endif
    @if($dailyDevotion)
    <div class="today-devotion">
        <p class="today-tag"><i class="fas fa-sun" aria-hidden="true"></i> Daily devotion</p>
        <h2>{{ $dailyDevotion->title }}</h2>
        <p>{{ $dailyDevotion->summary ?: Str::limit(strip_tags((string) $dailyDevotion->body), 150) }}</p>
        <a class="btn btn-sm" href="{{ $dailyDevotion->slug ? route('public.news.show', $dailyDevotion) : route('public.news', ['type' => 'devotion']) }}">Read devotion <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    </div>
    @endif
</section>
@endif

{{-- 3. Next up: what is coming and what to learn --}}
<div class="dash-row">
    <section class="card dash-card" aria-labelledby="coming-title">
        <div class="card-head">
            <h2 id="coming-title"><i class="fas fa-calendar-days" aria-hidden="true"></i> Coming up</h2>
            <a class="card-link" href="{{ route('youth.calendar') }}">Calendar</a>
        </div>
        @forelse($comingUp as $entry)
            @php($starts = $entry['starts'])
            @if($entry['kind'] === 'service')
                @php($service = $entry['item'])
                <a class="row {{ $service->status === 'live' ? 'is-live' : '' }}" href="{{ $service->stream_url }}" target="_blank" rel="noopener noreferrer">
                    <span class="date-tile"><b>{{ $starts->format('j') }}</b><small>{{ $starts->format('M') }}</small></span>
                    <span class="row-copy">
                        <strong>{{ $service->title }}</strong>
                        <small>@if($service->status === 'live')<span class="live-pill"><span class="live-dot"></span> Live now</span>@else Online, {{ $starts->format('D g:i A') }}@endif @if($service->speaker), {{ $service->speaker }}@endif</small>
                    </span>
                    <i class="fas fa-play row-go" aria-hidden="true"></i>
                </a>
            @else
                @php($event = $entry['item'])
                <a class="row" href="{{ route('public.events.show', $event) }}">
                    <span class="date-tile"><b>{{ $starts?->format('j') }}</b><small>{{ $starts?->format('M') }}</small></span>
                    <span class="row-copy">
                        <strong>{{ $event->title }}</strong>
                        <small>{{ $starts?->format('D g:i A') }}@if($event->venue), {{ $event->venue }}@endif</small>
                    </span>
                    @if(in_array($event->id, $registeredEventIds, true))<span class="badge badge-good"><i class="fas fa-check" aria-hidden="true"></i> Going</span>@else<i class="fas fa-chevron-right row-go" aria-hidden="true"></i>@endif
                </a>
            @endif
        @empty
            <p class="quiet">Nothing on the calendar yet. <a href="{{ route('youth.life-groups') }}">Find a life group</a> to meet up with.</p>
        @endforelse
    </section>

    <section class="card dash-card" aria-labelledby="learn-title">
        <div class="card-head">
            <h2 id="learn-title"><i class="fas fa-book-open" aria-hidden="true"></i> Keep learning</h2>
            <a class="card-link" href="{{ route('youth.learning') }}">My courses</a>
        </div>
        @if($continueCourse)
            @php($pct = (int) $continueCourse->progress_percent)
            <a class="course" href="{{ route('youth.courses.show', $continueCourse->course) }}">
                <span class="course-icon"><i class="{{ $continueCourse->course->iconClasses('fa-book-open') }}" aria-hidden="true"></i></span>
                <span class="row-copy">
                    <strong>{{ $continueCourse->course->title }}</strong>
                    <span class="progress-line">
                        <span class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="Course progress"><span style="width:{{ min(100, max(3, $pct)) }}%"></span></span>
                        <b>{{ $pct }}%</b>
                    </span>
                    <small>{{ $pct === 0 ? 'Time to open lesson one.' : ($pct >= 75 ? 'Nearly there. Finish strong!' : 'Nice progress. Keep going.') }}</small>
                </span>
            </a>
            <a class="btn btn-primary btn-sm card-cta" href="{{ route('youth.courses.show', $continueCourse->course) }}">Continue</a>
        @elseif($suggestedCourse)
            <a class="course" href="{{ route('public.courses.show', $suggestedCourse) }}">
                <span class="course-icon"><i class="{{ $suggestedCourse->iconClasses('fa-seedling') }}" aria-hidden="true"></i></span>
                <span class="row-copy">
                    <small class="eyebrow">Something new to try</small>
                    <strong>{{ $suggestedCourse->title }}</strong>
                    @if($suggestedCourse->description)<small>{{ Str::limit($suggestedCourse->description, 90) }}</small>@endif
                </span>
            </a>
            <a class="btn btn-sm card-cta" href="{{ route('public.courses.show', $suggestedCourse) }}">Take a look</a>
        @else
            <p class="quiet">No course on the go yet. <a href="{{ route('public.courses') }}">Browse courses</a></p>
        @endif
    </section>
</div>

{{-- 4. Updates and progress --}}
<div class="dash-row">
    @if($latestUpdates->isNotEmpty())
    <section class="card dash-card" aria-labelledby="updates-title">
        <div class="card-head">
            <h2 id="updates-title"><i class="fas fa-bell" aria-hidden="true"></i> From the team @if($stats['unread'])<span class="count">{{ $stats['unread'] }} new</span>@endif</h2>
            <a class="card-link" href="{{ route('youth.notifications') }}">See all</a>
        </div>
        @foreach($latestUpdates as $receipt)
            <form method="POST" action="{{ route('youth.notifications.read', $receipt) }}" class="update {{ $receipt->read_at ? '' : 'unread' }}">
                @csrf @method('PATCH')
                <button type="submit">
                    <span class="update-dot" aria-hidden="true"></span>
                    <span class="row-copy">
                        <strong>{{ $receipt->notification->title }}</strong>
                        <small>{{ Str::limit($receipt->notification->body, 70) }}</small>
                    </span>
                    <time datetime="{{ optional($receipt->created_at)->toIso8601String() }}">{{ optional($receipt->created_at)->diffForHumans(null, true, true) }}</time>
                </button>
            </form>
        @endforeach
    </section>
    @endif

    <section class="card dash-card" aria-labelledby="progress-title">
        <div class="card-head">
            <h2 id="progress-title"><i class="fas fa-chart-simple" aria-hidden="true"></i> Your progress</h2>
            <a class="card-link" href="{{ route('youth.progress') }}">See all</a>
        </div>
        <div class="stats">
            <a href="{{ route('youth.life-groups') }}"><b>{{ $stats['life_groups'] }}</b><span>{{ Str::plural('Group', $stats['life_groups']) }}</span></a>
            <a href="{{ route('youth.events') }}"><b>{{ $stats['events'] }}</b><span>{{ Str::plural('Event', $stats['events']) }}</span></a>
            <a href="{{ route('youth.learning') }}"><b>{{ $stats['courses_done'] }}</b><span>Courses done</span></a>
            <a href="{{ route('youth.certificates') }}"><b>{{ $stats['certificates'] }}</b><span>{{ Str::plural('Certificate', $stats['certificates']) }}</span></a>
        </div>
        <a class="profile-nudge" href="{{ route('youth.profile') }}">
            <span class="row-copy">
                @if($profileCompletion < 100)
                    <strong>Your profile is {{ $profileCompletion }}% done</strong>
                    <span class="meter"><span style="width:{{ max(4, $profileCompletion) }}%"></span></span>
                @else
                    <strong>Your profile is all set</strong>
                    <small>{{ $profile?->organisationUnit?->name ? 'Connected to '.$profile->organisationUnit->name : 'Thanks for keeping it up to date' }}</small>
                @endif
            </span>
            <i class="fas fa-chevron-right row-go" aria-hidden="true"></i>
        </a>
    </section>
</div>

{{-- 5. A slim strip for the year's theme and a featured opportunity --}}
@if($currentTheme || $featuredOpportunity)
<div class="strip">
    @if($currentTheme)
    <a class="strip-item" href="{{ route('youth.annual-theme') }}">
        <span class="strip-icon"><i class="fas fa-star" aria-hidden="true"></i></span>
        <span class="row-copy">
            <small>{{ $currentTheme->year }} theme</small>
            <strong>{{ $currentTheme->theme }}</strong>
        </span>
        <i class="fas fa-chevron-right row-go" aria-hidden="true"></i>
    </a>
    @endif
    @if($featuredOpportunity)
    <a class="strip-item" href="{{ $featuredOpportunity->slug ? route('public.news.show', $featuredOpportunity) : route('public.news') }}">
        <span class="strip-icon"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i></span>
        <span class="row-copy">
            <small>Featured opportunity</small>
            <strong>{{ $featuredOpportunity->title }}</strong>
        </span>
        <i class="fas fa-chevron-right row-go" aria-hidden="true"></i>
    </a>
    @endif
</div>
@endif

<style>
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}

/* One spacing scale for the whole page. */
.dash-head,.today-card,.dash-row,.strip{margin-bottom:16px}
body .btn.btn-sm{min-height:34px!important;padding:5px 14px;font-size:.84rem}
.row-copy{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
.row-copy strong{font-size:.94rem;color:var(--ink);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.row-copy small{color:var(--muted);font-size:.82rem}
.row-go{color:var(--muted);font-size:.78rem}
.quiet{margin:0;color:var(--muted);font-size:.9rem}
.quiet a{color:var(--primary);font-weight:700}

/* 1. Greeting and check-in */
.dash-head{display:grid;grid-template-columns:minmax(0,1fr) minmax(18rem,22rem);gap:16px;align-items:center}
.dash-date{margin:0;font-size:.85rem;font-weight:700;color:var(--muted)}
.dash-head h1{font-size:clamp(1.6rem,3.2vw,2.1rem);line-height:1.1;letter-spacing:-.03em;margin:2px 0 4px;font-weight:800}
.dash-line{margin:0;color:var(--ink-soft)}
.checkin{background:#fff;border:1.5px solid var(--line);border-radius:16px;padding:12px 14px}
.checkin-top{display:flex;align-items:center;gap:10px}
.checkin-top form{margin:0 0 0 auto}
.flame{width:34px;height:34px;flex:0 0 34px;border-radius:10px;display:grid;place-items:center;background:var(--coral-soft);color:var(--coral)}
.checkin.is-done .flame{background:var(--coral);color:#fff}
.streak-count{margin:0;font-size:.85rem;font-weight:700;color:var(--ink-soft)}
.streak-count strong{font-family:var(--font-display);font-size:1.35rem;color:var(--ink);margin-right:2px}
.checked{margin:0 0 0 auto;display:flex;align-items:center;gap:6px;font-weight:800;font-size:.82rem;color:var(--leaf)}
.week{list-style:none;margin:10px 0 0;padding:0;display:flex;gap:4px}
.week li{flex:1;display:flex;flex-direction:column;align-items:center;gap:2px}
.week .pip{width:100%;max-width:26px;aspect-ratio:1;border-radius:8px;border:1.5px dashed color-mix(in srgb,var(--ink) 22%,var(--line));display:grid;place-items:center;font-size:.6rem}
.week .done .pip{background:var(--sun);border:1.5px solid var(--edge);color:var(--ink)}
.week .today .pip{outline:2px solid color-mix(in srgb,var(--primary) 35%,transparent);outline-offset:1px}
.week .future .pip{opacity:.45}
.week small{font-size:.62rem;font-weight:800;color:var(--muted)}
.checkin-foot{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:8px 0 0;font-size:.78rem;color:var(--muted)}
.milestone{white-space:nowrap;font-weight:800;color:var(--ink-soft)}
.milestone i{color:var(--sun-ink,#b7791f)}

/* 2. Today */
.today-card{display:grid;grid-template-columns:1fr;gap:0;background:var(--primary);color:#fff;border-radius:18px;overflow:hidden}
.today-card.has-both{grid-template-columns:minmax(0,1.2fr) minmax(0,1fr)}
.today-verse,.today-devotion{padding:18px 20px;display:flex;flex-direction:column}
.today-devotion{background:rgba(255,255,255,.08)}
.today-tag{margin:0;display:inline-flex;align-items:center;gap:6px;font-size:.78rem;font-weight:800;color:var(--sun)}
.today-verse blockquote{margin:8px 0 14px}
.today-verse blockquote p{margin:0;font-family:var(--font-display);font-size:1.08rem;line-height:1.45;font-weight:600}
.today-verse cite{display:block;margin-top:8px;font-style:normal;font-weight:800;font-size:.86rem;color:var(--sun)}
.today-verse cite small{font-weight:600;color:rgba(255,255,255,.65);margin-left:4px}
.today-devotion h2{font-size:1.05rem;margin:8px 0 4px;color:#fff}
.today-devotion p:not(.today-tag){margin:0 0 14px;color:rgba(255,255,255,.82);font-size:.92rem}
.today-actions{display:flex;gap:8px;margin-top:auto}
.today-devotion .btn{align-self:flex-start;margin-top:auto}
body .today-card .btn{background:#fff;border-color:#fff;color:var(--ink)}
body .today-card .btn:hover,body .today-card .btn:focus-visible{background:var(--sun);border-color:var(--sun);color:var(--ink)}
body .today-card .btn.btn-ghost{background:transparent;border-color:rgba(255,255,255,.45);color:#fff}
body .today-card .btn.btn-ghost:hover,body .today-card .btn.btn-ghost:focus-visible{background:rgba(255,255,255,.12);border-color:#fff;color:#fff}

/* 3 and 4. Plain cards, two to a row */
.dash-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,20rem),1fr));gap:16px;align-items:start}
.dash-card{padding:14px 16px!important;display:flex;flex-direction:column}
.card-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px}
.card-head h2{margin:0;font-size:.95rem;font-weight:750;display:flex;align-items:center;gap:8px}
.card-head h2>i{color:var(--primary);font-size:.85rem}
.card-link{font-size:.84rem;font-weight:700;color:var(--primary)}
.card-link:hover{text-decoration:underline!important}
.count{font-size:.7rem;font-weight:800;padding:2px 8px;border-radius:999px;background:var(--coral);color:#fff}
.row{display:flex;align-items:center;gap:12px;padding:8px 4px;border-radius:10px}
.row+.row{border-top:1px solid var(--line);border-radius:0}
.row:hover{background:var(--surface-soft)}
.row .date-tile{width:40px;height:42px;flex:0 0 40px;border-radius:10px}
.row .date-tile b{font-size:.95rem}
.row.is-live .date-tile{background:var(--coral);color:#fff}
.live-pill{display:inline-flex;align-items:center;gap:5px;font-weight:800;color:var(--coral)}
.live-dot{width:7px;height:7px;border-radius:50%;background:var(--coral);animation:pulse 1.4s ease-in-out infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
.course{display:flex;align-items:center;gap:12px;padding:6px 4px;border-radius:10px}
.course:hover{background:var(--surface-soft)}
.course-icon{width:40px;height:40px;flex:0 0 40px;border-radius:12px;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary)}
.progress-line{display:flex;align-items:center;gap:8px}
.progress-line .meter{flex:1;height:6px}
.progress-line b{font-size:.78rem}
.eyebrow{font-weight:800;color:var(--primary)!important;font-size:.72rem!important}
.card-cta{align-self:flex-start;margin-top:10px}
.update{margin:0}
.update+.update{border-top:1px solid var(--line)}
.update button{width:100%;display:flex;align-items:flex-start;gap:10px;padding:8px 4px;border:0;background:none;text-align:left;cursor:pointer;color:inherit;border-radius:10px;font:inherit}
.update button:hover{background:var(--surface-soft)}
.update-dot{width:8px;height:8px;flex:0 0 8px;margin-top:6px;border-radius:50%}
.update.unread .update-dot{background:var(--coral)}
.update:not(.unread) .row-copy strong{font-weight:600;color:var(--ink-soft)}
.update time{font-size:.74rem;color:var(--muted);white-space:nowrap}
.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin:0}
.stats a{display:flex;flex-direction:column;padding:8px 10px;border-radius:10px;border:1px solid var(--line)}
.stats a:hover{border-color:var(--edge-strong)}
.stats span{font-size:.74rem;font-weight:700;color:var(--muted)}
.stats b{font-family:var(--font-display);font-size:1.3rem;font-weight:800;line-height:1.1;color:var(--ink)}
.profile-nudge{display:flex;align-items:center;gap:10px;margin-top:10px;padding:10px 12px;border-radius:12px;border:1px dashed var(--line)}
.profile-nudge:hover{border-style:solid;border-color:var(--edge-strong)}
.profile-nudge .meter{height:6px;margin-top:4px}

/* 5. Strip */
.strip{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,18rem),1fr));gap:16px}
.strip-item{display:flex;align-items:center;gap:12px;padding:12px 14px;background:#fff;border:1.5px solid var(--line);border-radius:14px}
.strip-item:hover{border-color:var(--edge-strong)}
.strip-icon{width:34px;height:34px;flex:0 0 34px;border-radius:10px;display:grid;place-items:center;background:var(--sun-soft);color:var(--ink)}

@media(max-width:900px){
    .dash-head{grid-template-columns:1fr}
    .today-card.has-both{grid-template-columns:1fr}
}
@media(max-width:520px){
    .stats{grid-template-columns:repeat(2,minmax(0,1fr))}
    .update time{display:none}
}
@media(prefers-reduced-motion:reduce){.live-dot{animation:none}}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const share = document.querySelector('[data-share-verse]');
    if (share && navigator.share) {
        share.addEventListener('click', event => {
            event.preventDefault();
            navigator.share({ text: share.dataset.shareText }).catch(() => {});
        });
    }
    const copy = document.querySelector('[data-copy-verse]');
    if (copy && navigator.clipboard) {
        copy.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(copy.dataset.copyText);
                copy.querySelector('span').textContent = 'Copied!';
                setTimeout(() => { copy.querySelector('span').textContent = 'Copy'; }, 1800);
            } catch (_) {}
        });
    } else if (copy) {
        copy.hidden = true;
    }
});
</script>
@endsection
