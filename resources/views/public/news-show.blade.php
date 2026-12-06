@extends(\App\Support\PortalLayout::layout())
@section('title', $content->title)
@section(\App\Support\PortalLayout::section())
@php
    $date = $content->published_at ?: $content->created_at;
    $hasImage = (bool) $content->featured_image;
    $embed = $content->embed_url;
    // Lead media: an uploaded video (with the image as its poster), else a linked video when
    // there is no image, else the image. A linked video that is not the lead plays further down.
    $hero = $content->video_path ? 'video' : ($embed && ! $hasImage ? 'embed' : ($hasImage ? 'image' : null));
    $embedBelow = $embed && $hero !== 'embed';
    $paragraphs = $content->bodyParagraphs();
    $shareUrl = route('public.news.show', $content);
    $shareText = $content->title;
    $linkHost = $externalUrl ? preg_replace('/^www\./', '', (string) parse_url($externalUrl, PHP_URL_HOST)) : null;
    // The post's action button ("Apply now", "Register"…), shown under the title and again after the text.
    $actionUrl = $content->safeActionUrl();
    $actionLabel = $actionUrl ? $content->actionLabel() : null;
    $actionHost = $actionUrl ? preg_replace('/^www\./', '', (string) parse_url($actionUrl, PHP_URL_HOST)) : null;
@endphp

@push('head')
    <meta name="description" content="{{ \Illuminate\Support\Str::limit($content->summary ?: strip_tags((string) $content->body), 160) }}">
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $content->title }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit($content->summary ?: strip_tags((string) $content->body), 200) }}">
    <meta property="og:url" content="{{ $shareUrl }}">
    @if($content->thumbnailUrl())<meta property="og:image" content="{{ $content->thumbnailUrl() }}">@endif
    <meta name="twitter:card" content="{{ $content->thumbnailUrl() ? 'summary_large_image' : 'summary' }}">
    <link rel="canonical" href="{{ $shareUrl }}">
@endpush

<article class="post" itemscope itemtype="https://schema.org/Article">
    <nav class="post-crumbs" aria-label="Breadcrumb">
        <ol>
            <li><a href="{{ route('home') }}">Home</a></li>
            <li><a href="{{ route('public.news') }}">News &amp; resources</a></li>
            <li><a href="{{ route('public.news', ['type' => $content->type]) }}">{{ $typeLabel }}</a></li>
            <li aria-current="page"><span>{{ \Illuminate\Support\Str::limit($content->title, 48) }}</span></li>
        </ol>
    </nav>

    <header class="post-head">
        <div class="post-tags">
            <a class="post-type" href="{{ route('public.news', ['type' => $content->type]) }}">{{ $typeLabel }}</a>
            @if($content->is_official)
                <span class="post-official" title="Published by authorised Church of Uganda staff as an official communication"><i class="fas fa-circle-check" aria-hidden="true"></i> Official Church communication</span>
            @else
                <span class="post-unofficial" title="Ministry content that is not an official Church statement">Not an official statement</span>
            @endif
        </div>

        <h1 class="post-title" itemprop="headline">{{ $content->title }}</h1>

        @if(filled($content->summary))<p class="post-lead" itemprop="description">{{ $content->summary }}</p>@endif

        @if($actionUrl)
            <div class="post-action">
                <a class="post-action-btn" href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer">{{ $actionLabel }} <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                <small>Opens {{ $actionHost }}</small>
            </div>
        @endif

        <div class="post-byline">
            <span class="post-avatar" aria-hidden="true"><i class="fas fa-church"></i></span>
            <div class="post-byline-text">
                <strong>{{ $content->organisationUnit?->name ?: 'Church of Uganda Youth' }}</strong>
                <span>
                    @if($date)<time datetime="{{ $date->toIso8601String() }}" itemprop="datePublished">{{ $date->format('j F Y') }}</time>@endif
                    @if($content->video_path || $embed) · <i class="fas fa-video" aria-hidden="true"></i> Video @endif
                    @if($paragraphs) · {{ $content->readingMinutes() }} min read @endif
                </span>
            </div>
        </div>
    </header>

    @if($hero)
        <figure class="post-hero post-hero-{{ $hero }}">
            @if($hero === 'video')
                <video src="{{ $content->video_url }}" controls preload="metadata" playsinline @if($hasImage) poster="{{ $content->image_url }}" @endif>
                    Your browser cannot play this video. <a href="{{ $content->video_url }}">Download it</a> instead.
                </video>
            @elseif($hero === 'embed')
                <div class="post-embed"><iframe src="{{ $embed }}" title="{{ $content->title }} video" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
            @else
                <img src="{{ $content->image_url }}" alt="{{ $content->title }}" itemprop="image">
            @endif
        </figure>
    @endif

    <div class="post-layout">
        <aside class="post-share" aria-label="Share this post">
            <span class="post-share-label">Share</span>
            <a class="share-btn share-whatsapp" href="https://wa.me/?text={{ rawurlencode($shareText.' '.$shareUrl) }}" target="_blank" rel="noopener noreferrer" aria-label="Share on WhatsApp"><i class="fab fa-whatsapp" aria-hidden="true"></i></a>
            <a class="share-btn share-facebook" href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer" aria-label="Share on Facebook"><i class="fab fa-facebook-f" aria-hidden="true"></i></a>
            <a class="share-btn share-x" href="https://twitter.com/intent/tweet?text={{ rawurlencode($shareText) }}&url={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer" aria-label="Share on X"><i class="fab fa-x-twitter" aria-hidden="true"></i></a>
            <button type="button" class="share-btn" data-copy-link="{{ $shareUrl }}" aria-label="Copy link"><i class="fas fa-link" aria-hidden="true"></i></button>
            <span class="share-copied" role="status" aria-live="polite"></span>
        </aside>

        <div class="post-main">
            @if($paragraphs)
                <div class="post-body" itemprop="articleBody">
                    @foreach($paragraphs as $paragraph)
                        <p>{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </div>
            @endif

            @if($embedBelow)
                <section class="post-section" aria-label="Video">
                    <h2 class="post-section-title"><i class="fas fa-circle-play" aria-hidden="true"></i> Watch</h2>
                    <div class="post-embed"><iframe src="{{ $embed }}" title="{{ $content->title }} video" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
                </section>
            @endif

            @if($actionUrl)
                <section class="post-action-card" aria-label="{{ $actionLabel }}">
                    <div>
                        <strong>Ready to take the next step?</strong>
                        <span>{{ $actionHost }}</span>
                    </div>
                    <a class="post-action-btn" href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer">{{ $actionLabel }} <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                </section>
            @endif

            @php $linkCard = $externalUrl && ! $embed && $externalUrl !== $actionUrl; @endphp
            @if($linkCard || !empty($content->file_path))
                <section class="post-resources" aria-label="Links and downloads">
                    @if($linkCard)
                        <a class="resource-card" href="{{ $externalUrl }}" target="_blank" rel="noopener noreferrer">
                            <span class="resource-icon"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></span>
                            <span class="resource-text"><strong>Open link</strong><small>{{ $linkHost }}</small></span>
                            <i class="fas fa-chevron-right resource-go" aria-hidden="true"></i>
                        </a>
                    @endif
                    @if(!empty($content->file_path))
                        <a class="resource-card" href="{{ \App\Support\PublicFile::url($content->file_path) }}" download>
                            <span class="resource-icon"><i class="fas fa-file-arrow-down" aria-hidden="true"></i></span>
                            <span class="resource-text"><strong>Download attachment</strong><small>{{ strtoupper(pathinfo($content->file_path, PATHINFO_EXTENSION)) ?: 'File' }}</small></span>
                            <i class="fas fa-chevron-right resource-go" aria-hidden="true"></i>
                        </a>
                    @endif
                </section>
            @endif

            @php $comments = $comments ?? collect(); $approvedCount = $comments->where('status', 'approved')->count(); @endphp
            <section id="comments" class="post-comments" aria-labelledby="comments-title">
                <h2 id="comments-title" class="post-section-title"><i class="fas fa-comments" aria-hidden="true"></i> Comments @if($approvedCount)<span class="comment-count">{{ $approvedCount }}</span>@endif</h2>

                @if(session('comment_status'))<p class="comment-flash" role="status"><i class="fas fa-circle-check" aria-hidden="true"></i> {{ session('comment_status') }}</p>@endif

                @forelse($comments as $comment)
                    <article class="comment {{ $comment->status === 'pending' ? 'is-pending' : '' }}">
                        <span class="comment-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($comment->user?->name ?: $comment->guest_name ?: 'M', 0, 1)) }}</span>
                        <div class="comment-main">
                            <header>
                                <strong>{{ $comment->user?->name ?: $comment->guest_name ?: 'Member' }}</strong>
                                <time datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ $comment->created_at->format('j M Y H:i') }}">{{ $comment->created_at->diffForHumans() }}</time>
                                @if($comment->status === 'pending')<span class="comment-waiting"><i class="fas fa-hourglass-half" aria-hidden="true"></i> Waiting for a moderator · only you can see this</span>@endif
                            </header>
                            <p>{!! nl2br(e($comment->body)) !!}</p>
                            @auth
                                @if((int) $comment->user_id === (int) auth()->id())
                                    <form method="post" action="{{ route('content.comments.destroy', $comment) }}" class="comment-delete">@csrf @method('DELETE')<button type="submit">Delete</button></form>
                                @endif
                            @endauth
                        </div>
                    </article>
                @empty
                    <p class="muted comment-empty">No comments yet. Be the first to share your thoughts.</p>
                @endforelse

                @auth
                    <form method="post" action="{{ route('content.comments.store', $content) }}" class="comment-form">
                        @csrf
                        <label for="comment-body" class="comment-label">Add a comment</label>
                        <textarea id="comment-body" name="body" rows="3" maxlength="1000" required placeholder="Share an encouragement, a question or what this meant to you…">{{ old('body') }}</textarea>
                        @error('body')<p class="comment-error">{{ $message }}</p>@enderror
                        <div class="comment-form-foot">
                            <small class="muted">Be kind. Comments are checked by a moderator before others see them.</small>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Post comment</button>
                        </div>
                    </form>
                @else
                    <div class="comment-signin">
                        <span><i class="fas fa-user-circle" aria-hidden="true"></i> Sign in to join the conversation.</span>
                        <a class="btn btn-primary" href="{{ route('login') }}">Sign in</a>
                    </div>
                @endauth
            </section>

            <footer class="post-foot">
                <a class="post-back" href="{{ route('public.news', ['type' => $content->type]) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> All {{ strtolower($typeLabel) }}</a>
                @if($date)<span class="muted">Published {{ $date->format('j M Y') }}@if($content->updated_at && $date && $content->updated_at->gt($date->copy()->addHour())) · Updated {{ $content->updated_at->format('j M Y') }}@endif</span>@endif
            </footer>
        </div>
    </div>
</article>

@if($related->isNotEmpty())
<section class="post-related" aria-labelledby="related-title">
    <div class="post-related-head">
        <h2 id="related-title">More {{ strtolower($typeLabel) }}</h2>
        <a class="btn" href="{{ route('public.news', ['type' => $content->type]) }}">See all <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    </div>
    <div class="cc-grid">
        @foreach($related as $item)
            @include('partials.content-card', ['item' => $item])
        @endforeach
    </div>
</section>
@endif

@include('partials.content-card-styles')

<script>
document.querySelectorAll('[data-copy-link]').forEach(function (button) {
    button.addEventListener('click', function () {
        var url = button.getAttribute('data-copy-link');
        var status = button.parentElement.querySelector('.share-copied');
        var done = function () { if (status) { status.textContent = 'Link copied'; setTimeout(function () { status.textContent = ''; }, 2200); } };
        if (navigator.share && window.matchMedia('(pointer:coarse)').matches) {
            navigator.share({ title: document.title, url: url }).catch(function () {});
        } else if (navigator.clipboard) {
            navigator.clipboard.writeText(url).then(done, function () {});
        }
    });
});
</script>

<style>
.post{--post-w:46rem;--post-wide:66rem;margin:0 auto 8px;max-width:var(--post-wide)}

.post-crumbs ol{list-style:none;display:flex;flex-wrap:wrap;gap:4px 8px;padding:0;margin:0 auto 26px;max-width:var(--post-w);font-size:.85rem;color:var(--muted)}
.post-crumbs li{display:flex;align-items:center;gap:8px;min-width:0}
.post-crumbs li+li::before{content:'/';color:var(--border-strong,#c9c3d6)}
.post-crumbs a{color:var(--muted);font-weight:600}
.post-crumbs a:hover{color:var(--primary)}
.post-crumbs [aria-current] span{color:var(--text);font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

.post-head{max-width:var(--post-w);margin:0 auto}
.post-tags{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.post-type{display:inline-flex;align-items:center;padding:5px 12px;border-radius:999px;background:color-mix(in srgb,var(--primary) 10%,#fff);color:var(--primary);font-size:.78rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase}
.post-type:hover{background:var(--primary);color:#fff}
.post-official,.post-unofficial{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;font-size:.78rem;font-weight:700}
.post-official{background:#dcfce7;color:#166534}
.post-unofficial{background:#f2f4f7;color:#475467}
.post-title{font-size:clamp(1.85rem,4.6vw,3rem);line-height:1.08;letter-spacing:-.035em;margin:16px 0 14px;text-wrap:balance}
.post-lead{font-size:clamp(1.08rem,2vw,1.28rem);line-height:1.6;color:var(--ink-soft,var(--muted));margin:0 0 22px;text-wrap:pretty}
.post-byline{display:flex;align-items:center;gap:12px;padding:16px 0;border-top:1px solid var(--border);border-bottom:1px solid var(--border)}
.post-avatar{width:44px;height:44px;flex:none;border-radius:50%;display:grid;place-items:center;background:var(--primary);color:#fff}
.post-byline-text{display:flex;flex-direction:column;min-width:0}
.post-byline-text strong{font-size:.98rem}
.post-byline-text span{font-size:.86rem;color:var(--muted)}

.post-hero{margin:30px auto 0;border-radius:var(--r-card,18px);overflow:hidden;background:#0f0a1e;box-shadow:0 24px 60px rgba(29,21,48,.16)}
.post-hero img{display:block;width:100%;max-height:min(70vh,620px);object-fit:cover}
.post-hero video{display:block;width:100%;max-height:min(75vh,640px);background:#000}
.post-hero-embed{background:#000}
.post-embed{position:relative;aspect-ratio:16/9;background:#000;border-radius:inherit;overflow:hidden}
.post-embed iframe{position:absolute;inset:0;width:100%;height:100%;border:0}

.post-layout{display:grid;grid-template-columns:1fr minmax(0,var(--post-w)) 1fr;margin-top:34px}
.post-main{grid-column:2;min-width:0}
.post-share{grid-column:1;justify-self:end;align-self:start;position:sticky;top:96px;display:flex;flex-direction:column;align-items:center;gap:10px;margin-right:34px}
.post-share-label{font-size:.7rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--muted)}
.share-btn{width:42px;height:42px;border-radius:50%;display:grid;place-items:center;border:1px solid var(--border);background:var(--surface,#fff);color:var(--text);cursor:pointer;font-size:1rem;transition:transform .15s ease,background .15s ease,color .15s ease,border-color .15s ease}
.share-btn:hover{transform:translateY(-2px);background:var(--primary);border-color:var(--primary);color:#fff}
.share-whatsapp:hover{background:#25d366;border-color:#25d366}
.share-facebook:hover{background:#1877f2;border-color:#1877f2}
.share-x:hover{background:#000;border-color:#000}
.share-copied{font-size:.75rem;font-weight:700;color:var(--leaf,#178a5e);min-height:1em;text-align:center}

.post-body{font-size:clamp(1.04rem,1.6vw,1.14rem);line-height:1.85;color:var(--text);overflow-wrap:anywhere}
.post-body p{margin:0 0 1.35em}
.post-body p:last-child{margin-bottom:0}

.post-section{margin-top:36px}
.post-section-title{display:flex;align-items:center;gap:10px;font-size:1.2rem;margin:0 0 14px}
.post-section-title i{color:var(--primary)}
.post-section .post-embed{border-radius:var(--r-card,16px)}

.post-resources{display:grid;gap:12px;margin-top:34px}
.post-action{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;margin:4px 0 20px}
.post-action small{color:var(--muted);font-size:.85rem}
.post-action-btn{display:inline-flex;align-items:center;justify-content:center;gap:9px;min-height:48px;padding:12px 24px;border-radius:999px;background:var(--primary);color:#fff !important;font-weight:800;font-size:1rem;text-decoration:none;box-shadow:0 10px 24px color-mix(in srgb,var(--primary) 28%,transparent);transition:transform .15s ease,box-shadow .15s ease,background-color .15s ease}
.post-action-btn:hover,.post-action-btn:focus-visible{background:var(--secondary,var(--primary));color:#fff !important;transform:translateY(-1px);box-shadow:0 14px 30px color-mix(in srgb,var(--primary) 34%,transparent)}
.post-action-btn i{font-size:.85em}
.post-action-card{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;margin-top:34px;padding:20px 22px;border-radius:18px;background:color-mix(in srgb,var(--primary) 8%,#fff);border:1px solid color-mix(in srgb,var(--primary) 22%,transparent)}
.post-action-card div{display:flex;flex-direction:column;min-width:0}
.post-action-card strong{font-size:1.05rem}
.post-action-card span{color:var(--muted);font-size:.88rem}
@media (max-width:560px){.post-action-btn{width:100%}.post-action-card .post-action-btn{width:100%}}
.resource-card{display:flex;align-items:center;gap:14px;padding:16px 18px;border:1px solid var(--border);border-radius:14px;background:var(--surface,#fff);color:var(--text);transition:border-color .15s ease,box-shadow .15s ease,transform .15s ease}
.resource-card:hover{border-color:var(--primary);box-shadow:0 10px 26px rgba(29,21,48,.08);transform:translateY(-1px)}
.resource-icon{width:44px;height:44px;flex:none;border-radius:12px;display:grid;place-items:center;background:color-mix(in srgb,var(--primary) 10%,#fff);color:var(--primary)}
.resource-text{display:flex;flex-direction:column;min-width:0}
.resource-text small{color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.resource-go{margin-left:auto;color:var(--muted)}

.post-comments{margin-top:44px;padding-top:28px;border-top:1px solid var(--border)}
.comment-count{display:inline-grid;place-items:center;min-width:26px;height:26px;padding:0 8px;border-radius:999px;background:color-mix(in srgb,var(--primary) 10%,#fff);color:var(--primary);font-size:.8rem}
.comment-flash{display:flex;gap:8px;align-items:center;padding:12px 14px;border-radius:12px;background:#ecfdf3;color:#166534;font-weight:600}
.comment{display:flex;gap:12px;padding:16px 0;border-bottom:1px solid var(--border)}
.comment:last-of-type{border-bottom:0}
.comment.is-pending{opacity:.85}
.comment-avatar{width:38px;height:38px;flex:none;border-radius:50%;display:grid;place-items:center;background:color-mix(in srgb,var(--primary) 14%,#fff);color:var(--primary);font-weight:800}
.comment-main{min-width:0;flex:1}
.comment-main header{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 10px}
.comment-main time{font-size:.8rem;color:var(--muted)}
.comment-main p{margin:6px 0 0;line-height:1.65;overflow-wrap:anywhere}
.comment-waiting{font-size:.75rem;font-weight:700;color:#b54708;background:#fffaeb;padding:2px 8px;border-radius:999px}
.comment-delete button{margin-top:6px;padding:0;border:0;background:none;color:var(--muted);font-size:.8rem;cursor:pointer;text-decoration:underline}
.comment-empty{margin:6px 0 0}
.comment-form{margin-top:18px;display:grid;gap:8px}
.comment-label{font-weight:800}
.comment-form textarea{width:100%;padding:12px 14px;border:1px solid var(--border-strong,#d6d0e1);border-radius:12px;font:inherit;resize:vertical;background:var(--surface,#fff)}
.comment-form textarea:focus{outline:3px solid color-mix(in srgb,var(--primary) 25%,transparent);border-color:var(--primary)}
.comment-form-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.comment-error{margin:0;color:#b42318;font-size:.85rem}
.comment-signin{margin-top:18px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:16px 18px;border:1px dashed var(--border-strong,#d6d0e1);border-radius:14px}
.post-foot{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-top:40px;padding-top:20px;border-top:1px solid var(--border);font-size:.9rem}
.post-back{display:inline-flex;align-items:center;gap:8px;font-weight:800;color:var(--primary)}

.post-related{max-width:var(--post-wide,66rem);margin:56px auto 0;padding-top:36px;border-top:1px solid var(--border)}
.post-related-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:20px}
.post-related-head h2{margin:0;font-size:clamp(1.3rem,2.6vw,1.7rem)}

@media (max-width:1100px){
    .post-layout{grid-template-columns:minmax(0,var(--post-w));justify-content:center}
    .post-main{grid-column:1}
    .post-share{grid-column:1;grid-row:2;position:static;flex-direction:row;justify-self:start;margin:36px 0 0}
}
@media (max-width:640px){
    .post-hero{margin-left:calc(-1 * clamp(0px,4vw,16px));margin-right:calc(-1 * clamp(0px,4vw,16px));border-radius:12px}
    .post-related-head .btn{display:none}
}
@media print{.post-share,.post-crumbs,.post-related{display:none}.post-hero{box-shadow:none}}
</style>
@endsection
