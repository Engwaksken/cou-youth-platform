@extends('youth.layout')
@section('title', 'Youth Directory | COU Youth')
@section('youth_content')
<section class="hero">
    <span class="section-kicker">CONNECT</span>
    <h1>Youth <span class="scribble">Directory</span></h1>
    <p>Find other young people across the Church of Uganda by name, church, gifts or the ways they love to serve.</p>
</section>

@if($isTeen)
    <div class="card dir-notice">
        <span class="dir-notice-icon" aria-hidden="true"><i class="fas fa-shield-halved"></i></span>
        <div>
            <h2>The directory is for members aged 18 and over</h2>
            <p class="muted">To keep everyone safe, members under 18 aren't listed and can't browse or message other members. You can still meet people through a life group or your local fellowship.</p>
            <div class="dir-actions">
                <a class="btn btn-primary" href="{{ route('youth.life-groups') }}"><i class="fas fa-people-group" aria-hidden="true"></i> Find a life group</a>
                <a class="btn btn-light" href="{{ route('public.churches', ['type' => 'fellowship']) }}"><i class="fas fa-people-roof" aria-hidden="true"></i> Fellowships</a>
            </div>
        </div>
    </div>
@else
    @unless($isListed)
        <div class="dir-banner" role="status">
            <i class="fas fa-eye-slash" aria-hidden="true"></i>
            <span><strong>You're not listed yet.</strong> Turn on "Let other members see my profile" so others can find you. Your birthday, email and phone are never shown.</span>
            <a class="btn btn-light" href="{{ route('youth.profile') }}#profile-privacy">Privacy settings</a>
        </div>
    @endunless

    <form class="dir-filters" method="GET" action="{{ route('youth.directory') }}" role="search">
        <label class="sr-only" for="dir-q">Search by name, interest or skill</label>
        <input id="dir-q" name="q" value="{{ $filters['q'] }}" maxlength="80" placeholder="Search by name, interest, skill or school">
        <label class="sr-only" for="dir-diocese">Diocese</label>
        <select id="dir-diocese" name="diocese">
            <option value="">All dioceses</option>
            @foreach($dioceses as $diocese)<option value="{{ $diocese->id }}" @selected($filters['diocese'] === (int) $diocese->id)>{{ $diocese->name }}</option>@endforeach
        </select>
        <button class="btn btn-primary" type="submit"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> Search</button>
        @if($filters['q'] !== '' || $filters['diocese'])<a class="btn btn-ghost" href="{{ route('youth.directory') }}">Clear</a>@endif
    </form>

    <p class="dir-count muted">{{ $members->total() }} {{ \Illuminate\Support\Str::plural('member', $members->total()) }} listed</p>

    @if($members->count())
        <div class="dir-grid">
            @foreach($members as $profile)
                @php
                    $person = $profile->user;
                    $photo = $person->photoUrl();
                    $initials = \Illuminate\Support\Str::of($person->name)->trim()->explode(' ')->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                    $tags = collect($profile->ministry_interests ?? [])->merge($profile->talents ?? [])->merge($profile->interests ?? [])->filter()->unique()->take(5);
                @endphp
                <article class="card dir-card">
                    <span class="dir-avatar" aria-hidden="true">@if($photo)<img src="{{ $photo }}" alt="">@else{{ $initials }}@endif</span>
                    <h2>{{ $person->name }}</h2>
                    <p class="dir-place">
                        @if($profile->organisationUnit)<span><i class="fas fa-church" aria-hidden="true"></i> {{ $profile->organisationUnit->name }}</span>@endif
                        @if($profile->diocese)<span><i class="fas fa-location-dot" aria-hidden="true"></i> {{ $profile->diocese->name }}</span>@endif
                    </p>
                    @if($tags->isNotEmpty())
                        <ul class="dir-tags" aria-label="Interests">@foreach($tags as $tag)<li>{{ $tag }}</li>@endforeach</ul>
                    @endif
                    @if($canMessage)
                        <button type="button" class="btn btn-light dir-message" data-compose data-to="member:{{ $person->id }}" data-to-label="{{ $person->name }}"><i class="fas fa-envelope" aria-hidden="true"></i> Message</button>
                    @endif
                </article>
            @endforeach
        </div>
        @if($members->hasPages())<div class="pagination">{{ $members->links() }}</div>@endif
    @else
        <div class="card dir-notice">
            <span class="dir-notice-icon" aria-hidden="true"><i class="fas fa-address-book"></i></span>
            <div>
                <h2>{{ $filters['q'] !== '' || $filters['diocese'] ? 'No members match your search' : 'No one is listed yet' }}</h2>
                <p class="muted">{{ $filters['q'] !== '' || $filters['diocese'] ? 'Try another name or diocese.' : 'Be the first: turn on your profile in privacy settings.' }}</p>
            </div>
        </div>
    @endif

    <p class="dir-safety muted"><i class="fas fa-shield-halved" aria-hidden="true"></i> Messages stay inside the portal; contact details are never shown. If anyone makes you uncomfortable, <a href="{{ route('safeguarding.concerns.create') }}">report a concern</a>.</p>
@endif

<style>
.dir-banner{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 0 18px;padding:14px 16px;border-radius:16px;background:var(--sun-soft,#fff8e1);border:1.5px solid var(--line)}
.dir-banner>i{color:var(--primary)}.dir-banner span{flex:1 1 18rem}
.dir-filters{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:10px}
.dir-filters input{flex:2 1 16rem;min-width:0}.dir-filters select{flex:1 1 12rem;min-width:0}
.dir-filters input,.dir-filters select{border:1.5px solid var(--line);border-radius:12px;padding:10px 14px;background:#fff}
.dir-count{margin:0 0 14px;font-size:.88rem}
.dir-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(15rem,1fr));gap:16px}
.dir-card{display:flex;flex-direction:column;align-items:center;text-align:center;padding:22px 18px}
.dir-avatar{width:76px;height:76px;border-radius:50%;display:grid;place-items:center;overflow:hidden;background:var(--sun);border:var(--bw) solid var(--edge);font-family:var(--font-display);font-weight:800;font-size:1.5rem;color:var(--ink)}
.dir-avatar img{width:100%;height:100%;object-fit:cover}
.dir-card h2{font-size:1.05rem;margin:12px 0 4px}
.dir-place{display:flex;flex-direction:column;gap:3px;margin:0;font-size:.84rem;color:var(--muted)}.dir-place i{color:var(--primary);width:14px}
.dir-tags{list-style:none;display:flex;flex-wrap:wrap;justify-content:center;gap:6px;margin:12px 0 0;padding:0}
.dir-tags li{padding:3px 10px;border-radius:999px;background:var(--primary-soft);color:var(--ink);font-size:.76rem;font-weight:650}
.dir-message{margin-top:auto;width:100%}.dir-card .dir-tags+.dir-message,.dir-card .dir-place+.dir-message{margin-top:16px}
.dir-notice{display:flex;gap:18px;align-items:flex-start;max-width:46rem;padding:24px}
.dir-notice h2{margin:0 0 6px;font-size:1.15rem}
.dir-notice-icon{width:52px;height:52px;min-width:52px;border-radius:14px;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary);font-size:1.3rem}
.dir-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}
.dir-safety{margin-top:22px;font-size:.86rem}.dir-safety i{color:var(--primary)}.dir-safety a{color:var(--primary);font-weight:700}
@media(max-width:640px){.dir-notice{flex-direction:column}}
</style>
@endsection
