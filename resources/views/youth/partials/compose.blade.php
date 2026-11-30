{{--
    Gmail-style compose window, available on every youth page.
    Open it with any element carrying data-compose, optionally with:
      data-to="team|member:5|church:3|event:9"  data-to-label="Name"  data-subject="..."  data-reply-to="12"
    Without data-to the member picks a recipient from the list.
--}}
@php
    $composeRecipients = app(\App\Services\Messaging\MessageRecipients::class);
    $composeTeam = $composeRecipients->teamEmail() !== null;
    $composeOld = old('_form') === 'compose';
    $composeErrors = $composeOld && $errors->hasAny(['to', 'subject', 'body']);
    $composeTo = $composeOld ? (string) old('to') : (string) ($prefill['key'] ?? '');
    $composeLabel = $composeOld ? (string) old('to_label') : (string) ($prefill['label'] ?? '');
    $composeSubject = $composeOld ? (string) old('subject') : (string) ($prefill['subject'] ?? '');
    $composeOpen = $composeErrors || ! empty($prefill);
@endphp
<section class="compose" id="composeWindow" role="dialog" aria-modal="true" aria-labelledby="composeTitle" hidden @if($composeOpen) data-open-on-load @endif>
    <header class="compose-bar">
        <button type="button" class="compose-title" data-compose-min aria-label="Minimise or restore"><span id="composeTitle">New message</span></button>
        <div class="compose-tools">
            <button type="button" data-compose-min aria-label="Minimise" title="Minimise"><i class="fas fa-minus" aria-hidden="true"></i></button>
            <button type="button" data-compose-max aria-label="Full screen" title="Full screen"><i class="fas fa-up-right-and-down-left-from-center" aria-hidden="true"></i></button>
            <button type="button" data-compose-close aria-label="Close" title="Save draft and close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
    </header>
    <form class="compose-form" method="POST" action="{{ route('youth.messages.store') }}">
        @csrf
        <input type="hidden" name="_form" value="compose">
        <input type="hidden" name="reply_to_id" value="{{ $composeOld ? old('reply_to_id') : '' }}" data-compose-reply>
        <input type="hidden" name="to_label" value="{{ $composeLabel }}" data-compose-label-input>
        @if($composeErrors)
            <div class="compose-errors" role="alert">@foreach(collect($errors->getMessages())->only(['to', 'subject', 'body'])->flatten() as $error){{ $error }} @endforeach</div>
        @endif
        <div class="compose-row">
            <label for="composeTo">To</label>
            {{-- A fixed recipient shows as a chip; otherwise choose from the list. --}}
            <span class="compose-chip" data-compose-chip @if($composeTo === '' || $composeTo === 'team') hidden @endif>
                <i class="fas fa-user" aria-hidden="true"></i><span data-compose-chip-label>{{ $composeLabel }}</span>
                <button type="button" data-compose-clear aria-label="Change recipient"><i class="fas fa-xmark" aria-hidden="true"></i></button>
            </span>
            <select id="composeTo" name="to" data-compose-to @if($composeTo !== '' && $composeTo !== 'team') hidden @endif>
                @if($composeTeam)<option value="team" @selected($composeTo === 'team' || $composeTo === '')>Youth ministry team</option>@else<option value="">Choose a recipient</option>@endif
                @if($composeTo !== '' && $composeTo !== 'team')<option value="{{ $composeTo }}" selected>{{ $composeLabel }}</option>@endif
            </select>
        </div>
        <div class="compose-row">
            <label for="composeSubject" class="sr-only">Subject</label>
            <input id="composeSubject" name="subject" maxlength="190" placeholder="Subject" value="{{ $composeSubject }}" required data-compose-subject>
        </div>
        <label for="composeBody" class="sr-only">Message</label>
        <textarea id="composeBody" name="body" maxlength="10000" required placeholder="Write your message" data-compose-body>{{ $composeOld ? old('body') : '' }}</textarea>
        <footer class="compose-foot">
            <button class="btn btn-primary compose-send" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send</button>
            <span class="compose-hint" data-compose-hint>Replies come to your Messages inbox or your email.</span>
            <button type="button" class="compose-discard" data-compose-discard aria-label="Discard draft" title="Discard draft"><i class="fas fa-trash-can" aria-hidden="true"></i></button>
        </footer>
    </form>
</section>
<style>
.compose{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);z-index:300;width:min(40rem,calc(100vw - 32px));height:min(36rem,calc(100dvh - 48px));display:flex;flex-direction:column;background:#fff;border:1.5px solid var(--edge-strong,#1d1530);border-radius:16px;box-shadow:0 18px 60px rgba(15,23,42,.28);color:var(--ink)}
.compose[hidden]{display:none}
.compose.is-min{top:auto;left:auto;right:24px;bottom:0;transform:none;width:min(22rem,calc(100vw - 32px));height:auto;border-bottom:0;border-radius:16px 16px 0 0}.compose.is-min .compose-form{display:none}
.compose.is-max{width:min(64rem,calc(100vw - 48px));height:min(44rem,calc(100dvh - 48px))}
.compose-bar{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 8px 6px 16px;background:var(--ink,#1d1530);color:#fff;border-radius:14px 14px 0 0}
.compose.is-max .compose-bar{border-radius:14px 14px 0 0}
.compose-title{flex:1;min-width:0;text-align:left;border:0;background:none;color:inherit;font-weight:750;font-size:.95rem;cursor:pointer;padding:6px 0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.compose-tools{display:flex;gap:2px}.compose-tools button{width:34px;height:34px;border:0;border-radius:8px;background:none;color:rgba(255,255,255,.85);cursor:pointer}
.compose-tools button:hover,.compose-tools button:focus-visible{background:rgba(255,255,255,.14);color:#fff}
.compose-form{display:flex;flex-direction:column;flex:1;min-height:0}
.compose-errors{margin:10px 16px 0;padding:9px 12px;border-radius:10px;background:var(--coral-soft,#fff1f0);color:#8a1c16;font-size:.88rem}
.compose-row{display:flex;align-items:center;gap:10px;margin:0 16px;padding:6px 0;border-bottom:1px solid var(--line,#e4e7ec);min-height:44px}
.compose-row label{color:var(--muted);font-size:.9rem;min-width:22px}
.compose-row select,.compose-row input{flex:1;min-width:0;border:0!important;box-shadow:none!important;background:transparent!important;padding:6px 0!important;font-size:.95rem;color:var(--ink)}
.compose-row select:focus,.compose-row input:focus{outline:0}
.compose-row:focus-within{border-bottom-color:var(--primary)}
.compose-chip{display:inline-flex;align-items:center;gap:7px;max-width:100%;padding:4px 6px 4px 11px;border-radius:999px;background:var(--primary-soft,#f4f1fa);color:var(--ink);font-size:.88rem;font-weight:650}
.compose-chip[hidden]{display:none}.compose-chip>span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.compose-chip i{color:var(--primary)}
.compose-chip button{width:24px;height:24px;border:0;border-radius:50%;background:transparent;cursor:pointer;color:var(--muted)}.compose-chip button:hover{background:#fff}
.compose-form textarea{flex:1;min-height:8rem;margin:0;padding:14px 16px;border:0!important;border-radius:0!important;box-shadow:none!important;resize:none;font-size:.97rem;line-height:1.55;color:var(--ink);background:#fff}
.compose-form textarea:focus{outline:0}
.compose-foot{display:flex;align-items:center;gap:12px;padding:10px 16px 14px;border-top:1px solid var(--line,#e4e7ec)}
.compose-send{border-radius:999px!important;padding-inline:20px!important}
.compose-hint{flex:1;font-size:.78rem;color:var(--muted)}
.compose-discard{width:38px;height:38px;border:0;border-radius:50%;background:none;color:var(--muted);cursor:pointer}.compose-discard:hover{background:var(--coral-soft,#fff1f0);color:#b42318}
.compose-backdrop{position:fixed;inset:0;z-index:299;background:rgba(15,23,42,.45)}
.compose-backdrop[hidden]{display:none}
@media(max-width:700px){.compose,.compose.is-max{inset:0;transform:none;width:100%;height:100dvh;border-radius:0;border:0}.compose-bar{border-radius:0!important}.compose-tools [data-compose-max]{display:none}.compose-hint{display:none}}
</style>
<div class="compose-backdrop" data-compose-backdrop hidden></div>
<script>
(function () {
    var win = document.getElementById('composeWindow');
    if (!win) return;
    var form = win.querySelector('form');
    var to = win.querySelector('[data-compose-to]');
    var chip = win.querySelector('[data-compose-chip]');
    var chipLabel = win.querySelector('[data-compose-chip-label]');
    var labelInput = win.querySelector('[data-compose-label-input]');
    var subject = win.querySelector('[data-compose-subject]');
    var body = win.querySelector('[data-compose-body]');
    var reply = win.querySelector('[data-compose-reply]');
    var title = document.getElementById('composeTitle');
    var backdrop = document.querySelector('[data-compose-backdrop]');
    var lastTrigger = null;
    var DRAFT = 'cou.compose.draft';
    var defaultOptions = to.innerHTML;

    function setRecipient(key, label) {
        to.innerHTML = defaultOptions;
        var fixed = key && key !== 'team';
        if (fixed) {
            var opt = Array.prototype.find.call(to.options, function (o) { return o.value === key; });
            if (!opt) { opt = new Option(label || key, key); to.add(opt); }
            to.value = key;
        } else if (key === 'team') {
            to.value = 'team';
        }
        chip.hidden = !fixed;
        to.hidden = fixed;
        chipLabel.textContent = label || '';
        labelInput.value = label || '';
    }
    function updateTitle() { title.textContent = subject.value.trim() || 'New message'; }
    // The window is a centred modal; only the minimised state docks bottom-right without a backdrop.
    function syncBackdrop() { backdrop.hidden = win.hidden || win.classList.contains('is-min'); }
    function setMax(on) { win.classList.toggle('is-max', on); syncBackdrop(); }
    function open(opts) {
        opts = opts || {};
        win.hidden = false;
        win.classList.remove('is-min');
        syncBackdrop();
        if (opts.to !== undefined) setRecipient(opts.to, opts.label);
        if (opts.subject !== undefined) subject.value = opts.subject;
        if (opts.reply !== undefined) reply.value = opts.reply;
        updateTitle();
        (subject.value ? body : subject).focus();
    }
    function saveDraft() {
        try {
            if (body.value.trim() || subject.value.trim()) {
                localStorage.setItem(DRAFT, JSON.stringify({ to: to.value, label: labelInput.value, subject: subject.value, body: body.value, reply: reply.value }));
            } else { localStorage.removeItem(DRAFT); }
        } catch (e) {}
    }
    function close() { saveDraft(); win.hidden = true; setMax(false); if (lastTrigger) lastTrigger.focus(); }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-compose]');
        if (!trigger) return;
        e.preventDefault();
        lastTrigger = trigger;
        var d = trigger.dataset;
        if (d.to === undefined && win.hidden) {
            // A plain "Compose" picks up the last unsent draft, like Gmail.
            try {
                var draft = JSON.parse(localStorage.getItem(DRAFT) || 'null');
                if (draft) { body.value = draft.body || ''; open({ to: draft.to, label: draft.label, subject: draft.subject || '', reply: draft.reply || '' }); return; }
            } catch (err) {}
        }
        if (d.to !== undefined && (d.to !== to.value || body.value.trim() === '')) body.value = '';
        open({ to: d.to !== undefined ? d.to : 'team', label: d.toLabel || '', subject: d.subject || '', reply: d.replyTo || '' });
    });
    win.querySelectorAll('[data-compose-min]').forEach(function (b) { b.addEventListener('click', function () { win.classList.remove('is-max'); win.classList.toggle('is-min'); syncBackdrop(); }); });
    win.querySelector('[data-compose-max]').addEventListener('click', function () { win.classList.remove('is-min'); setMax(!win.classList.contains('is-max')); });
    win.querySelector('[data-compose-close]').addEventListener('click', close);
    backdrop.addEventListener('click', close);
    win.querySelector('[data-compose-clear]').addEventListener('click', function () { setRecipient('', ''); to.focus(); });
    win.querySelector('[data-compose-discard]').addEventListener('click', function () {
        form.reset(); subject.value = ''; body.value = ''; reply.value = '';
        try { localStorage.removeItem(DRAFT); } catch (e) {}
        win.hidden = true; setMax(false);
    });
    subject.addEventListener('input', updateTitle);
    win.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { e.stopPropagation(); close(); }
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.submit(); }
    });
    form.addEventListener('submit', function () { try { localStorage.removeItem(DRAFT); } catch (e) {} });
    if (win.hasAttribute('data-open-on-load')) { win.hidden = false; syncBackdrop(); updateTitle(); }
})();
</script>
