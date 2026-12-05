@extends(\App\Support\PortalLayout::layout())

@section('title', 'Church Locator')

@section(\App\Support\PortalLayout::section())

@php
    $slides = $slides ?? collect();
    $cards = $cards ?? collect();
@endphp

@if($slides->isNotEmpty())
    <section class="slides-banner" aria-label="Church highlights">
        @foreach($slides as $slide)
            <article class="slide-card">
                @if(!empty($slide->media_path))
                    <img
                        src="{{ asset('storage/' . $slide->media_path) }}"
                        alt="{{ $slide->title ?? 'Highlight' }}"
                    >
                @endif

                <div class="slide-body">
                    @if(!empty($slide->title))
                        <h2>
                            {{ $slide->title }}
                        </h2>
                    @endif

                    @if(!empty($slide->subtitle))
                        <p class="muted">
                            {{ $slide->subtitle }}
                        </p>
                    @endif

                    @if(!empty($slide->link_url))
                        <a
                            class="btn btn-primary"
                            href="{{ $slide->link_url }}"
                        >
                            Learn more
                        </a>
                    @endif
                </div>
            </article>
        @endforeach
    </section>
@endif


<section class="hero church-hero">
    <div>
        <span class="badge">
            <i class="fas fa-church"></i>
            @pageText('churches.hero_kicker')
        </span>

        <h1>@pageText('churches.hero_title') <span class="scribble">@pageText('churches.hero_title_highlight')</span></h1>

        <p>
            @pageText('churches.hero_intro')
        </p>
    </div>
</section>


@include('partials.active-search', ['route' => 'public.churches'])

@php $near = $near ?? null; $unitType = $unitType ?? null; @endphp
@if($unitType === 'fellowship')<p class="near-status" role="status"><i class="fas fa-people-roof" aria-hidden="true"></i> Showing fellowships. <a href="{{ route('public.churches') }}">Show all churches</a></p>@endif
<div class="near-me">
    @if($near)
        @php
            $within = $near['within'] ?? 25;
            $nearest = $items->first()?->distance_km;
            $kmText = fn ($km) => $km < 1 ? 'less than 1 km' : number_format($km, $km < 10 ? 1 : 0).' km';
        @endphp
        <div class="near-result" role="status">
            @if($items->total() === 0)
                <p class="near-status"><i class="fas fa-map-location-dot" aria-hidden="true"></i> No churches have a map location yet, so we can't tell which are near you. Search by name or place instead.</p>
            @elseif(! empty($near['fallback']))
                <p class="near-status"><i class="fas fa-location-crosshairs" aria-hidden="true"></i> No churches within {{ $within }} km of you. These are the nearest, starting {{ $kmText($nearest) }} away.</p>
            @else
                <p class="near-status"><i class="fas fa-location-crosshairs" aria-hidden="true"></i> {{ $items->total() }} {{ \Illuminate\Support\Str::plural('church', $items->total()) }} within {{ $within }} km of you, nearest first.</p>
            @endif
            <nav class="near-distances" aria-label="Distance">
                <span>Within</span>
                @foreach(\App\Http\Controllers\PublicSiteController::NEAR_DISTANCES_KM as $km)
                    <a class="near-chip {{ $km === $within ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['within' => $km, 'page' => null]) }}" @if($km === $within) aria-current="true" @endif>{{ $km }} km</a>
                @endforeach
                <a class="near-clear" href="{{ route('public.churches', array_filter(['type' => $unitType])) }}">Show all churches</a>
            </nav>
            @if(($near['unmapped'] ?? 0) > 0)
                <p class="muted near-note"><i class="fas fa-circle-info" aria-hidden="true"></i> {{ $near['unmapped'] }} {{ \Illuminate\Support\Str::plural('church', $near['unmapped']) }} without a map location {{ $near['unmapped'] === 1 ? 'is' : 'are' }} not included. Search by name to find {{ $near['unmapped'] === 1 ? 'it' : 'them' }}.</p>
            @endif
        </div>
    @else
        <button type="button" class="btn btn-primary" id="near-me-btn"><i class="fas fa-location-crosshairs" aria-hidden="true"></i> Churches near me</button>
        <small class="muted">Uses your location once to sort the list. It isn't saved.</small>
        <p class="muted near-error" id="near-me-error" role="alert" hidden></p>
    @endif
</div>


@if($items->count() > 1)
<div class="church-toolbar" data-church-toolbar hidden>
    <button type="button" class="btn" data-church-toggle="open"><i class="fas fa-angles-down" aria-hidden="true"></i> Expand all</button>
    <button type="button" class="btn" data-church-toggle="close"><i class="fas fa-angles-up" aria-hidden="true"></i> Collapse all</button>
</div>
@endif
<div class="grid church-grid">
    @forelse($items as $church)
        @php
            $churchName = $church->name
                ?: $church->organisationUnit?->name
                ?: 'Church of Uganda';

            $phone = $church->phone
                ?: $church->contact_phone
                ?: $church->organisationUnit?->phone;

            $email = $church->email
                ?: $church->contact_email
                ?: $church->organisationUnit?->email;

            $address = $church->address
                ?: $church->location
                ?: $church->organisationUnit?->address;
        @endphp

        <article class="card church-card">
            @if(!empty($church->image_path))
                <img
                    class="church-card-image"
                    src="{{ asset('storage/' . $church->image_path) }}"
                    alt="{{ $churchName }}"
                >
            @elseif(!empty($church->icon_class))
                <span class="church-icon">
                    <i class="{{ \App\Support\FontAwesome::classes($church->icon_class, 'fa-church') }}"></i>
                </span>
            @else
                <span class="church-icon">
                    <i class="fas fa-church"></i>
                </span>
            @endif

            <h3>
                {{ $churchName }}
            </h3>

            @if(isset($church->distance_km))
                <p class="church-distance"><i class="fas fa-route" aria-hidden="true"></i> About {{ $church->distance_km < 1 ? 'less than 1' : number_format($church->distance_km, $church->distance_km < 10 ? 1 : 0) }} km away</p>
            @endif

            @if(
                !empty($church->organisationUnit?->name)
                && $church->organisationUnit?->name !== $churchName
            )
                <p class="church-unit muted">
                    <i class="fas fa-sitemap"></i>
                    {{ $church->organisationUnit->name }}
                </p>
            @endif

            <p class="church-place">
                <i class="fas fa-location-dot" aria-hidden="true"></i>
                <span>{{ $address ?: 'Address not yet provided' }}</span>
            </p>

            <details class="church-more">
                <summary>
                    <span class="when-closed">Show times and contacts</span>
                    <span class="when-open">Hide details</span>
                    <i class="fas fa-chevron-down" aria-hidden="true"></i>
                </summary>
                <div class="church-details">

                    <p>
                        <i class="fas fa-people-group"></i>

                        <span>
                            {{
                                $church->youth_fellowship_times
                                    ?: 'Youth fellowship times to be confirmed'
                            }}
                        </span>
                    </p>

                    @if(!empty($church->service_times))
                        <p>
                            <i class="fas fa-clock"></i>
                            <span>{{ $church->service_times }}</span>
                        </p>
                    @endif

                    @if(!empty($phone))
                        <p>
                            <i class="fas fa-phone"></i>

                            <a href="tel:{{ preg_replace('/\s+/', '', $phone) }}">
                                {{ $phone }}
                            </a>
                        </p>
                    @endif

                    @if(!empty($email))
                        <p>
                            <i class="fas fa-envelope"></i>

                            {{-- Signed-in members write from the compose page; visitors use their own email app. --}}
                            @auth
                                <a href="{{ route('youth.messages.compose', ['to' => 'church:'.$church->id]) }}">
                                    {{ $email }}
                                </a>
                            @else
                                <a href="mailto:{{ $email }}">
                                    {{ $email }}
                                </a>
                            @endauth
                        </p>
                    @endif
                </div>

                @if(
                    !empty($church->latitude)
                    && !empty($church->longitude)
                )
                    <div class="church-actions">
                        <a
                            class="btn"
                            href="https://www.google.com/maps/search/?api=1&query={{ urlencode($church->latitude . ',' . $church->longitude) }}"
                            target="_blank"
                            rel="noopener"
                        >
                            <i class="fas fa-map-location-dot"></i>
                            View Map
                        </a>
                    </div>
                @endif
            </details>
        </article>
    @empty
        <div class="card empty-state">
            <span class="empty-icon">
                <i class="fas fa-location-dot"></i>
            </span>

            <h3>@pageText('churches.empty_title')</h3>

            <p class="muted">
                @pageText('churches.empty_body')
            </p>
        </div>
    @endforelse
</div>


<div class="pagination">
    {{ $items->links() }}
</div>


@if($cards->isNotEmpty())
    <section class="page-cards-grid" aria-label="Featured">
        <div class="section-head">
            <div>
                <h2>@pageText('churches.cards_title')</h2>
                <p class="muted">
                    @pageText('churches.cards_intro')
                </p>
            </div>
        </div>

        <div class="grid">
            @foreach($cards as $card)
                <article class="card featured-card">
                    @if(!empty($card->image_path))
                        <img
                            class="page-card-img"
                            src="{{ asset('storage/' . $card->image_path) }}"
                            alt="{{ $card->title ?? 'Highlight' }}"
                        >
                    @elseif(!empty($card->icon))
                        <span class="featured-icon">
                            <i class="fas {{ $card->icon }}"></i>
                        </span>
                    @endif

                    @if(!empty($card->title))
                        <h3>{{ $card->title }}</h3>
                    @endif

                    @if(!empty($card->body))
                        <p class="muted">
                            {{ $card->body }}
                        </p>
                    @endif

                    @if(!empty($card->link_url))
                        <p>
                            <a class="btn" href="{{ $card->link_url }}">
                                Learn more
                            </a>
                        </p>
                    @endif
                </article>
            @endforeach
        </div>
    </section>
@endif


<script>
(function () {
    var bar = document.querySelector('[data-church-toolbar]');
    if (!bar) return;
    bar.hidden = false;
    bar.addEventListener('click', function (event) {
        var button = event.target.closest('[data-church-toggle]');
        if (!button) return;
        var open = button.getAttribute('data-church-toggle') === 'open';
        document.querySelectorAll('.church-more').forEach(function (item) { item.open = open; });
    });
})();
</script>
<script>
(function () {
    var btn = document.getElementById('near-me-btn');
    if (!btn) return;
    var err = document.getElementById('near-me-error');
    function fail(message) { err.textContent = message; err.hidden = false; btn.disabled = false; }
    function go(pos) {
        var url = new URL(window.location.href);
        url.searchParams.set('lat', pos.coords.latitude.toFixed(2));
        url.searchParams.set('lng', pos.coords.longitude.toFixed(2));
        url.searchParams.delete('page');
        window.location.assign(url.toString());
    }
    function explain(error) {
        if (error && error.code === 1) {
            fail('Location access is blocked for this site. Allow location for this page in your browser settings, then try again.');
        } else if (error && error.code === 3) {
            fail('Finding your location took too long. Move somewhere with better signal and try again, or search by name.');
        } else {
            fail('We could not get your location. Make sure location is turned on, or search by name instead.');
        }
    }
    btn.addEventListener('click', function () {
        err.hidden = true;
        if (!window.isSecureContext) { fail('Location only works when the site is opened over https://. Search by name instead.'); return; }
        if (!('geolocation' in navigator)) { fail('Your browser cannot share your location. Try searching by name instead.'); return; }
        btn.disabled = true;
        // Try a quick network fix first; if that fails (common indoors on phones), ask for GPS.
        navigator.geolocation.getCurrentPosition(go, function (first) {
            if (first && first.code === 1) { explain(first); return; }
            navigator.geolocation.getCurrentPosition(go, explain, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
        }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 });
    });
})();
</script>

<style>
    .slides-banner {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 30px;
    }

    .slide-card {
        overflow: hidden;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 18px;
    }

    .slide-card img {
        display: block;
        width: 100%;
        height: 170px;
        object-fit: cover;
    }

    .slide-body {
        padding: 18px;
    }

    .slide-body h2 {
        margin: 0 0 6px;
        font-size: 1.2rem;
    }

    .slide-body p {
        margin: 0 0 14px;
    }

    .church-hero {
        padding-bottom: 18px;
    }

    .church-search {
        margin-bottom: 24px;
    }

    .church-card {
        display: flex;
        flex-direction: column;
        min-height: 100%;
    }

    .church-card-image {
        display: block;
        width: 100%;
        height: 190px;
        object-fit: cover;
        border-radius: 14px;
        margin-bottom: 14px;
    }

    .church-icon,
    .featured-icon,
    .empty-icon {
        width: 48px;
        height: 48px;
        display: grid;
        place-items: center;
        border-radius: 13px;
        background: color-mix(
            in srgb,
            var(--primary) 12%,
            #fff 88%
        );
        color: var(--primary);
        font-size: 1.15rem;
        margin-bottom: 14px;
    }

    .church-card h3 {
        margin-bottom: 8px;
    }

    .church-unit {
        margin-top: 0;
    }

    .church-place {
        display: flex;
        align-items: flex-start;
        gap: 9px;
        margin: 4px 0 12px;
        color: var(--muted);
    }

    .church-place i {
        width: 18px;
        margin-top: 4px;
        color: var(--primary);
        text-align: center;
    }

    .church-more {
        margin-top: auto;
        border-top: 1px solid var(--border);
        padding-top: 10px;
    }

    .church-more > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 6px 2px;
        cursor: pointer;
        list-style: none;
        color: var(--primary);
        font-weight: 800;
        border-radius: 8px;
    }

    .church-more > summary::-webkit-details-marker {
        display: none;
    }

    .church-more > summary:focus-visible {
        outline: 3px solid color-mix(in srgb, var(--primary) 35%, transparent);
        outline-offset: 2px;
    }

    .church-more > summary i {
        transition: transform .2s ease;
    }

    .church-more[open] > summary i {
        transform: rotate(180deg);
    }

    .church-more .when-open,
    .church-more[open] .when-closed {
        display: none;
    }

    .church-more[open] .when-open {
        display: inline;
    }

    .church-toolbar {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        margin: 0 0 14px;
    }

    .church-toolbar .btn {
        width: auto;
        min-height: 38px;
        padding: 7px 12px;
        font-size: .875rem;
    }

    .church-toolbar[hidden] {
        display: none;
    }

    .church-details {
        margin-top: 4px;
    }

    .church-details p {
        display: flex;
        align-items: flex-start;
        gap: 9px;
        margin: 10px 0;
        color: var(--muted);
    }

    .church-details i {
        width: 18px;
        margin-top: 4px;
        color: var(--primary);
        text-align: center;
    }

    .church-details a {
        color: inherit;
    }

    .church-details a:hover {
        color: var(--primary);
        text-decoration: underline;
    }

    .church-actions {
        padding: 6px 0 4px;
    }

    .empty-state {
        text-align: center;
        grid-column: 1 / -1;
    }

    .empty-state .empty-icon {
        margin-inline: auto;
    }

    .page-cards-grid {
        margin-top: 38px;
    }

    .section-head {
        margin-bottom: 16px;
    }

    .section-head h2 {
        margin: 0 0 5px;
    }

    .section-head p {
        margin: 0;
    }

    .page-card-img {
        width: 100%;
        height: 180px;
        object-fit: cover;
        border-radius: 14px;
        margin-bottom: 14px;
    }

    @media (max-width: 900px) {
        .slides-banner {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 640px) {
        .slides-banner {
            grid-template-columns: 1fr;
        }

        .church-search {
            display: grid;
            grid-template-columns: 1fr;
        }

        .church-search input,
        .church-search .btn {
            width: 100%;
        }
    }
.near-me{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:0 0 18px}.near-result{width:100%;display:grid;gap:10px}.near-distances{display:flex;gap:6px;align-items:center;flex-wrap:wrap}.near-distances>span{font-weight:700;margin-right:2px}.near-chip{padding:6px 12px;border-radius:999px;border:1px solid var(--border);background:var(--surface,#fff);color:var(--text);font-weight:700;font-size:.88rem}.near-chip:hover{border-color:var(--primary);color:var(--primary)}.near-chip.is-active{background:var(--primary);border-color:var(--primary);color:#fff}.near-clear{margin-left:6px;font-weight:700;color:var(--primary)}.near-note{margin:0;font-size:.88rem}.near-status{margin:0;font-weight:700}.near-error{width:100%;margin:0;color:#991b1b}.church-distance{font-weight:800;color:var(--primary);margin:4px 0}
</style>

@endsection