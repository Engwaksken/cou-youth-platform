@extends('youth.layout')
@section('title', 'My Profile | COU Youth')
@section('youth_content')
@php
    $ageLabels = ['teen' => 'Teens', 'youth' => 'Youth', 'young_adult' => 'Young adults'];
    $initials = \Illuminate\Support\Str::of(auth()->user()->name)->trim()->explode(' ')->filter()->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $photoUrl = auth()->user()->photoUrl();
    // Open the tab that has a problem after a failed save.
    $tabErrors = [
        'basics' => $errors->hasAny(['date_of_birth', 'diocese_id', 'organisation_unit_id', 'school_institution', 'phone', 'photo', 'remove_photo']),
        'interests' => $errors->hasAny(['interests', 'talents', 'skills', 'ministry_interests']),
        'privacy' => $errors->has('profile_public'),
    ];
    $openTab = array_key_first(array_filter($tabErrors)) ?? 'basics';
    $securityErrors = $errors->hasAny(['current_password', 'password', 'password_confirmation']);
    $profileErrors = in_array(true, $tabErrors, true);
    $openAccountTab = $securityErrors ? 'security' : ($profileErrors ? 'edit' : 'overview');
    $me = auth()->user();
    $ageLabel = $profile?->age_category ? ($ageLabels[$profile->age_category] ?? ucfirst(str_replace('_', ' ', $profile->age_category))) : null;
    $activity = $activity ?? ['groups' => 0, 'courses' => 0, 'events' => 0, 'certificates' => 0];
    $about = [
        'Things I love' => ['fa-heart', $profile?->interests ?? []],
        'Gifts & talents' => ['fa-star', $profile?->talents ?? []],
        'Skills' => ['fa-screwdriver-wrench', $profile?->skills ?? []],
        "Where I'd like to serve" => ['fa-hands-helping', $profile?->ministry_interests ?? []],
    ];
    $hasAbout = collect($about)->contains(fn ($row) => count(array_filter($row[1])) > 0);
    $maskEmail = function (?string $email): ?string {
        if (! $email || ! str_contains($email, '@')) return $email;
        [$local, $domain] = explode('@', $email, 2);
        return mb_substr($local, 0, 2).str_repeat('•', max(1, min(6, mb_strlen($local) - 2))).'@'.$domain;
    };
    // Simple completeness score so members know what's missing.
    $checks = [
        'Profile photo' => (bool) $photoUrl,
        'Birthday' => (bool) $profile?->date_of_birth,
        'Diocese' => (bool) $profile?->diocese_id,
        'Local church' => (bool) $profile?->organisation_unit_id,
        'School or work' => (bool) $profile?->school_institution,
        'Interests' => count($profile?->interests ?? []) > 0,
        'Verified contact' => $me->hasVerifiedContact(),
    ];
    $completeness = (int) round(collect($checks)->filter()->count() / count($checks) * 100);
@endphp
<section class="card pf-card">
    <div class="pf-cover" aria-hidden="true"></div>
    <div class="pf-main">
        <span class="big-avatar" aria-hidden="true">@if($photoUrl)<img src="{{ $photoUrl }}" alt="">@elseif($initials){{ $initials }}@else<i class="fas fa-user"></i>@endif</span>
        <div class="pf-identity">
            <h1>{{ $me->name }}</h1>
            <p class="pf-headline">
                @if($profile?->school_institution)<span><i class="fas fa-graduation-cap" aria-hidden="true"></i> {{ $profile->school_institution }}</span>@endif
                @if($profile?->organisationUnit)<span><i class="fas fa-church" aria-hidden="true"></i> {{ $profile->organisationUnit->name }}</span>@endif
                @if($profile?->diocese)<span><i class="fas fa-location-dot" aria-hidden="true"></i> {{ $profile->diocese->name }}</span>@endif
            </p>
            <div class="pf-badges">
                @if($ageLabel)<span class="badge">{{ $ageLabel }}</span>@endif
                @if($me->hasVerifiedEmailAddress())<span class="badge badge-good"><i class="fas fa-circle-check" aria-hidden="true"></i> Email verified</span>@endif
                @if($me->hasVerifiedPhone())<span class="badge badge-good"><i class="fas fa-circle-check" aria-hidden="true"></i> Phone verified</span>@endif
                @if($profile?->profile_public && $profile?->age_category !== 'teen')<span class="badge badge-sun"><i class="fas fa-address-book" aria-hidden="true"></i> In the Youth Directory</span>@endif
                <span class="pf-since">Member since {{ $me->created_at?->format('F Y') }}</span>
            </div>
        </div>
        <div class="pf-actions">
            <button type="button" class="btn btn-primary" data-open-tab="account-panel-profile"><i class="fas fa-pen" aria-hidden="true"></i> Edit profile</button>
            <a class="btn btn-light" href="{{ route('youth.messages') }}"><i class="fas fa-envelope" aria-hidden="true"></i> Messages</a>
        </div>
    </div>
</section>

@if($errors->any() && old('_form') !== 'compose')
    <div class="form-errors" role="alert"><strong>A couple of things to fix:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div data-tabset class="account-tabset">
    <div class="tabset-list" role="tablist" aria-label="Account settings">
        <button type="button" role="tab" id="account-tab-overview" aria-controls="account-panel-overview" aria-selected="{{ $openAccountTab === 'overview' ? 'true' : 'false' }}"><i class="fas fa-id-badge" aria-hidden="true"></i> Overview</button>
        <button type="button" role="tab" id="account-tab-profile" aria-controls="account-panel-profile" aria-selected="{{ $openAccountTab === 'edit' ? 'true' : 'false' }}"><i class="fas fa-pen" aria-hidden="true"></i> Edit profile</button>
        <button type="button" role="tab" id="account-tab-security" aria-controls="security" aria-selected="{{ $openAccountTab === 'security' ? 'true' : 'false' }}"><i class="fas fa-shield-halved" aria-hidden="true"></i> Security</button>
    </div>

    <section class="tabset-panel" role="tabpanel" id="account-panel-overview" aria-labelledby="account-tab-overview">
        <div class="pf-grid">
            <div class="pf-col">
                <section class="card pf-section">
                    <h2>About</h2>
                    @if($hasAbout)
                        @foreach($about as $heading => [$icon, $values])
                            @if(count(array_filter($values)))
                                <div class="pf-about-row">
                                    <h3><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $heading }}</h3>
                                    <ul class="pf-tags">@foreach(array_filter($values) as $value)<li>{{ $value }}</li>@endforeach</ul>
                                </div>
                            @endif
                        @endforeach
                    @else
                        <p class="muted">Tell others what you love, your gifts and where you'd like to serve. It helps us point you to the right groups, courses and teams.</p>
                        <button type="button" class="btn btn-light" data-open-tab="account-panel-profile" data-open-inner="profile-interests"><i class="fas fa-plus" aria-hidden="true"></i> Add interests</button>
                    @endif
                </section>

                <section class="card pf-section">
                    <h2>Activity</h2>
                    <div class="pf-stats">
                        <a href="{{ route('youth.life-groups') }}"><strong>{{ $activity['groups'] }}</strong><span>{{ \Illuminate\Support\Str::plural('Life group', $activity['groups']) }}</span></a>
                        <a href="{{ route('youth.learning') }}"><strong>{{ $activity['courses'] }}</strong><span>{{ \Illuminate\Support\Str::plural('Course', $activity['courses']) }}</span></a>
                        <a href="{{ route('youth.events') }}"><strong>{{ $activity['events'] }}</strong><span>{{ \Illuminate\Support\Str::plural('Event', $activity['events']) }}</span></a>
                        <a href="{{ route('youth.certificates') }}"><strong>{{ $activity['certificates'] }}</strong><span>{{ \Illuminate\Support\Str::plural('Certificate', $activity['certificates']) }}</span></a>
                    </div>
                </section>
            </div>

            <div class="pf-col">
                <section class="card pf-section">
                    <h2>Profile strength</h2>
                    <div class="pf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $completeness }}" aria-label="Profile complete"><i style="width:{{ $completeness }}%"></i></div>
                    <p class="pf-meter-label"><strong>{{ $completeness }}%</strong> complete</p>
                    @php($missing = collect($checks)->reject()->keys())
                    @if($missing->isNotEmpty())<p class="muted pf-missing">Still to add: {{ $missing->implode(', ') }}.</p>@endif
                </section>

                <section class="card pf-section">
                    <h2>Details</h2>
                    <dl class="pf-details">
                        <div><dt>Email</dt><dd>{{ $maskEmail($me->email) ?: 'Not added' }}</dd></div>
                        <div><dt>Phone</dt><dd>{{ $maskedPhone ?: 'Not added' }}</dd></div>
                        <div><dt>Local church</dt><dd>{{ $profile?->organisationUnit?->name ?: 'Not chosen' }}</dd></div>
                        <div><dt>Diocese</dt><dd>{{ $profile?->diocese?->name ?: 'Not chosen' }}</dd></div>
                        <div><dt>Age group</dt><dd>{{ $ageLabel ?: 'Not set' }}</dd></div>
                        <div><dt>Visibility</dt><dd>{{ $profile?->profile_public && $profile?->age_category !== 'teen' ? 'Listed in the Youth Directory' : 'Private' }}</dd></div>
                    </dl>
                    <p class="muted pf-private"><i class="fas fa-lock" aria-hidden="true"></i> Only you can see your email, phone and birthday.</p>
                </section>
            </div>
        </div>
    </section>

    <section class="tabset-panel" role="tabpanel" id="account-panel-profile" aria-labelledby="account-tab-profile">
<form class="profile-form" method="POST" action="{{ route('youth.profile.update') }}" enctype="multipart/form-data">
    @csrf @method('PUT')

    <div data-tabset>
    <div class="tabset-list" role="tablist" aria-label="Profile sections">
        @foreach(['basics' => ['fa-id-card', 'The basics'], 'interests' => ['fa-heart', "What you're into"], 'privacy' => ['fa-lock', 'Privacy']] as $key => [$icon, $label])
            <button type="button" role="tab" id="profile-tab-{{ $key }}" data-tab="{{ $key }}" aria-controls="profile-{{ $key }}" aria-selected="{{ $openTab === $key ? 'true' : 'false' }}">
                <i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                @if($tabErrors[$key])<span class="tab-flag" aria-label="Needs attention"></span>@endif
            </button>
        @endforeach
    </div>

    <section class="card form-block tabset-panel" role="tabpanel" id="profile-basics" aria-labelledby="profile-tab-basics">
        <h2>The basics</h2>
        <div class="form-grid">
            <label class="span-2">Profile photograph <span class="optional">(optional)</span>
                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                <small>JPG, PNG or WebP, up to 2 MB. Your photo is only shown where your profile is visible.</small>
                @if($photoUrl)<span class="remove-photo"><input type="checkbox" name="remove_photo" value="1"> Remove my current photo</span>@endif
            </label>
            <label>Birthday
                <input type="date" name="date_of_birth" value="{{ old('date_of_birth', optional($profile?->date_of_birth)->format('Y-m-d')) }}" required>
                <small>We use this to show you the right age group. It's never shown publicly.</small>
            </label>
            <label>Your diocese
                <select name="diocese_id" required>
                    <option value="">Choose your Church of Uganda diocese</option>
                    @foreach($dioceses as $diocese)<option value="{{ $diocese->id }}" @selected((string) old('diocese_id', $profile?->diocese_id) === (string) $diocese->id)>{{ $diocese->name }}</option>@endforeach
                </select>
            </label>
            <label>Your local church
                <select name="organisation_unit_id" id="profile-local-church">
                    <option value="">Choose your local church</option>
                    @foreach($units as $unit)<option value="{{ $unit->id }}" data-diocese="{{ $unit->diocese_id }}" @selected((string) old('organisation_unit_id', $profile?->organisation_unit_id) === (string) $unit->id)>{{ $unit->name }}</option>@endforeach
                </select>
                <small>Churches are filtered by the diocese you selected.</small>
            </label>
            <label>Mobile number <span class="optional">(optional)</span>
                @if($user->hasVerifiedPhone())
                    <input type="tel" value="{{ $user->phone }}" readonly aria-describedby="profile-phone-help">
                    <small id="profile-phone-help"><i class="fas fa-circle-check" aria-hidden="true"></i> Verified.@if(in_array('phone', (array) config('cou_auth.verification.channels', ['email', 'phone']), true)) <a href="{{ route('verify.show', ['method' => 'phone', 'change' => 1]) }}">Change number</a>@endif</small>
                @else
                    <input type="tel" name="phone" maxlength="40" value="{{ old('phone', $user->phone) }}" placeholder="0772 123456" autocomplete="tel" @error('phone') aria-invalid="true" @enderror>
                    @error('phone')<small class="field-error">{{ $message }}</small>@else<small>Used to reach you about events and to sign in once verified. Never shown publicly.</small>@enderror
                @endif
            </label>
            <label>School, college or work
                <input type="text" name="school_institution" maxlength="190" value="{{ old('school_institution', $profile?->school_institution) }}" placeholder="e.g. Makerere University, Gayaza High School, or where you work">
            </label>
        </div>
    </section>

    <section class="card form-block tabset-panel" role="tabpanel" id="profile-interests" aria-labelledby="profile-tab-interests">
        <h2>What you're into</h2>
        <p class="muted">Separate things with commas. This helps us point you to the right groups, courses and ways to serve.</p>
        <div class="form-grid">
            <label class="span-2">Things you love
                <input type="text" name="interests" value="{{ old('interests', implode(', ', $profile?->interests ?? [])) }}" placeholder="Music, football, tech, fashion, business">
            </label>
            <label>Gifts &amp; talents
                <input type="text" name="talents" value="{{ old('talents', implode(', ', $profile?->talents ?? [])) }}" placeholder="Singing, drumming, speaking">
            </label>
            <label>Skills
                <input type="text" name="skills" value="{{ old('skills', implode(', ', $profile?->skills ?? [])) }}" placeholder="Design, coding, photography">
            </label>
            <label class="span-2">Where you'd like to serve
                <input type="text" name="ministry_interests" value="{{ old('ministry_interests', implode(', ', $profile?->ministry_interests ?? [])) }}" placeholder="Worship team, outreach, Sunday school, media">
            </label>
        </div>
    </section>

    <section class="card form-block tabset-panel" role="tabpanel" id="profile-privacy" aria-labelledby="profile-tab-privacy">
        <h2>Privacy</h2>
        <label class="privacy-option">
            <input class="switch" type="checkbox" name="profile_public" value="1" @checked(old('profile_public', $profile?->profile_public))>
            <span><strong>Let other members see my profile</strong><small>Only in approved community spaces. Your birthday, email and phone always stay private.</small></span>
        </label>
    </section>
    </div>

    <div class="form-actions">
        <a class="btn btn-ghost" href="{{ route('youth.dashboard') }}">Cancel</a>
        <button class="btn btn-primary" type="submit"><i class="fas fa-check"></i> Save changes</button>
    </div>
</form>
    </section>

    <section class="tabset-panel" role="tabpanel" id="security" aria-labelledby="account-tab-security">
        @include('auth.partials.security-panel')
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // "Edit profile" buttons switch to the edit tab, optionally to one of its sections.
    const openTab = (id, inner) => {
        document.querySelector('[role=tab][aria-controls="' + id + '"]')?.click();
        if (inner) document.querySelector('[role=tab][aria-controls="' + inner + '"]')?.click();
        document.querySelector('.account-tabset')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    document.querySelectorAll('[data-open-tab]').forEach(b => b.addEventListener('click', () => openTab(b.dataset.openTab, b.dataset.openInner)));
    // Links such as /profile#profile-privacy open the matching section of the edit form.
    const hash = decodeURIComponent(location.hash.slice(1));
    if (hash.startsWith('profile-') && document.getElementById(hash)) setTimeout(() => openTab('account-panel-profile', hash), 0);
 = document.querySelector('[name="diocese_id"]');
    const church = document.getElementById('profile-local-church');
    if (!diocese || !church) return;
    const filterChurches = reset => {
        const selectedDiocese = diocese.value;
        if (reset) church.value = '';
        [...church.options].forEach(option => {
            if (!option.value) return;
            option.hidden = option.dataset.diocese !== selectedDiocese;
            option.disabled = option.hidden;
        });
        if (church.selectedOptions[0]?.disabled) church.value = '';
    };
    filterChurches(false);
    diocese.addEventListener('change', () => filterChurches(true));
});
</script>

<style>
.profile-form .field-error{color:#b42318;font-weight:600}
.pf-card{padding:0!important;overflow:hidden;margin:2px 0 18px}
.pf-cover{height:120px;background:linear-gradient(120deg,var(--primary) 0%,var(--secondary) 70%,var(--sun) 140%)}
.pf-main{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:20px;align-items:end;padding:0 24px 22px;margin-top:-44px}
.pf-identity h1{font-size:clamp(1.5rem,3vw,2rem);margin:0 0 4px;letter-spacing:-.03em;line-height:1.1}
.pf-headline{display:flex;flex-wrap:wrap;gap:6px 16px;margin:0 0 10px;color:var(--ink-soft);font-weight:600;font-size:.92rem}
.pf-headline i{color:var(--primary);margin-right:4px}
.pf-badges{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.pf-since{font-size:.82rem;color:var(--muted)}
.pf-actions{display:flex;gap:10px;flex-wrap:wrap}
.pf-grid{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:18px;align-items:start}
.pf-col{display:grid;gap:18px}
.pf-section{padding:20px!important}
.pf-section h2{font-size:1.05rem;margin:0 0 14px}
.pf-about-row+.pf-about-row{margin-top:16px;padding-top:16px;border-top:1px solid var(--line)}
.pf-about-row h3{font-size:.82rem;font-weight:800;color:var(--muted);text-transform:uppercase;letter-spacing:.05em;margin:0 0 8px}
.pf-about-row h3 i{color:var(--primary);margin-right:4px}
.pf-tags{list-style:none;display:flex;flex-wrap:wrap;gap:8px;margin:0;padding:0}
.pf-tags li{padding:5px 12px;border-radius:999px;background:var(--primary-soft);color:var(--ink);font-size:.86rem;font-weight:650}
.pf-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
.pf-stats a{display:flex;flex-direction:column;align-items:center;padding:14px 8px;border-radius:14px;background:var(--surface-soft);text-align:center;transition:background .15s ease}
.pf-stats a:hover{background:var(--primary-soft)}
.pf-stats strong{font-family:var(--font-display);font-size:1.6rem;line-height:1}
.pf-stats span{margin-top:4px;font-size:.78rem;color:var(--muted);font-weight:650}
.pf-meter{height:10px;border-radius:999px;background:var(--paper-2);overflow:hidden}
.pf-meter i{display:block;height:100%;border-radius:inherit;background:var(--leaf)}
.pf-meter-label{margin:8px 0 0}.pf-missing{margin:6px 0 0;font-size:.86rem}
.pf-details{display:grid;gap:0;margin:0}
.pf-details div{display:grid;grid-template-columns:7.5rem minmax(0,1fr);gap:10px;padding:10px 0;border-top:1px solid var(--line)}
.pf-details div:first-child{border-top:0;padding-top:0}
.pf-details dt{color:var(--muted);font-size:.86rem;font-weight:650}
.pf-details dd{margin:0;font-weight:650;overflow-wrap:anywhere}
.pf-private{margin:12px 0 0;font-size:.82rem}
@media(max-width:900px){.pf-grid{grid-template-columns:1fr}}
@media(max-width:700px){.pf-main{grid-template-columns:1fr;justify-items:start;gap:12px;padding:0 16px 18px}.pf-actions{width:100%}.pf-actions .btn{flex:1}.pf-stats{grid-template-columns:repeat(2,1fr)}.pf-cover{height:96px}}
.big-avatar{width:96px;height:96px;flex:0 0 96px;border-radius:24px;border-width:4px!important;border-color:#fff!important;font-size:2rem!important;display:grid;place-items:center;background:var(--sun);border:var(--bw) solid var(--edge);font-family:var(--font-display);font-size:1.4rem;font-weight:800;color:var(--ink);transform:rotate(calc(-5deg * var(--tilt)));box-shadow:var(--pop)}
.big-avatar img{width:100%;height:100%;object-fit:cover;border-radius:inherit}
.optional{font-size:.82rem;color:var(--muted);font-weight:500}.remove-photo{display:flex;flex-direction:row!important;align-items:center;gap:8px;font-size:.85rem}.remove-photo input{width:auto}
.profile-form{max-width:52rem;display:grid;gap:18px}
.profile-form [data-tabset]{min-width:0}
.account-tabset>.tabset-list{margin-bottom:18px}.account-tabset>.tabset-panel[hidden]{display:none}.account-tabset>.tabset-panel{min-width:0}
.form-block{padding:18px}
.form-block h2{font-size:1.1rem;margin:0 0 4px}
.form-block>p{margin:0 0 14px}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:12px}
.form-grid label{display:flex;flex-direction:column;gap:6px;font-weight:700;color:var(--ink)}
.form-grid small{font-weight:500;color:var(--muted)}
.form-grid input,.form-grid select{border:1.5px solid var(--line);border-radius:12px!important;background:#fff;color:var(--ink);padding-inline:12px}
.form-grid input:focus,.form-grid select:focus{border-color:var(--edge-strong);box-shadow:0 0 0 4px var(--sun-soft);outline:none}
.span-2{grid-column:span 2}
.privacy-option{display:flex;gap:14px;align-items:center;margin-top:12px;padding:16px;border-radius:16px;background:var(--surface-soft);cursor:pointer}
.privacy-option strong,.privacy-option small{display:block}
.privacy-option small{color:var(--muted);margin-top:2px}
.switch{appearance:none;-webkit-appearance:none;flex:0 0 auto;width:52px!important;height:30px!important;min-height:0!important;margin:0;padding:0!important;border-radius:999px;border:var(--bw) solid var(--edge);background:var(--paper-2);position:relative;cursor:pointer;transition:background .2s ease}
.switch::after{content:'';position:absolute;top:3px;left:3px;width:21px;height:21px;border-radius:50%;background:#fff;border:var(--bw) solid var(--edge);transition:transform .2s cubic-bezier(.22,1,.36,1)}
.switch:checked{background:var(--leaf)}
.switch:checked::after{transform:translateX(22px)}
.switch:focus-visible{outline:3px solid var(--sun);outline-offset:2px}
.form-actions{display:flex;justify-content:flex-end;gap:10px}
.form-errors{max-width:52rem;margin:0 0 18px;padding:14px 18px;border:1.5px solid var(--coral);background:var(--coral-soft);color:var(--ink);border-radius:16px}
.form-errors ul{margin:6px 0 0}
@media(max-width:700px){.form-grid{grid-template-columns:1fr}.span-2{grid-column:auto}.big-avatar{width:80px;height:80px;flex-basis:80px}.form-actions .btn{flex:1}}
</style>
@include('partials.tabs')
@endsection
