@extends('youth.layout')
@section('title', 'Podcasts | COU Youth')
@section('youth_content')
<section class="hero">
    <span class="section-kicker">MEDIA</span>
    <h1>Pod<span class="scribble">casts</span></h1>
    <p>Conversations on faith, life, relationships and leadership. Listen here or on the go.</p>
</section>

<form class="hub-search" method="GET" action="{{ route('youth.podcasts') }}" role="search">
    <label class="sr-only" for="podcast-q">Search episodes</label>
    <input id="podcast-q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search episodes">
    <button class="btn btn-primary" type="submit"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> Search</button>
    @if($search !== '')<a class="btn btn-ghost" href="{{ route('youth.podcasts') }}">Clear</a>@endif
</form>

@if($episodes->count())
    <div class="episode-list">
        @foreach($episodes as $episode)
            @php($src = asset('storage/'.$episode->path))
            <article class="card episode">
                <span class="episode-art" aria-hidden="true"><i class="fas {{ $episode->type === 'video' ? 'fa-video' : 'fa-podcast' }}"></i></span>
                <div class="episode-body">
                    <span class="episode-meta">{{ $episode->created_at?->format('d M Y') }} · {{ $episode->type === 'video' ? 'Video' : 'Audio' }}</span>
                    <h2>{{ $episode->title }}</h2>
                    @if($episode->description)<p class="muted">{{ \Illuminate\Support\Str::limit($episode->description, 220) }}</p>@endif
                    @if($episode->type === 'audio')
                        <audio controls preload="none" src="{{ $src }}">Your browser can't play this episode. <a href="{{ $src }}">Download it</a>.</audio>
                    @else
                        <video controls preload="none" src="{{ $src }}"></video>
                    @endif
                </div>
                <a class="btn btn-ghost episode-dl" href="{{ $src }}" download aria-label="Download {{ $episode->title }}"><i class="fas fa-download" aria-hidden="true"></i></a>
            </article>
        @endforeach
    </div>
    @if($episodes->hasPages())<div class="pagination">{{ $episodes->links() }}</div>@endif
@else
    <div class="card hub-empty">
        <span class="hub-empty-icon" aria-hidden="true"><i class="fas fa-podcast"></i></span>
        <h2>{{ $search !== '' ? 'No episodes match your search' : 'No episodes yet' }}</h2>
        <p class="muted">{{ $search !== '' ? 'Try another word, or clear the search.' : 'The first episodes are on their way. In the meantime, catch up on talks and worship.' }}</p>
        <a class="btn btn-light" href="{{ route('youth.media', ['type' => 'audio']) }}"><i class="fas fa-headphones" aria-hidden="true"></i> Browse audio</a>
    </div>
@endif

<style>
.hub-search{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 20px}
.hub-search input{flex:1 1 16rem;min-width:0;border:1.5px solid var(--line);border-radius:12px;padding:10px 14px;background:#fff}
.episode-list{display:grid;gap:14px;max-width:56rem}
.episode{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:16px;align-items:start}
.episode-art{width:72px;height:72px;border-radius:16px;display:grid;place-items:center;background:linear-gradient(135deg,var(--primary),var(--secondary));color:#fff;font-size:1.6rem}
.episode-body h2{margin:2px 0 4px;font-size:1.1rem}
.episode-body p{margin:0 0 10px}
.episode-meta{font-size:.76rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}
.episode audio,.episode video{width:100%;margin-top:6px;border-radius:10px}
.hub-empty{text-align:center;padding:36px 22px;max-width:40rem}
.hub-empty h2{margin:12px 0 6px}
.hub-empty-icon{width:56px;height:56px;margin:0 auto;border-radius:16px;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary);font-size:1.4rem}
@media(max-width:600px){.episode{grid-template-columns:auto minmax(0,1fr)}.episode-art{width:52px;height:52px;font-size:1.2rem}.episode-dl{display:none}}
</style>
@endsection
