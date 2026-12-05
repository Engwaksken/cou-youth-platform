@extends(\App\Support\PortalLayout::layout())

@section('title', 'News & Resources')

@section(\App\Support\PortalLayout::section())

@php
    $slides = $slides ?? collect();
    $cards = $cards ?? collect();
@endphp

@if($slides->isNotEmpty())
    <section class="slides-banner" aria-label="News highlights">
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
                        <h2 style="margin:0 0 6px">
                            {{ $slide->title }}
                        </h2>
                    @endif

                    @if(!empty($slide->subtitle))
                        <p class="muted" style="margin:0">
                            {{ $slide->subtitle }}
                        </p>
                    @endif

                    @if(!empty($slide->link_url))
                        <p style="margin:10px 0 0">
                            <a class="btn btn-primary" href="{{ $slide->link_url }}">
                                Learn more
                            </a>
                        </p>
                    @endif
                </div>
            </article>
        @endforeach
    </section>
@endif


<section class="hero">
    <h1>@pageText('news.hero_title') <span class="scribble">@pageText('news.hero_title_highlight')</span></h1>
    <p>
        @pageText('news.hero_intro')
    </p>
</section>


@include('partials.active-search', ['route' => 'public.news'])

@php $type = $type ?? ''; $typeOptions = $typeOptions ?? []; $searchQuery = request()->filled('q') ? ['q' => trim((string) request('q'))] : []; @endphp
@if(count($typeOptions) > 1)
<nav class="type-filters" aria-label="Filter by type">
    <a class="filter-chip {{ $type === '' ? 'is-active' : '' }}" href="{{ route('public.news', $searchQuery) }}" @if($type === '') aria-current="page" @endif>All</a>
    @foreach($typeOptions as $value => $label)
        <a class="filter-chip {{ $type === $value ? 'is-active' : '' }}" href="{{ route('public.news', $searchQuery + ['type' => $value]) }}" @if($type === $value) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@endif


<div class="grid">
    @forelse($items as $item)
        <article class="card">
            @if($item->featured_image || $item->video_path || $item->embed_url)
                <a class="news-media" href="{{ route('public.news.show', $item) }}" tabindex="-1" aria-hidden="true">
                    @if($item->featured_image)<img src="{{ $item->image_url }}" alt="" loading="lazy">@else<span class="news-media-fallback"><i class="fas fa-film"></i></span>@endif
                    @if($item->video_path || $item->embed_url)<span class="news-play"><i class="fas fa-play"></i></span>@endif
                </a>
            @endif
            <div class="news-badges">
                <span class="badge">
                    {{ ucwords(str_replace('_', ' ', $item->type ?? 'update')) }}
                </span>

                @if($item->is_official)
                    <span class="badge badge-official" title="Published by authorised Church of Uganda staff as an official communication">
                        <i class="fas fa-circle-check" aria-hidden="true"></i> Official Church communication
                    </span>
                @else
                    <span class="badge badge-unofficial" title="Ministry content that is not an official Church statement">
                        Not an official statement
                    </span>
                @endif
            </div>

            <h3 style="margin-top:12px">
                <a class="news-title-link" href="{{ route('public.news.show', $item) }}">{{ $item->title }}</a>
            </h3>

            <p class="muted">
                {{
                    $item->summary
                        ?: \Illuminate\Support\Str::limit(
                            strip_tags($item->body ?? ''),
                            160
                        )
                }}
            </p>

            <a class="news-read-more" href="{{ route('public.news.show', $item) }}" aria-label="Read {{ $item->title }}">Read more <i class="fas fa-arrow-right" aria-hidden="true"></i></a>

            <small class="muted">
                {{
                    optional(
                        $item->published_at ?: $item->created_at
                    )->format('d M Y')
                }}
            </small>
        </article>
    @empty
        <div class="card">
            @pageText('news.empty')
        </div>
    @endforelse
</div>


<div class="pagination">
    {{ $items->links() }}
</div>


@if($cards->isNotEmpty())
    <section class="page-cards-grid" aria-label="Featured">
        <div class="grid">
            @foreach($cards as $card)
                <article class="card">
                    @if(!empty($card->image_path))
                        <img
                            class="page-card-img"
                            src="{{ asset('storage/' . $card->image_path) }}"
                            alt="{{ $card->title ?? 'Highlight' }}"
                        >
                    @elseif(!empty($card->icon))
                        <p>
                            <i class="fas {{ $card->icon }}"></i>
                        </p>
                    @endif

                    @if(!empty($card->title))
                        <h3>
                            {{ $card->title }}
                        </h3>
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
        height: 210px;
        object-fit: cover;
    }

    .slide-body {
        padding: 18px;
    }

    .type-filters {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin: 0 0 18px;
    }

    .filter-chip {
        display: inline-flex;
        align-items: center;
        padding: 8px 14px;
        border-radius: 999px;
        border: 1px solid var(--border);
        background: var(--surface);
        color: var(--text);
        font-weight: 800;
        font-size: .9rem;
    }

    .filter-chip:hover {
        border-color: var(--primary);
        color: var(--primary);
    }

    .filter-chip.is-active {
        background: var(--primary);
        border-color: var(--primary);
        color: #fff;
    }

    .news-title-link {
        color: inherit;
    }

    .news-media {
        position: relative;
        display: block;
        margin: -4px -4px 14px;
        border-radius: 14px;
        overflow: hidden;
        aspect-ratio: 16 / 9;
        background: #101828;
    }

    .news-media img {
        display: block;
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .news-media-fallback {
        display: grid;
        place-items: center;
        height: 100%;
        color: #fff;
        font-size: 2rem;
        opacity: .6;
    }

    .news-play {
        position: absolute;
        inset: 0;
        margin: auto;
        width: 54px;
        height: 54px;
        display: grid;
        place-items: center;
        border-radius: 50%;
        background: rgba(0, 0, 0, .6);
        color: #fff;
    }

    .news-title-link:hover {
        color: var(--primary);
    }

    .news-read-more {
        display: inline-block;
        color: var(--primary);
        font-weight: 800;
        margin: 4px 12px 0 0;
    }

    .news-badges {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
    }

    .badge-official {
        background: #dcfce7;
        color: #166534;
    }

    .badge-unofficial {
        background: #f2f4f7;
        color: #475467;
    }

    .page-cards-grid {
        margin-top: 36px;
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
    }
</style>

@endsection