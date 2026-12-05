@extends(\App\Support\PortalLayout::layout())
@section('title', $content->title)
@section(\App\Support\PortalLayout::section())
<nav class="detail-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('public.news', ['type' => $content->type]) }}"><i class="fas fa-arrow-left"></i> Back to {{ $typeLabel }}</a></nav>

<article class="content-detail">
    @if(!empty($content->featured_image))
        <img class="content-hero-image" src="{{ $content->image_url }}" alt="">
    @endif

    <header class="content-heading">
        <div class="content-badges">
            <span class="badge">{{ $typeLabel }}</span>
            @if($content->is_official)
                <span class="badge badge-official" title="Published by authorised Church of Uganda staff as an official communication"><i class="fas fa-circle-check" aria-hidden="true"></i> Official Church communication</span>
            @else
                <span class="badge badge-unofficial" title="Ministry content that is not an official Church statement">Not an official statement</span>
            @endif
        </div>
        <h1>{{ $content->title }}</h1>
        <p class="muted content-meta">
            {{ optional($content->published_at ?: $content->created_at)->format('d M Y') }}
            @if($content->organisationUnit) &middot; {{ $content->organisationUnit->name }}@endif
        </p>
        @if(!empty($content->summary))<p class="content-lead">{{ $content->summary }}</p>@endif
    </header>

    @if($content->video_path)
        <video class="content-video" src="{{ $content->video_url }}" controls preload="metadata" playsinline @if($content->featured_image) poster="{{ $content->image_url }}" @endif></video>
    @endif
    @if($content->embed_url)
        <div class="content-embed"><iframe src="{{ $content->embed_url }}" title="{{ $content->title }} video" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
    @endif

    @if(filled($content->body))
        <div class="card content-body prose">{!! nl2br(e($content->body)) !!}</div>
    @endif

    @php $externalUrl = $content->embed_url ? null : $externalUrl; @endphp
    @if($externalUrl || !empty($content->file_path))
        <div class="content-links">
            @if(!empty($content->file_path))<a class="btn" href="{{ asset('storage/'.$content->file_path) }}" download><i class="fas fa-download"></i> Download attachment</a>@endif
            @if($externalUrl)<a class="btn btn-primary" href="{{ $externalUrl }}" target="_blank" rel="noopener noreferrer"><i class="fas fa-arrow-up-right-from-square"></i> Open link</a>@endif
        </div>
    @endif
</article>

@if($related->isNotEmpty())
<section class="related-section">
    <h2>More {{ strtolower($typeLabel) }}</h2>
    <div class="grid">
        @foreach($related as $item)
            <a class="card related-card" href="{{ route('public.news.show', $item) }}">
                <h3>{{ $item->title }}</h3>
                <p class="muted">{{ $item->summary ?: \Illuminate\Support\Str::limit(strip_tags((string) $item->body), 110) }}</p>
                <span class="detail-link">Read more <i class="fas fa-arrow-right"></i></span>
            </a>
        @endforeach
    </div>
</section>
@endif

<style>
.detail-breadcrumb{margin-bottom:20px}.detail-breadcrumb a{display:inline-flex;gap:8px;align-items:center;color:var(--primary);font-weight:800}
.content-detail{max-width:820px;margin:0 auto}.content-hero-image{width:100%;max-height:420px;object-fit:cover;border-radius:10px;display:block;margin-bottom:20px}
.content-heading h1{font-size:clamp(1.6rem,3.6vw,2.3rem);line-height:1.15;margin:10px 0 6px}.content-meta{margin:0 0 10px}.content-lead{font-size:1.1rem;color:var(--muted)}
.content-badges{display:flex;gap:6px;flex-wrap:wrap}.badge-official{background:#dcfce7;color:#166534}.badge-unofficial{background:#f2f4f7;color:#475467}
.content-video{display:block;width:100%;max-height:480px;border-radius:10px;background:#000;margin-top:16px}.content-embed{position:relative;aspect-ratio:16/9;margin-top:16px;border-radius:10px;overflow:hidden;background:#000}.content-embed iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.content-body{line-height:1.75;margin-top:16px;overflow-wrap:anywhere}.content-links{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}
.related-section{margin-top:36px}.related-card{display:block;color:inherit}.detail-link{color:var(--primary);font-weight:800}
</style>
@endsection
