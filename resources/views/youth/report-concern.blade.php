@extends('youth.layout')
@section('title', 'Report a concern | COU Youth')
@section('youth_content')
@php
    $formErrors = $errors->hasAny(['category', 'about', 'description', 'urgent', 'contact_ok']);
    $steps = array_keys(\App\Models\SafeguardingConcern::REPORTER_STATUSES);
@endphp
<section class="hero">
    <h1>Report a <span class="scribble">concern</span></h1>
    <p>If you or someone else is being hurt, threatened or made to feel unsafe, tell us here. Only trained safeguarding officers read these reports. Your leaders and other members never see them.</p>
    <button type="button" class="btn btn-primary" data-dialog-open="concernDialog" aria-haspopup="dialog" aria-controls="concernDialog"><i class="fas fa-hand" aria-hidden="true"></i> Report a concern</button>
</section>

<div class="card concern-alert" role="note">
    <strong><i class="fas fa-phone" aria-hidden="true"></i> In danger right now?</strong>
    Call the police on <a href="tel:999">999</a> or the Uganda Child Helpline on <a href="tel:116">116</a> (free).
</div>

@if(session('concern_reference'))
    <div class="card concern-done" role="status">
        <h2><i class="fas fa-circle-check" aria-hidden="true"></i> Thank you. Your report was sent.</h2>
        <p>Your reference is <strong>{{ session('concern_reference') }}</strong>. A safeguarding officer will review it, and you can follow its progress below. You did the right thing by speaking up.</p>
    </div>
@endif

<section class="concern-track" aria-labelledby="concern-track-title">
    <div class="concern-track-head">
        <div><span class="section-kicker">YOUR REPORTS</span><h2 id="concern-track-title">Track your reports</h2></div>
        @if($concerns->isNotEmpty())<p class="muted">For your safety, only the reference and progress are shown here, not what you wrote.</p>@endif
    </div>

    @forelse($concerns as $concern)
        @php
            [$statusLabel, $statusHelp] = \App\Models\SafeguardingConcern::REPORTER_STATUSES[$concern->status] ?? [ucfirst($concern->status), ''];
            $at = array_search($concern->status, $steps, true);
        @endphp
        <article class="card concern-item">
            <div class="concern-item-top">
                <div>
                    <h3><span class="concern-ref">{{ $concern->reference }}</span> {{ $categories[$concern->category] ?? 'Concern' }}</h3>
                    <p class="muted">Reported {{ $concern->created_at->format('j M Y, g:i A') }}@if($concern->urgent) · <span class="concern-urgent"><i class="fas fa-bolt" aria-hidden="true"></i> Urgent</span>@endif</p>
                </div>
                <span class="concern-status concern-status-{{ $concern->status }}">{{ $statusLabel }}</span>
            </div>
            <ol class="concern-steps" aria-label="Progress: {{ $statusLabel }}">
                @foreach(\App\Models\SafeguardingConcern::REPORTER_STATUSES as $key => [$label])
                    @php($done = $at !== false && $loop->index <= $at)
                    <li class="{{ $done ? 'is-done' : '' }} {{ $key === $concern->status ? 'is-current' : '' }}" @if($key === $concern->status) aria-current="step" @endif><span aria-hidden="true">@if($done)<i class="fas fa-check"></i>@endif</span>{{ $label }}</li>
                @endforeach
            </ol>
            <p class="concern-help muted">{{ $statusHelp }}@if($concern->status !== 'new' && $concern->updated_at) Last update {{ $concern->updated_at->diffForHumans() }}.@endif</p>
        </article>
    @empty
        <div class="card empty-card">
            <span class="empty-emoji" aria-hidden="true"><i class="fas fa-shield-heart"></i></span>
            <h3>You haven't reported anything</h3>
            <p class="muted">If something worries you, you can tell a safeguarding officer privately at any time.</p>
            <button type="button" class="btn btn-primary" data-dialog-open="concernDialog"><i class="fas fa-hand" aria-hidden="true"></i> Report a concern</button>
        </div>
    @endforelse
</section>

<dialog id="concernDialog" class="y-dialog large" aria-labelledby="concern-form-title" @if($formErrors) data-open-on-load @endif>
    <div class="y-dialog-head">
        <div><h2 id="concern-form-title">Report a concern</h2><p class="muted">Only safeguarding officers read this. In danger right now? Call <a href="tel:999">999</a> or <a href="tel:116">116</a>.</p></div>
        <button type="button" class="y-dialog-close" data-dialog-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="y-dialog-body">
        @if($formErrors)<div class="form-errors" role="alert"><strong>Please correct the following:</strong><ul>@foreach(collect($errors->getMessages())->only(['category', 'about', 'description', 'urgent', 'contact_ok'])->flatten() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('safeguarding.concerns.store') }}" class="y-form">
            @csrf
            <label>What is it about?
                <select name="category" required>
                    <option value="">Choose one</option>
                    @foreach($categories as $value => $label)
                        <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Who is involved? <small>A name, role or description. Write "me" if it is about you.</small>
                <input placeholder="e.g. me, or a leader at my fellowship" type="text" name="about" value="{{ old('about') }}" maxlength="300" required>
            </label>
            <label>What happened? <small>Where and when, and anything else that would help.</small>
                <textarea placeholder="Where and when it happened, and what happened" name="description" rows="6" minlength="10" maxlength="5000" required>{{ old('description') }}</textarea>
            </label>
            <label class="y-check"><input type="checkbox" name="urgent" value="1" @checked(old('urgent'))><span>This is urgent: someone may be at risk today.</span></label>
            <label class="y-check"><input type="checkbox" name="contact_ok" value="1" @checked($formErrors ? old('contact_ok') : true)><span>A safeguarding officer may contact me about this.</span></label>
            <div class="y-dialog-actions">
                <button type="button" class="btn btn-ghost" data-dialog-close>Cancel</button>
                <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send report privately</button>
            </div>
        </form>
    </div>
</dialog>

<style>
.hero .btn{margin-top:14px}
.concern-alert{margin-bottom:18px;background:var(--coral-soft)}
.concern-alert a{font-weight:800}
.concern-done{margin-bottom:18px;border-color:#abefc6;background:#ecfdf3}
.concern-done h2{font-size:1.15rem;margin:0 0 6px}
.concern-track{display:grid;gap:12px}
.concern-track-head{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap}
.concern-track-head h2{margin:0}.concern-track-head p{margin:0;font-size:.85rem;max-width:26rem}
.concern-item-top{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}
.concern-item h3{margin:0;font-size:1.02rem}.concern-item-top p{margin:4px 0 0;font-size:.86rem}
.concern-ref{display:inline-block;margin-right:6px;padding:2px 8px;border-radius:6px;background:var(--surface-soft,#f2f4f7);font-family:ui-monospace,monospace;font-size:.82rem}
.concern-urgent{color:#b42318;font-weight:700}
.concern-status{white-space:nowrap;padding:5px 11px;border-radius:999px;font-size:.76rem;font-weight:800;background:#eef2ff;color:#3730a3}
.concern-status-in_review{background:#fffaeb;color:#b54708}.concern-status-closed{background:#ecfdf3;color:#067647}
.concern-steps{display:grid;grid-template-columns:repeat(3,1fr);list-style:none;margin:16px 0 0;padding:0;counter-reset:step}
.concern-steps li{position:relative;display:flex;flex-direction:column;align-items:center;gap:6px;font-size:.8rem;font-weight:650;color:var(--muted);text-align:center}
.concern-steps li::before{content:"";position:absolute;top:11px;left:-50%;width:100%;height:3px;background:var(--line,#e4e7ec);z-index:0}
.concern-steps li:first-child::before{display:none}
.concern-steps li.is-done::before{background:var(--primary)}
.concern-steps li>span{position:relative;z-index:1;display:grid;place-items:center;width:24px;height:24px;border-radius:50%;border:2px solid var(--line,#d0d5dd);background:#fff;color:#fff;font-size:.7rem}
.concern-steps li.is-done>span{background:var(--primary);border-color:var(--primary)}
.concern-steps li.is-current{color:var(--ink)}
.concern-help{margin:12px 0 0;font-size:.85rem}
.empty-card{text-align:center}
@media(max-width:560px){.concern-item-top{flex-direction:column}}
</style>
@endsection
