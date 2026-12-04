@extends('public.layout')

@section('content')
@php
    $slides = $slides ?? collect();
    $cards = $cards ?? collect();
    // The admin's Daily Bible Verse: hidden when it is off or not shown on the website.
    $verse = $dailyVerse ?? null;
    $nextEvent = $upcomingEvents->first();
    $dailyDevotion = $latestNews->firstWhere('type', 'devotion');
@endphp

<section class="home-hero">
    <div class="hero-copy">
        <span class="hello">@pageText('home.hero_kicker')</span>
        <h1>@pageText('home.hero_title') <span class="scribble">@pageText('home.hero_title_highlight')</span></h1>
        <p>@pageText('home.hero_intro')</p>
        <div class="hero-actions">
            @guest
                <a class="btn btn-sun btn-lg" href="{{ route('register') }}">@pageText('home.hero_guest_primary') <i class="fas fa-arrow-right"></i></a>
                <a class="btn btn-ghost btn-lg" href="{{ route('login') }}">@pageText('home.hero_guest_secondary')</a>
            @else
                <a class="btn btn-sun btn-lg" href="{{ route('youth.dashboard') }}">@pageText('home.hero_member_primary') <i class="fas fa-arrow-right"></i></a>
                <a class="btn btn-ghost btn-lg" href="{{ route('public.courses') }}">@pageText('home.hero_member_secondary')</a>
            @endguest
        </div>
        <p class="proof">
            <span><b>{{ number_format($stats['events'] ?? 0) }}</b> events</span>
            <span><b>{{ number_format($stats['courses'] ?? 0) }}</b> courses</span>
            <span><b>{{ number_format($stats['church_locations'] ?? 0) }}</b> churches</span>
        </p>
        @php($homeAppLinks = app(\App\Services\Branding\BrandingService::class)->appLinks())
        @if($homeAppLinks['play_store'] || $homeAppLinks['app_store'])
            <div class="hero-apps">
                <small>Get the app</small>
                <x-app-store-badges :links="$homeAppLinks" />
            </div>
        @endif
    </div>

    <div class="collage">
        @if($verse)
            <figure class="sticker s-verse" aria-label="Verse of the day">
                <span class="tag">Today's word</span>
                <blockquote>{{ \Illuminate\Support\Str::limit($verse['text'], 180) }}</blockquote>
                <cite>{{ $verse['ref'] }} <small>{{ $verse['translation_code'] }}</small></cite>
            </figure>
        @endif
        @if($nextEvent)
            <div class="sticker s-event" aria-hidden="true">
                <span class="date-tile"><b>{{ optional($nextEvent->starts_at)->format('j') }}</b><small>{{ optional($nextEvent->starts_at)->format('M') }}</small></span>
                <span><small>Next up</small><strong>{{ \Illuminate\Support\Str::limit($nextEvent->title, 34) }}</strong></span>
            </div>
        @else
            <div class="sticker s-event" aria-hidden="true">
                <span class="date-tile"><b><i class="fas fa-people-group"></i></b></span>
                <span><small>This week</small><strong>Life groups near you</strong></span>
            </div>
        @endif
        <div class="sticker s-streak" aria-hidden="true"><i class="fas fa-fire"></i> 7-day streak</div>
        <div class="sticker s-badge" aria-hidden="true"><i class="fas fa-award"></i></div>
    </div>
</section>

@if($dailyDevotion)
<section class="home-devotion" aria-labelledby="home-devotion-title">
    <div class="home-devotion-icon"><i class="fas fa-book-bible" aria-hidden="true"></i></div>
    <div><span>Take a moment with God</span><h2 id="home-devotion-title">{{ $dailyDevotion->title }}</h2><p>{{ $dailyDevotion->summary ?: \Illuminate\Support\Str::limit(strip_tags($dailyDevotion->body ?? ''), 180) }}</p></div>
    <a class="btn" href="{{ !empty($dailyDevotion->slug) ? route('public.news.show', $dailyDevotion->slug) : route('public.news') }}">Read devotion <i class="fas fa-arrow-right"></i></a>
</section>
@endif

@if($slides->isNotEmpty())
<section class="slides-banner" aria-label="Featured highlights">
    @foreach($slides as $slide)
        <article class="slide-card card">
            @if(!empty($slide->media_path))
                <img src="{{ asset('storage/' . $slide->media_path) }}" alt="{{ $slide->title ?? 'Highlight' }}">
            @endif
            <div class="slide-body">
                @if(!empty($slide->title))<h2>{{ $slide->title }}</h2>@endif
                @if(!empty($slide->subtitle))<p class="muted">{{ $slide->subtitle }}</p>@endif
                @if(!empty($slide->link_url))
                    <a class="btn" href="{{ $slide->link_url }}">Find out more <i class="fas fa-arrow-right"></i></a>
                @endif
            </div>
        </article>
    @endforeach
</section>
@endif

<section class="home-section">
    <div class="section-head"><h2>@pageText('home.paths_title')</h2></div>
    <div class="paths">
        <a class="path p-sun" href="{{ route('public.events') }}">
            <span class="path-icon"><i class="fas fa-ticket"></i></span>
            <h3>@pageText('home.path_events_title')</h3>
            <p>@pageText('home.path_events_body')</p>
            <span class="path-go">@pageText('home.path_events_link') <i class="fas fa-arrow-right"></i></span>
        </a>
        <a class="path p-leaf" href="{{ route('public.courses') }}">
            <span class="path-icon"><i class="fas fa-book-open"></i></span>
            <h3>@pageText('home.path_courses_title')</h3>
            <p>@pageText('home.path_courses_body')</p>
            <span class="path-go">@pageText('home.path_courses_link') <i class="fas fa-arrow-right"></i></span>
        </a>
        <a class="path p-coral" href="{{ route('public.churches') }}">
            <span class="path-icon"><i class="fas fa-location-dot"></i></span>
            <h3>@pageText('home.path_churches_title')</h3>
            <p>@pageText('home.path_churches_body')</p>
            <span class="path-go">@pageText('home.path_churches_link') <i class="fas fa-arrow-right"></i></span>
        </a>
        <a class="path p-sky" href="{{ route('public.prayer') }}">
            <span class="path-icon"><i class="fas fa-hands-praying"></i></span>
            <h3>Prayer &amp; support</h3>
            <p>Share a prayer request or find pastoral support in a safe space.</p>
            <span class="path-go">Find support <i class="fas fa-arrow-right"></i></span>
        </a>
    </div>
</section>

@if($annualTheme)
<section class="annual-theme" aria-labelledby="annual-theme-title">
    @if(!empty($annualTheme->image_path))
        <div class="annual-theme-media"><img src="{{ asset('storage/' . $annualTheme->image_path) }}" alt=""></div>
    @endif
    <div class="annual-theme-copy">
        <span class="theme-year">Our {{ $annualTheme->year }} theme</span>
        <h2 id="annual-theme-title">{{ $annualTheme->theme }}</h2>
        @if(!empty($annualTheme->scripture_reference))<p class="theme-scripture"><i class="fas fa-book-bible"></i> {{ $annualTheme->scripture_reference }}</p>@endif
        @if(!empty($annualTheme->description))<p class="theme-desc">{{ $annualTheme->description }}</p>@endif
    </div>
</section>
@endif

@if($upcomingEvents->isNotEmpty())
<section class="home-section">
    <div class="section-head"><div><h2>@pageText('home.events_title')</h2><p class="muted">@pageText('home.events_intro')</p></div><a class="btn" href="{{ route('public.events') }}">All events</a></div>
    <div class="event-list">
        @foreach($upcomingEvents->take(4) as $event)
            <a class="card event-row" href="{{ route('public.events.show', $event) }}">
                <span class="date-tile"><b>{{ optional($event->starts_at)->format('j') }}</b><small>{{ optional($event->starts_at)->format('M') }}</small></span>
                <span class="event-copy">
                    <strong>{{ $event->title }}</strong>
                    <small>{{ optional($event->starts_at)->format('l, g:i A') ?: 'Date to be confirmed' }}, {{ $event->venue ?: 'Venue to be confirmed' }}</small>
                </span>
                <i class="fas fa-arrow-right" aria-hidden="true"></i>
            </a>
        @endforeach
    </div>
</section>
@endif

@if($latestNews->isNotEmpty())
<section class="home-section">
    <div class="section-head"><div><h2>@pageText('home.news_title')</h2><p class="muted">@pageText('home.news_intro')</p></div><a class="btn" href="{{ route('public.news') }}">Read more</a></div>
    <div class="grid">
        @foreach($latestNews->take(3) as $item)
            <article class="card story-card">
                <span class="badge badge-sun">{{ ucwords(str_replace('_', ' ', $item->type ?? 'story')) }}</span>
                <h3>@if(!empty($item->slug))<a href="{{ route('public.news.show', $item->slug) }}" style="color:inherit">{{ $item->title }}</a>@else{{ $item->title }}@endif</h3>
                <p class="muted">{{ $item->summary ?: \Illuminate\Support\Str::limit(strip_tags($item->body ?? ''), 130) }}</p>
            </article>
        @endforeach
    </div>
</section>
@endif

@if($cards->isNotEmpty())
<section class="home-section page-cards-grid" aria-label="Highlights">
    <div class="section-head"><h2>@pageText('home.cards_title')</h2></div>
    <div class="grid">
        @foreach($cards as $card)
            <article class="card highlight-card">
                @if(!empty($card->image_path))
                    <img class="page-card-img" src="{{ asset('storage/' . $card->image_path) }}" alt="{{ $card->title ?? 'Highlight' }}">
                @elseif(!empty($card->icon))
                    <span class="highlight-icon"><i class="fas {{ $card->icon }}"></i></span>
                @endif
                @if(!empty($card->title))<h3>{{ $card->title }}</h3>@endif
                @if(!empty($card->body))<p class="muted">{{ $card->body }}</p>@endif
                @if(!empty($card->link_url))<a class="btn" href="{{ $card->link_url }}">Find out more</a>@endif
            </article>
        @endforeach
    </div>
</section>
@endif

<section class="home-section">
    <div class="join-band">
        <div>
            <h2>@pageText('home.join_title')</h2>
            <p>@pageText('home.join_body')</p>
        </div>
        @guest
            <a class="btn btn-lg join-btn" href="{{ route('register') }}">@pageText('home.join_guest_button') <i class="fas fa-arrow-right"></i></a>
        @else
            <a class="btn btn-lg join-btn" href="{{ route('youth.dashboard') }}">@pageText('home.join_member_button') <i class="fas fa-arrow-right"></i></a>
        @endguest
    </div>
</section>

<style>
body .btn.btn-lg{min-height:46px;padding:10px 20px;font-size:.98rem}
.home-hero{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);gap:32px;align-items:center;padding:16px 0 10px}
.hello{display:inline-flex;align-items:center;gap:8px;font-weight:700;color:var(--ink-soft)}
.hero-copy h1{font-size:clamp(2.1rem,5vw,3.4rem);line-height:1.02;letter-spacing:-.04em;margin:10px 0 14px;font-weight:800}
.hero-copy>p{font-size:1.05rem;color:var(--ink-soft);max-width:34rem;margin:0}
.hero-apps{margin-top:20px}.hero-apps small{display:block;font-weight:700;color:var(--ink-soft);margin-bottom:8px}
.hero-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:26px}
.proof{display:flex;gap:8px 22px;flex-wrap:wrap;margin:26px 0 0;color:var(--muted);font-weight:600}
.proof b{font-family:var(--font-display);font-size:1.25rem;color:var(--ink);margin-right:3px}
.home-devotion{display:flex;align-items:center;gap:16px;margin-top:28px;padding:18px 22px;border:var(--bw) solid var(--edge);border-radius:var(--r-card);background:var(--leaf-soft)}
.home-devotion-icon{width:46px;height:46px;flex:0 0 46px;display:grid;place-items:center;border-radius:14px;background:#fff;color:var(--primary);font-size:1.2rem}
.home-devotion>div:nth-child(2){flex:1;min-width:0}.home-devotion span{font-weight:800;color:var(--primary);font-size:.8rem}.home-devotion h2{margin:2px 0;font-size:1.08rem}.home-devotion p{margin:0;color:var(--ink-soft)}

.collage{position:relative;min-height:340px}
.sticker{position:absolute;background:#fff;border:var(--bw) solid var(--edge);border-radius:22px;box-shadow:var(--pop)}
.s-verse{margin:0;top:6%;left:4%;right:10%;padding:18px;background:var(--primary);color:#fff;transform:rotate(calc(-3deg * var(--tilt)))}
.s-verse .tag{display:inline-block;padding:2px 10px;border-radius:6px;background:var(--sun);color:var(--ink);font-weight:800;font-size:.85rem}
.s-verse blockquote{font-family:var(--font-display);font-size:1.08rem;line-height:1.3;font-weight:600;margin:12px 0 8px;color:#fff}
.s-verse cite{font-style:normal;font-weight:800;color:var(--sun)}.s-verse cite small{opacity:.85;font-weight:600;margin-left:4px}
.s-event{bottom:12%;right:0;display:flex;align-items:center;gap:12px;padding:12px 18px 12px 12px;transform:rotate(calc(2.5deg * var(--tilt)));max-width:80%}
.s-event small{display:block;color:var(--muted);font-weight:700}
.s-event strong{display:block;font-size:1.02rem;line-height:1.2}
.s-streak{bottom:2%;left:2%;padding:10px 18px;background:var(--coral);color:#fff;font-weight:800;font-size:1.05rem;transform:rotate(calc(-6deg * var(--tilt)))}
.s-badge{top:0;right:2%;width:52px;height:52px;border-radius:50%;display:grid;place-items:center;background:var(--sun);font-size:1.6rem;color:var(--ink);transform:rotate(calc(12deg * var(--tilt)))}
@media(prefers-reduced-motion:no-preference){
    .sticker{animation:drop .6s cubic-bezier(.22,1.4,.36,1) both}
    .s-event{animation-delay:.12s}.s-streak{animation-delay:.24s}.s-badge{animation-delay:.36s}
    @keyframes drop{from{opacity:0;translate:0 -18px}to{opacity:1;translate:0 0}}
}

.slides-banner{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;margin:34px 0 0}
.slide-card{overflow:hidden;padding:0}
.slide-card img{width:100%;height:170px;object-fit:cover;display:block;border-radius:0}
.slide-body{padding:18px}
.slide-body h2{margin:0 0 6px;font-size:1.3rem}
.slide-body p{margin:0 0 14px}

.home-section{margin-top:40px}
.paths{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.path{display:flex;flex-direction:column;gap:4px;padding:18px;border-radius:var(--r-card);border:var(--bw) solid var(--edge);transition:transform .18s ease,box-shadow .18s ease}
.path:hover{transform:translate(-3px,-3px);box-shadow:var(--pop)}
.path h3{font-size:1.2rem;margin:8px 0 2px;letter-spacing:-.03em}
.path p{margin:0 0 12px;color:var(--ink-soft)}
.path-icon{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;background:#fff;border:var(--bw) solid var(--edge);font-size:1.25rem;color:var(--ink)}
.path-go{margin-top:auto;font-weight:800}
.p-sun{background:var(--sun-soft)}.p-leaf{background:var(--leaf-soft)}.p-coral{background:var(--coral-soft)}
.p-sky{background:var(--sky-soft)}

.annual-theme{display:grid;grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr);margin-top:40px;border-radius:var(--r-card);overflow:hidden;background:var(--ink);color:#fff}
.annual-theme:not(:has(.annual-theme-media)){grid-template-columns:1fr}
.annual-theme-media img{width:100%;height:100%;min-height:200px;object-fit:cover;display:block}
.annual-theme-copy{padding:clamp(18px,3vw,30px);align-self:center}
.theme-year{display:inline-block;padding:4px 12px;border-radius:999px;background:var(--sun);color:var(--ink);font-weight:800}
.annual-theme-copy h2{color:#fff;font-size:clamp(1.4rem,3vw,2rem);line-height:1.08;letter-spacing:-.03em;margin:16px 0 10px}
.theme-scripture{font-weight:800;color:var(--sun)}
.theme-desc{color:rgba(255,255,255,.8);max-width:38rem}

.event-list{display:grid;gap:10px}
.event-row{display:flex;align-items:center;gap:16px;padding:12px 18px 12px 12px}
.event-copy{flex:1;min-width:0}
.event-copy strong,.event-copy small{display:block}
.event-copy strong{font-size:1.08rem}
.event-copy small{color:var(--muted);margin-top:2px}
.event-row>i{color:var(--muted)}
.story-card{display:flex;flex-direction:column;align-items:flex-start;gap:4px}
.story-card h3{margin:8px 0 4px}
.highlight-icon{width:48px;height:48px;border-radius:14px;display:grid;place-items:center;background:var(--sun-soft);color:var(--ink);font-size:1.2rem;margin-bottom:12px}
.page-card-img{width:100%;height:180px;object-fit:cover;border-radius:14px;margin-bottom:14px}

.join-band{display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;padding:clamp(20px,3.5vw,32px);border-radius:22px;background:var(--sun);border:var(--bw) solid var(--edge);box-shadow:var(--pop)}
.join-band h2{font-size:clamp(1.4rem,3vw,1.9rem);letter-spacing:-.035em;margin:0 0 8px}
.join-band p{margin:0;max-width:36rem;color:var(--ink);font-size:1.05rem}
body .btn.join-btn{background:var(--ink);border-color:var(--edge-strong);color:#fff}
body .btn.join-btn:hover{background:#000;color:#fff}

@media(max-width:900px){
    .home-hero{grid-template-columns:1fr;gap:10px}
    .collage{min-height:360px;max-width:520px}
    .paths,.slides-banner{grid-template-columns:1fr}
    .annual-theme{grid-template-columns:1fr}.annual-theme-media img{max-height:260px;min-height:0}
}
@media(max-width:640px){
    .home-devotion{align-items:flex-start;flex-wrap:wrap}.home-devotion .btn{margin-left:62px}
    .collage{min-height:330px}
    .s-verse{left:0;right:4%;padding:18px}.s-verse blockquote{font-size:1.1rem}
    .hero-actions .btn{flex:1 1 100%}
    .join-band .btn{width:100%}
}
</style>
@endsection
