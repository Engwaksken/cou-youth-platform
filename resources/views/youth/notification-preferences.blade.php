@extends('youth.layout')
@section('title', 'Settings | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>How should we <span class="scribble">reach you?</span></h1>
    <p>Choose what you hear about and where. You can change this any time.</p>
</section>

<form class="pref-form" method="POST" action="{{ route('youth.notification-preferences.update') }}">
    @csrf @method('PUT')

    <div data-tabset>
    <div class="tabset-list" role="tablist" aria-label="Notification settings">
        <button type="button" role="tab" id="pref-tab-where" aria-controls="pref-where" aria-selected="true"><i class="fas fa-paper-plane" aria-hidden="true"></i> Where you hear from us</button>
        <button type="button" role="tab" id="pref-tab-what" aria-controls="pref-what" aria-selected="false"><i class="fas fa-list-check" aria-hidden="true"></i> What you hear about</button>
        <button type="button" role="tab" id="pref-tab-when" aria-controls="pref-when" aria-selected="false"><i class="fas fa-moon" aria-hidden="true"></i> When you hear from us</button>
    </div>

    <section class="card pref-group tabset-panel" role="tabpanel" id="pref-where" aria-labelledby="pref-tab-where">
        <h2>Where</h2>
        @foreach([
            'in_app' => ['In the app', 'Updates show up in your feed here.', 'fa-bell'],
            'push' => ['Phone notifications', 'A ping on your phone, if your browser allows it.', 'fa-mobile-screen'],
            'email' => ['Email', 'Sent to the email address on your account.', 'fa-envelope'],
        ] as $field => [$label, $help, $icon])
            <label class="toggle-row">
                <span class="toggle-icon" aria-hidden="true"><i class="fas {{ $icon }}"></i></span>
                <span class="toggle-copy"><strong>{{ $label }}</strong><small>{{ $help }}</small></span>
                <input class="switch" type="checkbox" name="{{ $field }}" value="1" @checked($preferences->{$field})>
            </label>
        @endforeach
    </section>

    <section class="card pref-group tabset-panel" role="tabpanel" id="pref-what" aria-labelledby="pref-tab-what">
        <h2>What</h2>
        @foreach([
            'events' => ['Events', 'New events, reminders and changes.', 'fa-ticket'],
            'discipleship' => ['Courses & leadership', 'New courses, Bible study, and leadership academy updates.', 'fa-book-open'],
            'opportunities' => ['Opportunities', 'Ways to serve, lead and get involved.', 'fa-lightbulb'],
            'life_groups' => ['Life groups', 'News from the groups you belong to.', 'fa-people-group'],
            'donations' => ['Giving', 'Receipts and updates on what your giving supports.', 'fa-hand-holding-heart'],
            'missions' => ['Missions', 'Mission team news and updates on stories you share.', 'fa-hands-praying'],
            'general' => ['General news', 'Church news, new media, places to worship and other announcements.', 'fa-bullhorn'],
            'birthdays' => ['Birthday greeting', 'A greeting from your church on your birthday. Your birthday stays private.', 'fa-cake-candles'],
        ] as $field => [$label, $help, $icon])
            @continue($field === 'birthdays' && ! \Illuminate\Support\Facades\Schema::hasColumn('notification_preferences', 'birthdays'))
            <label class="toggle-row">
                <span class="toggle-icon" aria-hidden="true"><i class="fas {{ $icon }}"></i></span>
                <span class="toggle-copy"><strong>{{ $label }}</strong><small>{{ $help }}</small></span>
                <input class="switch" type="checkbox" name="{{ $field }}" value="1" @checked($preferences->{$field})>
            </label>
        @endforeach
    </section>

    <section class="card pref-group tabset-panel" role="tabpanel" id="pref-when" aria-labelledby="pref-tab-when">
        <h2>Quiet hours</h2>
        <label class="toggle-row">
            <span class="toggle-icon" aria-hidden="true"><i class="fas fa-moon"></i></span>
            <span class="toggle-copy"><strong>No phone notifications at night</strong><small>Updates still arrive in the app, just without a ping. Times are Uganda time.</small></span>
            <input class="switch" type="checkbox" name="quiet_hours" value="1" @checked($preferences->quiet_hours) data-quiet-toggle>
        </label>
        <div class="quiet-times" data-quiet-times @unless($preferences->quiet_hours) hidden @endunless>
            <label>From<input type="time" name="quiet_start" value="{{ old('quiet_start', $preferences->quiet_start ?: '21:00') }}"></label>
            <label>Until<input type="time" name="quiet_end" value="{{ old('quiet_end', $preferences->quiet_end ?: '07:00') }}"></label>
        </div>

        <h2>Emails</h2>
        <p class="pref-note">Only used when <strong>Email</strong> is switched on under "Where you hear from us".</p>
        <div class="choice-list">
            @foreach([
                'instant' => ['As they happen', 'An email whenever an update is sent by email.'],
                'daily' => ['Daily summary', "One email each morning with the past day's updates."],
                'weekly' => ['Weekly summary', "One email on Monday mornings with the past week's updates."],
            ] as $value => [$label, $help])
                <label class="choice-row">
                    <input type="radio" name="email_frequency" value="{{ $value }}" @checked(old('email_frequency', $preferences->email_frequency ?: 'instant') === $value)>
                    <span class="toggle-copy"><strong>{{ $label }}</strong><small>{{ $help }}</small></span>
                </label>
            @endforeach
        </div>
    </section>

    </div>

    <div class="form-actions">
        <a class="btn btn-ghost" href="{{ route('youth.notifications') }}">Cancel</a>
        <button class="btn btn-primary" type="submit"><i class="fas fa-check"></i> Save</button>
    </div>
</form>

<style>
.pref-form{max-width:46rem;display:grid;gap:18px}
.pref-group{padding:8px 20px}
.pref-group h2{font-size:1.05rem;margin:12px 0 2px}
.toggle-row{display:flex;align-items:center;gap:12px;padding:11px 0;cursor:pointer}
.toggle-row+.toggle-row{border-top:1px solid var(--line)}
.toggle-icon{width:34px;height:34px;flex:0 0 34px;border-radius:12px;display:grid;place-items:center;background:var(--paper-2);color:var(--primary)}
.toggle-copy{flex:1;min-width:0}
.toggle-copy strong,.toggle-copy small{display:block}
.toggle-copy small{color:var(--muted);margin-top:2px}
.switch{appearance:none;-webkit-appearance:none;flex:0 0 auto;width:52px!important;height:30px!important;min-height:0!important;margin:0;padding:0!important;border-radius:999px;border:var(--bw) solid var(--edge);background:var(--paper-2);position:relative;cursor:pointer;transition:background .2s ease}
.switch::after{content:'';position:absolute;top:3px;left:3px;width:21px;height:21px;border-radius:50%;background:#fff;border:var(--bw) solid var(--edge);transition:transform .2s cubic-bezier(.22,1,.36,1)}
.switch:checked{background:var(--leaf)}
.switch:checked::after{transform:translateX(22px)}
.switch:focus-visible{outline:3px solid var(--sun);outline-offset:2px}
.form-actions{display:flex;justify-content:flex-end;gap:10px}
.quiet-times{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;padding:4px 0 12px 46px}
.quiet-times[hidden]{display:none}
.quiet-times label{display:grid;gap:6px;font-weight:700;font-size:.875rem}
.pref-note{margin:0 0 6px;color:var(--muted);font-size:.875rem}
.choice-list{display:grid;padding-bottom:8px}
.choice-row{display:flex;align-items:center;gap:12px;padding:10px 0;cursor:pointer}
.choice-row+.choice-row{border-top:1px solid var(--line)}
.choice-row input{width:20px;height:20px;flex:0 0 20px;margin:0 7px;accent-color:var(--leaf)}
@media(max-width:560px){.quiet-times{padding-left:0}}
@media(max-width:560px){.form-actions .btn{flex:1}}
</style>
@include('partials.tabs')
<script>
document.querySelectorAll('[data-quiet-toggle]').forEach(function (toggle) {
    var times = document.querySelector('[data-quiet-times]');
    toggle.addEventListener('change', function () { if (times) times.hidden = !toggle.checked; });
});
</script>
@endsection
