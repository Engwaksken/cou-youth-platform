@extends('youth.layout')
@section('title', \App\Models\Content::TALENT_AREAS[$area].' | Talent | COU Youth')
@section('youth_content')
<section class="hero">
    <span class="section-kicker">TALENT</span>
    <h1>{{ $area === 'other' ? 'Other' : 'Youth' }} <span class="scribble">{{ $talent['highlight'] }}</span></h1>
    <p>{{ $talent['intro'] }}</p>
    <div class="talent-actions">
        @if($teamAvailable)
            <button type="button" class="btn btn-primary" data-compose data-to="team" data-to-label="Youth ministry team" data-subject="Sharing my talent: {{ \App\Models\Content::TALENT_AREAS[$area] }}"><i class="fas fa-hand-sparkles" aria-hidden="true"></i> Share your talent</button>
        @endif
        @unless($hasTalents)
            <a class="btn btn-light" href="{{ route('youth.profile') }}#profile-interests"><i class="fas fa-plus" aria-hidden="true"></i> Add your gifts to your profile</a>
        @endunless
    </div>
</section>

<nav class="talent-tabs" aria-label="Talent areas">
    @foreach(\App\Models\Content::TALENT_AREAS as $key => $label)
        <a href="{{ route('youth.talent', ['area' => $key]) }}" class="{{ $area === $key ? 'active' : '' }}" @if($area === $key) aria-current="page" @endif><i class="fas {{ \App\Http\Controllers\YouthHubController::TALENTS[$key]['icon'] }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>

<section class="talent-section" aria-labelledby="talent-showcase">
    <h2 id="talent-showcase">Showcase &amp; opportunities</h2>
    @if($items->count())
        <div class="hub-grid">
            @foreach($items as $item)
                <a class="card hub-card" href="{{ route('public.news.show', $item) }}">
                    <span class="hub-thumb">
                        @if($item->featured_image)<img src="{{ asset('storage/'.$item->featured_image) }}" alt="">@else<i class="fas {{ $talent['icon'] }}" aria-hidden="true"></i>@endif
                    </span>
                    <span class="hub-body">
                        <span class="hub-meta"><span>{{ optional($item->published_at ?: $item->created_at)->format('d M Y') }}</span></span>
                        <strong>{{ $item->title }}</strong>
                        <span class="muted">{{ \Illuminate\Support\Str::limit($item->summary ?: strip_tags((string) $item->body), 140) }}</span>
                        <span class="hub-more">Read more <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                    </span>
                </a>
            @endforeach
        </div>
        @if($items->hasPages())<div class="pagination">{{ $items->links() }}</div>@endif
    @else
        <div class="card talent-empty">
            <i class="fas {{ $talent['icon'] }}" aria-hidden="true"></i>
            <div><strong>Nothing posted here yet.</strong><p class="muted">Auditions, competitions, workshops and stories will appear here. Got something to share? Tell the team.</p></div>
        </div>
    @endif
</section>

<section class="talent-section" aria-labelledby="talent-people">
    <h2 id="talent-people">People with these gifts</h2>
    @if($isTeen)
        <p class="muted">Member profiles are shown to members aged 18 and over. You can still share your talent with the team.</p>
    @elseif($members->isNotEmpty())
        <div class="dir-grid">
            @foreach($members as $profile)
                @php
                    $person = $profile->user;
                    $photo = $person->photoUrl();
                    $initials = \Illuminate\Support\Str::of($person->name)->trim()->explode(' ')->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                    $gifts = collect($profile->talents ?? [])->merge($profile->skills ?? [])->filter()->unique()->take(4);
                @endphp
                <article class="card dir-card">
                    <span class="dir-avatar" aria-hidden="true">@if($photo)<img src="{{ $photo }}" alt="">@else{{ $initials }}@endif</span>
                    <h3>{{ $person->name }}</h3>
                    <p class="dir-place">@if($profile->organisationUnit){{ $profile->organisationUnit->name }}@elseif($profile->diocese){{ $profile->diocese->name }}@endif</p>
                    @if($gifts->isNotEmpty())<ul class="dir-tags" aria-label="Gifts">@foreach($gifts as $gift)<li>{{ $gift }}</li>@endforeach</ul>@endif
                    @if($canMessage)
                        <button type="button" class="btn btn-light dir-message" data-compose data-to="member:{{ $person->id }}" data-to-label="{{ $person->name }}"><i class="fas fa-envelope" aria-hidden="true"></i> Message</button>
                    @endif
                </article>
            @endforeach
        </div>
        <p class="muted talent-more">Looking for someone else? <a href="{{ route('youth.directory') }}">Search the Youth Directory</a>.</p>
    @else
        <p class="muted">No listed members have added these gifts yet. Add yours in your profile and turn on "Let other members see my profile" to appear here.</p>
    @endif
</section>

<style>
.talent-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}
.talent-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 24px}
.talent-tabs a{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border-radius:999px;border:1.5px solid var(--line);background:#fff;font-weight:700;color:var(--ink-soft)}
.talent-tabs a i{color:var(--primary)}
.talent-tabs a:hover{border-color:var(--edge-strong);color:var(--ink)}
.talent-tabs a.active{background:var(--ink);border-color:var(--ink);color:#fff}.talent-tabs a.active i{color:var(--sun)}
.talent-section{margin-bottom:32px}.talent-section>h2{font-size:1.2rem;margin:0 0 14px}
.talent-empty{display:flex;gap:16px;align-items:center;max-width:44rem}.talent-empty>i{font-size:1.6rem;color:var(--primary)}.talent-empty p{margin:4px 0 0}
.talent-more a{color:var(--primary);font-weight:700}
.hub-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(17rem,1fr));gap:16px}
.hub-card{display:flex;flex-direction:column;padding:0!important;overflow:hidden;color:var(--ink);transition:transform .15s ease,border-color .15s ease}
.hub-card:hover{transform:translateY(-2px);border-color:var(--edge-strong)}
.hub-thumb{aspect-ratio:16/9;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary);font-size:2rem}
.hub-thumb img{width:100%;height:100%;object-fit:cover}
.hub-body{display:flex;flex-direction:column;gap:6px;padding:16px}
.hub-body strong{font-size:1.05rem;line-height:1.3}.hub-body .muted{font-size:.9rem}
.hub-meta{font-size:.76rem;color:var(--muted);font-weight:650}
.hub-more{margin-top:auto;padding-top:6px;color:var(--primary);font-weight:750;font-size:.88rem}
.dir-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(14rem,1fr));gap:16px}
.dir-card{display:flex;flex-direction:column;align-items:center;text-align:center;padding:22px 18px}
.dir-avatar{width:68px;height:68px;border-radius:50%;display:grid;place-items:center;overflow:hidden;background:var(--sun);border:var(--bw) solid var(--edge);font-family:var(--font-display);font-weight:800;font-size:1.35rem;color:var(--ink)}
.dir-avatar img{width:100%;height:100%;object-fit:cover}
.dir-card h3{font-size:1rem;margin:12px 0 2px}
.dir-place{margin:0;font-size:.84rem;color:var(--muted)}
.dir-tags{list-style:none;display:flex;flex-wrap:wrap;justify-content:center;gap:6px;margin:12px 0 0;padding:0}
.dir-tags li{padding:3px 10px;border-radius:999px;background:var(--primary-soft);font-size:.76rem;font-weight:650}
.dir-message{margin-top:16px;width:100%}
</style>
@endsection
