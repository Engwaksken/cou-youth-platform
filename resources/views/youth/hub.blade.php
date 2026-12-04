@extends('youth.layout')
@section('title', $hub['title'].' '.$hub['highlight'].' | COU Youth')
@section('youth_content')
<section class="hero hub-hero">
    <span class="section-kicker">{{ $hub['kicker'] }}</span>
    <h1>{{ $hub['title'] }} <span class="scribble">{{ $hub['highlight'] }}</span></h1>
    <p>{{ $hub['intro'] }}</p>
    @if($teamAvailable)
        <a class="btn btn-primary" href="{{ route('youth.messages.compose', ['to' => 'team', 'subject' => ($hub['cta']['subject'])]) }}"><i class="fas {{ $hub['cta']['icon'] }}" aria-hidden="true"></i> {{ $hub['cta']['label'] }}</a>
    @endif
</section>

@php($siblings = collect(\App\Http\Controllers\YouthHubController::HUBS)->where('kicker', $hub['kicker']))
@if($siblings->count() > 1)
<nav class="hub-tabs" aria-label="{{ ucfirst(strtolower($hub['kicker'])) }} pages">
    @foreach($siblings as $sibling)
        @php($on = $sibling['route'] === $hub['route'])
        <a href="{{ route($sibling['route']) }}" class="{{ $on ? 'active' : '' }}" @if($on) aria-current="page" @endif><i class="fas {{ $sibling['icon'] }}" aria-hidden="true"></i> {{ ucfirst(trim($sibling['title'] === 'Youth' ? $sibling['highlight'] : $sibling['title'].' '.$sibling['highlight'])) }}</a>
    @endforeach
</nav>
@endif

<form class="hub-search" method="GET" action="{{ route($hub['route']) }}" role="search">
    <label class="sr-only" for="hub-q">Search {{ strtolower($hub['title'].' '.$hub['highlight']) }}</label>
    <input id="hub-q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search {{ strtolower($hub['title'].' '.$hub['highlight']) }}">
    <button class="btn btn-primary" type="submit"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> Search</button>
    @if($search !== '')<a class="btn btn-ghost" href="{{ route($hub['route']) }}">Clear</a>@endif
</form>

@if($items->count())
    <div class="hub-grid">
        @foreach($items as $item)
            <a class="card hub-card" href="{{ route('public.news.show', $item) }}">
                <span class="hub-thumb">
                    @if($item->featured_image)<img src="{{ asset('storage/'.$item->featured_image) }}" alt="">@else<i class="fas {{ $hub['icon'] }}" aria-hidden="true"></i>@endif
                </span>
                <span class="hub-body">
                    <span class="hub-meta">
                        @if($item->is_official)<span class="badge badge-good"><i class="fas fa-circle-check" aria-hidden="true"></i> Official</span>@endif
                        <span>{{ optional($item->published_at ?: $item->created_at)->format('d M Y') }}</span>
                        @if($item->organisationUnit)<span>{{ $item->organisationUnit->name }}</span>@endif
                    </span>
                    <strong>{{ $item->title }}</strong>
                    <span class="muted">{{ \Illuminate\Support\Str::limit($item->summary ?: strip_tags((string) $item->body), 150) }}</span>
                    <span class="hub-more">Read more <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                </span>
            </a>
        @endforeach
    </div>
    @if($items->hasPages())<div class="pagination">{{ $items->links() }}</div>@endif
@else
    <div class="card hub-empty">
        <span class="hub-empty-icon" aria-hidden="true"><i class="fas {{ $hub['icon'] }}"></i></span>
        <h2>{{ $search !== '' ? 'Nothing matches your search' : 'Nothing posted yet' }}</h2>
        <p class="muted">{{ $search !== '' ? 'Try another word, or clear the search.' : $hub['empty'] }}</p>
        @if($teamAvailable && $search === '')
            <a class="btn btn-light" href="{{ route('youth.messages.compose', ['to' => 'team', 'subject' => ($hub['cta']['subject'])]) }}"><i class="fas fa-envelope" aria-hidden="true"></i> Message the team</a>
        @endif
    </div>
@endif

<style>
.hub-hero .btn{margin-top:14px}
.hub-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px}
.hub-tabs a{display:inline-flex;align-items:center;gap:7px;padding:8px 14px;border-radius:999px;border:1.5px solid var(--line);background:#fff;font-weight:700;font-size:.88rem;color:var(--ink-soft)}
.hub-tabs a i{color:var(--primary)}
.hub-tabs a:hover{border-color:var(--edge-strong);color:var(--ink)}
.hub-tabs a.active{background:var(--ink);border-color:var(--ink);color:#fff}
.hub-tabs a.active i{color:var(--sun)}
.hub-search{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 20px}
.hub-search input{flex:1 1 16rem;min-width:0;border:1.5px solid var(--line);border-radius:12px;padding:10px 14px;background:#fff}
.hub-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(17rem,1fr));gap:16px}
.hub-card{display:flex;flex-direction:column;padding:0!important;overflow:hidden;color:var(--ink);transition:transform .15s ease,border-color .15s ease}
.hub-card:hover{transform:translateY(-2px);border-color:var(--edge-strong)}
.hub-thumb{aspect-ratio:16/9;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary);font-size:2rem}
.hub-thumb img{width:100%;height:100%;object-fit:cover}
.hub-body{display:flex;flex-direction:column;gap:6px;padding:16px}
.hub-body strong{font-size:1.05rem;line-height:1.3}
.hub-body .muted{font-size:.9rem}
.hub-meta{display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:.76rem;color:var(--muted);font-weight:650}
.hub-more{margin-top:auto;padding-top:6px;color:var(--primary);font-weight:750;font-size:.88rem}
.hub-empty{text-align:center;padding:36px 22px;max-width:40rem}
.hub-empty h2{margin:12px 0 6px}
.hub-empty-icon{width:56px;height:56px;margin:0 auto;border-radius:16px;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary);font-size:1.4rem}
</style>
@endsection
