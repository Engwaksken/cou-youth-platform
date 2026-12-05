@extends(\App\Support\PortalLayout::layout())
@section('title', 'Photos & videos: '.$event->title)
@section(\App\Support\PortalLayout::section())
@php
    $photos = $media->where('type', 'image')->count();
    $videos = $media->where('type', 'video')->count();
@endphp
<section class="gl-head">
    <div>
        <span class="gl-kicker"><i class="fas fa-images" aria-hidden="true"></i> Event gallery</span>
        <h1>{{ $event->title }}</h1>
        <p class="muted">
            {{ $event->starts_at?->format('j F Y') }}@if($event->venue) · {{ $event->venue }}@endif
            · {{ $photos }} {{ \Illuminate\Support\Str::plural('photo', $photos) }}@if($videos), {{ $videos }} {{ \Illuminate\Support\Str::plural('video', $videos) }}@endif
        </p>
    </div>
    @if($media->isNotEmpty())
        <a class="btn btn-primary" href="{{ route('events.gallery.zip', $event) }}"><i class="fas fa-file-zipper" aria-hidden="true"></i> Download all</a>
    @endif
</section>

@if($media->isEmpty())
    <div class="card gl-empty"><i class="fas fa-camera" aria-hidden="true"></i><p>Photos and videos from this event haven't been shared yet. Check back soon.</p></div>
@else
    <div class="gl-grid">
        @foreach($media as $i => $item)
            @php $src = route('events.gallery.media', [$event, $item]); @endphp
            <figure class="gl-item">
                @if($item->isVideo())
                    <video src="{{ $src }}" controls preload="metadata" playsinline></video>
                @else
                    <a href="{{ $src }}" target="_blank" rel="noopener" aria-label="Open photo {{ $i + 1 }} full size"><img src="{{ $src }}" alt="Photo {{ $i + 1 }} from {{ $event->title }}" loading="lazy"></a>
                @endif
                <figcaption>
                    <span>@if($item->caption){{ $item->caption }}@else{{ $item->isVideo() ? 'Video' : 'Photo' }} {{ $i + 1 }}@endif</span>
                    <a class="gl-dl" href="{{ $src }}?download=1" aria-label="Download {{ $item->isVideo() ? 'video' : 'photo' }} {{ $i + 1 }}"><i class="fas fa-download" aria-hidden="true"></i></a>
                </figcaption>
            </figure>
        @endforeach
    </div>
    <p class="muted gl-note"><i class="fas fa-shield-heart" aria-hidden="true"></i> These photos include young people from our church family. Please share them kindly, and only where everyone pictured would be happy.</p>
@endif

<style>
.gl-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:22px}
.gl-kicker{display:inline-flex;gap:8px;align-items:center;font-size:.78rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--primary)}
.gl-head h1{margin:6px 0 4px;font-size:clamp(1.6rem,4vw,2.3rem);line-height:1.1}
.gl-head p{margin:0}
.gl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,15rem),1fr));gap:14px}
.gl-item{margin:0;background:var(--surface,#fff);border:1px solid var(--border);border-radius:14px;overflow:hidden}
.gl-item img,.gl-item video{display:block;width:100%;aspect-ratio:4/3;object-fit:cover;background:#0f0a1e}
.gl-item a:hover img{opacity:.92}
.gl-item figcaption{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;font-size:.85rem;color:var(--muted)}
.gl-dl{width:34px;height:34px;flex:none;display:grid;place-items:center;border-radius:50%;border:1px solid var(--border);color:var(--text)}
.gl-dl:hover{background:var(--primary);border-color:var(--primary);color:#fff}
.gl-empty{text-align:center;padding:40px 20px}.gl-empty i{font-size:2rem;color:var(--muted)}
.gl-note{margin-top:20px;font-size:.88rem}
</style>
@endsection
