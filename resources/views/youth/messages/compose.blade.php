@extends('youth.layout')
@section('title', 'New message | COU Youth')
@section('youth_content')
@php
    // After a failed send, keep what the member wrote.
    $hasOld = old('_form') === 'compose_page';
    $toKey = $hasOld ? (string) old('to') : (string) ($recipient['key'] ?? ($teamAvailable ? 'team' : ''));
    $toLabel = $hasOld ? (string) old('to_label') : (string) ($recipient['label'] ?? 'Youth ministry team');
    $fixed = $toKey !== '' && $toKey !== 'team';
    $subjectValue = $hasOld ? (string) old('subject') : $subject;
    $replyId = $hasOld ? old('reply_to_id') : $replyTo?->id;
@endphp
<div class="mail">
    @include('youth.messages._rail')

    <section class="card mail-compose-page" aria-labelledby="compose-heading">
        <header class="mc-bar">
            <h1 id="compose-heading">{{ $replyTo ? 'Reply' : 'New message' }}</h1>
            <a class="mail-icon-btn" href="{{ route('youth.messages') }}" aria-label="Close and go back to the inbox" title="Close"><i class="fas fa-xmark" aria-hidden="true"></i></a>
        </header>

        @if($hasOld && $errors->hasAny(['to', 'subject', 'body']))
            <div class="mc-errors" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> @foreach(collect($errors->getMessages())->only(['to', 'subject', 'body'])->flatten() as $error){{ $error }} @endforeach</div>
        @endif

        <form method="POST" action="{{ route('youth.messages.store') }}" class="mc-form" data-compose-page>
            @csrf
            <input type="hidden" name="_form" value="compose_page">
            <input type="hidden" name="to_label" value="{{ $toLabel }}">
            @if($replyId)<input type="hidden" name="reply_to_id" value="{{ $replyId }}">@endif

            <div class="mc-row">
                <label for="mc-to">To</label>
                @if($fixed)
                    <span class="compose-chip mc-chip"><i class="fas fa-user" aria-hidden="true"></i><span>{{ $toLabel }}</span>
                        @unless($replyId)<a href="{{ route('youth.messages.compose') }}" aria-label="Change recipient" title="Change recipient"><i class="fas fa-xmark" aria-hidden="true"></i></a>@endunless
                    </span>
                    <input type="hidden" id="mc-to" name="to" value="{{ $toKey }}">
                @elseif($teamAvailable)
                    <select id="mc-to" name="to" @error('to') aria-invalid="true" @enderror>
                        <option value="team" selected>Youth ministry team</option>
                    </select>
                @else
                    <select id="mc-to" name="to" required aria-describedby="mc-to-help"><option value="">Choose a recipient</option></select>
                    <small id="mc-to-help" class="muted">Message a person from the <a href="{{ route('youth.directory') }}">Youth Directory</a>, a church or an event page.</small>
                @endif
            </div>
            <div class="mc-row">
                <label for="mc-subject" class="sr-only">Subject</label>
                <input id="mc-subject" name="subject" maxlength="190" placeholder="Subject" value="{{ $subjectValue }}" required @error('subject') aria-invalid="true" @enderror>
            </div>
            <label for="mc-body" class="sr-only">Message</label>
            <textarea id="mc-body" name="body" maxlength="10000" required placeholder="Write your message" data-autogrow @error('body') aria-invalid="true" @enderror @if($subjectValue !== '') autofocus @endif>{{ $hasOld ? old('body') : '' }}</textarea>

            @if($replyTo)
                <blockquote class="mc-quote">
                    <p class="muted">On {{ $replyTo->created_at->format('D j M Y, H:i') }}, {{ $replyTo->sender?->name ?? 'Member' }} wrote:</p>
                    <div>{!! nl2br(e(\Illuminate\Support\Str::limit($replyTo->body, 1200))) !!}</div>
                </blockquote>
            @endif

            <footer class="mc-foot">
                <button class="btn btn-primary compose-send" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send</button>
                <span class="mc-hint muted">{{ $fixed && str_starts_with($toKey, 'member:') ? 'Stays inside the portal.' : 'Delivered by email. Replies come to your email address.' }} <kbd>Ctrl</kbd> + <kbd>Enter</kbd> sends.</span>
                <a class="compose-discard" href="{{ route('youth.messages') }}" data-discard aria-label="Discard message" title="Discard"><i class="fas fa-trash-can" aria-hidden="true"></i></a>
            </footer>
        </form>
    </section>
</div>

@include('youth.messages._styles')
<style>
.mail-compose.active{box-shadow:0 0 0 2px var(--primary) inset}
.mail-compose-page{padding:0!important;overflow:hidden;display:flex;flex-direction:column;min-height:min(36rem,calc(100dvh - var(--top-h) - 48px))}
.mc-bar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:8px 10px 8px 20px;background:var(--surface-soft,#f2f4f7);border-bottom:1px solid var(--line)}
.mc-bar h1{margin:0;font-size:1rem;font-weight:750}
.mc-errors{margin:12px 20px 0;padding:10px 14px;border-radius:10px;background:var(--coral-soft,#fff1f0);color:#8a1c16;font-size:.9rem}
.mc-form{display:flex;flex-direction:column;flex:1}
.mc-row{display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin:0 20px;padding:6px 0;min-height:46px;border-bottom:1px solid var(--line)}
.mc-row:focus-within{border-bottom-color:var(--primary)}
.mc-row>label{color:var(--muted);font-size:.92rem;min-width:24px}
.mc-row select,.mc-row input{flex:1;min-width:0;border:0!important;box-shadow:none!important;background:transparent!important;padding:6px 0!important;font-size:.97rem;color:var(--ink)}
.mc-row select:focus,.mc-row input:focus{outline:0}
.mc-row small{flex-basis:100%;margin:-4px 0 4px 34px;font-size:.8rem}
.mc-chip{display:inline-flex;align-items:center;gap:8px;padding:4px 6px 4px 12px;border-radius:999px;background:var(--primary-soft,#f4f1fa);font-size:.9rem;font-weight:650}
.mc-chip i{color:var(--primary)}.mc-chip a{display:grid;place-items:center;width:24px;height:24px;border-radius:50%;color:var(--muted)}.mc-chip a:hover{background:#fff}
.mc-form textarea{flex:1;min-height:16rem;margin:0;padding:16px 20px;border:0!important;border-radius:0!important;box-shadow:none!important;resize:none;font-size:1rem;line-height:1.6;color:var(--ink);background:#fff}
.mc-form textarea:focus{outline:0}
.mc-quote{margin:0 20px 12px;padding:4px 0 4px 14px;border-left:3px solid var(--line);color:var(--ink-soft);font-size:.9rem;line-height:1.55}
.mc-quote p{margin:0 0 6px;font-size:.82rem}
.mc-foot{display:flex;align-items:center;gap:14px;padding:12px 20px 16px;border-top:1px solid var(--line)}
.mc-hint{flex:1;font-size:.8rem}.mc-hint kbd{padding:1px 5px;border:1px solid var(--line);border-radius:4px;font-size:.72rem;background:var(--surface-soft)}
.compose-send{border-radius:999px!important;padding-inline:22px!important}
.compose-discard{display:grid;place-items:center;width:40px;height:40px;border-radius:50%;color:var(--muted)}.compose-discard:hover{background:var(--coral-soft,#fff1f0);color:#b42318}
@media(max-width:800px){.mail-compose-page{min-height:calc(100dvh - var(--top-h) - 120px)}.mc-hint{display:none}.mc-row,.mc-quote{margin-inline:14px}.mc-form textarea{padding-inline:14px}}
</style>
<script>
(function () {
    var form = document.querySelector('[data-compose-page]');
    if (!form) return;
    var body = form.querySelector('textarea');
    var subject = form.querySelector('[name=subject]');
    var sending = false;
    function grow() { body.style.height = 'auto'; body.style.height = Math.max(body.scrollHeight, 256) + 'px'; }
    function dirty() { return !sending && body.value.trim() !== ''; }
    body.addEventListener('input', grow);
    grow();
    if (!subject.value) subject.focus(); else body.focus();
    form.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.submit(); }
    });
    form.addEventListener('submit', function () { sending = true; });
    // Warn before a half-written message is lost by leaving the page.
    window.addEventListener('beforeunload', function (e) { if (dirty()) { e.preventDefault(); e.returnValue = ''; } });
    form.querySelector('[data-discard]').addEventListener('click', function () { sending = true; });
})();
</script>
@endsection
