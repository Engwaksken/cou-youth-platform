{{--
    One content post as a card: picture (or video still), type, title, summary, date.
    The whole card opens the post. Pass $item (App\Models\Content); optional $excerpt (chars).
    Styles live in partials/content-card-styles, included once per page.
--}}
@php
    $thumb = $item->thumbnailUrl();
    $hasVideo = $item->hasVideo();
    $excerpt = $excerpt ?? 130;
    $summary = $item->summary ?: \Illuminate\Support\Str::limit(strip_tags((string) $item->body), $excerpt);
    $date = $item->published_at ?: $item->created_at;
@endphp
<article class="cc-card">
    <div class="cc-media {{ $thumb || $item->video_path ? '' : 'is-empty' }}">
        @if($thumb)
            <img src="{{ $thumb }}" alt="" loading="lazy">
        @elseif($item->video_path)
            {{-- No picture: the video's first frame stands in. --}}
            <video src="{{ $item->video_url }}#t=0.5" preload="metadata" muted playsinline tabindex="-1" aria-hidden="true"></video>
        @else
            <i class="fas {{ $hasVideo ? 'fa-film' : ($item->type === 'devotion' ? 'fa-book-bible' : 'fa-newspaper') }}" aria-hidden="true"></i>
        @endif
        @if($hasVideo)<span class="cc-play" aria-hidden="true"><i class="fas fa-play"></i></span>@endif
        <span class="cc-type">{{ $item->typeLabel() }}</span>
    </div>
    <div class="cc-body">
        <h3 class="cc-title">
            <a class="cc-link" href="{{ route('public.news.show', $item) }}">{{ $item->title }}</a>
        </h3>
        @if($summary)<p class="cc-summary">{{ $summary }}</p>@endif
        @if($item->is_official)
            <span class="cc-source cc-official" title="Published by authorised Church of Uganda staff as an official communication"><i class="fas fa-circle-check" aria-hidden="true"></i> Official Church communication</span>
        @else
            <span class="cc-source" title="Ministry content that is not an official Church statement">Not an official statement</span>
        @endif
        <div class="cc-meta">
            @if($date)<time datetime="{{ $date->toDateString() }}">{{ $date->format('d M Y') }}</time>@endif
            @if($hasVideo)<span><i class="fas fa-video" aria-hidden="true"></i> Video</span>@elseif($item->body)<span>{{ $item->readingMinutes() }} min read</span>@endif
            @if($actionUrl = $item->safeActionUrl())
                <a class="cc-action" href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer">{{ $item->actionLabel() }} <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
            @else
                <span class="cc-go" aria-hidden="true">{{ $hasVideo ? 'Watch' : 'Read' }} <i class="fas fa-arrow-right"></i></span>
            @endif
        </div>
    </div>
</article>
