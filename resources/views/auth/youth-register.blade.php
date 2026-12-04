@extends('public.layout')

@section('title', 'Create Account | COU Youth')

@section('content')
@php($brand = app(\App\Services\Branding\BrandingService::class)->data())

<section class="register-page" aria-labelledby="register-title">
    <div class="register-shell">
        <div class="register-card">
            <div class="register-brand">
                @if(!empty($brand['logo_url']))
                    <img src="{{ $brand['logo_url'] }}" alt="{{ $brand['short_name'] ?? 'COU Youth' }} logo" class="register-logo">
                @else
                    <div class="register-logo-fallback" aria-hidden="true"><i class="fas fa-church"></i></div>
                @endif
            </div>

            <div class="register-heading">
                <h1 id="register-title">Join the family</h1>
                <p>Free, and it takes about two minutes.</p>
            </div>

            @if($errors->any())
                <div class="register-alert" role="alert">
                    <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                    <div>
                        <strong>Almost there. A couple of things to fix:</strong>
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <div class="register-tabs" role="tablist" aria-label="Registration steps">
                <button type="button" class="register-tab is-active" id="account-tab" data-tab-target="account-panel" role="tab" aria-selected="true" aria-controls="account-panel">
                    <span>1</span> Account
                </button>
                <button type="button" class="register-tab" id="profile-tab" data-tab-target="profile-panel" role="tab" aria-selected="false" aria-controls="profile-panel">
                    <span>2</span> Profile
                </button>
                <button type="button" class="register-tab" id="guardian-tab" data-tab-target="guardian-panel" role="tab" aria-selected="false" aria-controls="guardian-panel">
                    <span>3</span> Guardian
                </button>
            </div>

            <form method="post" action="{{ route('register.store') }}" id="registrationForm">
                @csrf

                <section class="register-panel is-active" id="account-panel" role="tabpanel" aria-labelledby="account-tab">
                    <div class="register-grid one-column">
                        <div class="form-field">
                            <label for="name">Full name</label>
                            <input id="name" class="field" name="name" value="{{ old('name') }}" placeholder="First and last name" required autocomplete="name">
                        </div>

                        <div class="form-field">
                            <label for="email">Email address</label>
                            <input id="email" class="field" type="email" name="email" value="{{ old('email') }}" placeholder="you@example.com" required autocomplete="email">
                        </div>

                        <div class="form-field">
                            @php($phoneOnly = config('cou_auth.require_phone_verification') && (array) config('cou_auth.verification.channels') === ['phone'])
                            <label for="phone">Mobile number @unless($phoneOnly)<span style="font-weight:400;opacity:.7">(optional)</span>@endunless</label>
                            <input id="phone" class="field" type="tel" name="phone" value="{{ old('phone') }}" placeholder="e.g. 0772 123456" @if($phoneOnly) required @endif autocomplete="tel">
                            <small>{{ config('cou_auth.verification.default_channel') === 'phone' || $phoneOnly ? 'We will text you a 6-digit code to verify it.' : "We'll email you a code to verify your account. You can verify this number later too." }}</small>
                        </div>

                        <div class="form-field">
                            <label for="password">Password</label>
                            <input id="password" class="field" type="password" name="password" placeholder="8+ characters, with a capital and a number" required autocomplete="new-password">
                            <small>Use at least 8 characters with upper/lowercase letters and a number.</small>
                        </div>

                        <div class="form-field">
                            <label for="password_confirmation">Confirm password</label>
                            <input id="password_confirmation" class="field" type="password" name="password_confirmation" placeholder="Type it again" required autocomplete="new-password" aria-describedby="passwordMatchHint">
                            <small id="passwordMatchHint" class="password-match" aria-live="polite"></small>
                        </div>
                    </div>

                    <div class="register-actions end">
                        <button type="button" class="btn btn-primary" id="nextToProfile">
                            Continue <i class="fas fa-arrow-right" aria-hidden="true"></i>
                        </button>
                    </div>
                </section>

                <section class="register-panel" id="profile-panel" role="tabpanel" aria-labelledby="profile-tab" hidden>
                    <div class="register-grid one-column">
                        <div class="form-field">
                            <label for="date_of_birth">Date of birth</label>
                            <input id="date_of_birth" class="field" type="date" name="date_of_birth" value="{{ old('date_of_birth') }}" placeholder="Select your date of birth" required autocomplete="bday">
                        </div>

                        <div class="form-field">
                            <label for="diocese_id">Church of Uganda diocese</label>
                            <select id="diocese_id" class="field" name="diocese_id" required>
                                <option value="">Select your diocese</option>
                                @foreach($dioceses as $diocese)
                                    <option value="{{ $diocese->id }}" @selected((string) old('diocese_id') === (string) $diocese->id)>{{ $diocese->name }}</option>
                                @endforeach
                            </select>
                            <small>The diocese your church belongs to.</small>
                        </div>

                        <div class="form-field">
                            <label for="register-church">Local church <span class="optional">(optional)</span></label>
                            @include('partials.church-picker', [
                                'id' => 'register-church',
                                'churches' => $churches,
                                'dioceseSelect' => '#diocese_id',
                                'selectedChurch' => old('organisation_unit_id'),
                                'otherChurch' => old('other_church_name'),
                                'selectClass' => 'field',
                                'inputClass' => 'field',
                            ])
                        </div>

                        <div class="form-field">
                            <label for="school_institution">School / institution</label>
                            <input id="school_institution" class="field" name="school_institution" value="{{ old('school_institution') }}" placeholder="School, college, university or work">
                        </div>
                    </div>

                    <div class="register-actions split">
                        <button type="button" class="btn btn-outline" id="backToAccount">
                            <i class="fas fa-arrow-left" aria-hidden="true"></i> Back
                        </button>
                        <button type="button" class="btn btn-primary" id="nextToGuardian">
                            Continue <i class="fas fa-arrow-right" aria-hidden="true"></i>
                        </button>
                    </div>
                </section>

                <section class="register-panel" id="guardian-panel" role="tabpanel" aria-labelledby="guardian-tab" hidden>
                    <div class="guardian-intro">
                        <i class="fas fa-shield-heart" aria-hidden="true"></i>
                        <div>
                            <strong>Guardian details for ages 13 to 17</strong>
                            <p>These fields are optional for users aged 18 and above.</p>
                        </div>
                    </div>

                    <div class="register-grid">
                        <div class="form-field">
                            <label for="guardian_name">Guardian name</label>
                            <input id="guardian_name" class="field" name="guardian_name" value="{{ old('guardian_name') }}" placeholder="Enter guardian's full name">
                        </div>

                        <div class="form-field">
                            <label for="guardian_relationship">Relationship</label>
                            <input id="guardian_relationship" class="field" name="guardian_relationship" value="{{ old('guardian_relationship') }}" placeholder="Parent, guardian or relative">
                        </div>

                        <div class="form-field">
                            <label for="guardian_phone">Guardian phone</label>
                            <input id="guardian_phone" class="field" type="tel" name="guardian_phone" value="{{ old('guardian_phone') }}" placeholder="e.g. +256 7XX XXX XXX" autocomplete="tel">
                            <small>We will text them a link and code to confirm consent.</small>
                        </div>

                        <div class="form-field">
                            <label for="guardian_email">Guardian email</label>
                            <input id="guardian_email" class="field" type="email" name="guardian_email" value="{{ old('guardian_email') }}" placeholder="Enter guardian email address" autocomplete="email">
                        </div>
                    </div>

                    <label class="consent-row">
                        <input type="checkbox" name="guardian_confirmed" value="1" @checked(old('guardian_confirmed'))>
                        <span>I confirm the guardian has consented to this youth account where required.</span>
                    </label>

                    <div class="register-actions split">
                        <button type="button" class="btn btn-outline" id="backToProfile">
                            <i class="fas fa-arrow-left" aria-hidden="true"></i> Back
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-user-plus" aria-hidden="true"></i> Create Account
                        </button>
                    </div>
                </section>
            </form>

            <div class="register-login-link">
                Already registered? <a href="{{ route('login') }}">Sign in</a>
            </div>
        </div>
    </div>
</section>

<style>
    .register-page {
        min-height: calc(100vh - 150px);
        padding: 34px 18px 46px;
        background: #f8f7fc;
    }

    .register-shell { width: min(100%, 620px); margin: 0 auto; }

    .register-card {
        background: #fff;
        border: 1px solid #e4e7ec;
        border-radius: 10px;
        padding: 28px;
        box-shadow: 0 18px 50px rgba(16, 24, 40, .08);
    }

    .register-brand {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        margin-bottom: 18px;
    }

    .register-logo,
    .register-logo-fallback {
        width: 68px;
        height: 68px;
        margin-bottom: 10px;
    }

    .register-logo { object-fit: contain; }

    .register-logo-fallback {
        display: flex;
        align-items: center;
        justify-content: center;
        background: #fff;
        color: var(--primary);
        border: 1px solid #e4e7ec;
        border-radius: 10px;
        font-size: 1.75rem;
    }

    .register-brand strong { color: #182230; font-size: 1.25rem; }
    .register-brand span { margin-top: 5px; color: #667085; font-size: .9rem; }

    .register-heading { text-align: center; margin-bottom: 22px; }
    .register-heading h1 { margin: 0; color: #182230; font-size: clamp(1.7rem, 4vw, 2rem); }
    .register-heading p { margin: 8px 0 0; color: #667085; }

    .register-alert {
        display: flex;
        gap: 10px;
        align-items: flex-start;
        margin-bottom: 18px;
        padding: 12px 14px;
        border: 1px solid #fecaca;
        border-radius: 10px;
        background: #fef2f2;
        color: #991b1b;
    }

    .register-alert ul { margin: 6px 0 0; padding-left: 18px; }

    .register-tabs {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 6px;
        margin-bottom: 22px;
        padding: 5px;
        border-radius: 10px;
        background: #f2f4f7;
    }

    .register-tab {
        min-height: 44px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        border: 0;
        border-radius: 8px;
        background: transparent;
        color: #667085;
        font: inherit;
        font-size: .88rem;
        font-weight: 800;
        cursor: pointer;
    }

    .register-tab span {
        width: 22px;
        height: 22px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: #fff;
        border: 1px solid #d0d5dd;
        font-size: .74rem;
    }

    .register-tab.is-active { background: var(--primary); color: #fff; }
    .register-tab.is-active span { color: var(--primary); border-color: #fff; }
    .register-panel[hidden] { display: none !important; }

    .register-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .register-grid.one-column { grid-template-columns: 1fr; }

    .form-field label {
        display: block;
        margin-bottom: 7px;
        color: #344054;
        font-size: .92rem;
        font-weight: 700;
    }

    .field {
        display: block;
        width: 100%;
        min-height: var(--control-height);
        padding: 8px 12px;
        border: 1px solid #d0d5dd;
        border-radius: 10px;
        background: #fff;
        color: #182230;
        font: inherit;
        outline: none;
        transition: border-color .2s ease, box-shadow .2s ease;
    }

    .field::placeholder { color: #98a2b3; }
    .field:focus { border-color: var(--primary); box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 13%, transparent); }
    .form-field small { display: block; margin-top: 6px; color: #667085; line-height: 1.4; }
    .form-field small.password-match:empty { display: none; }
    .form-field small.password-match.is-match { color: #067647; font-weight: 600; }
    .form-field small.password-match.is-mismatch { color: #b42318; font-weight: 600; }
    .field.is-mismatch { border-color: #b42318 !important; }

    .guardian-intro {
        display: flex;
        gap: 12px;
        align-items: flex-start;
        margin-bottom: 18px;
        padding: 13px 14px;
        border-radius: 10px;
        background: color-mix(in srgb, var(--primary) 7%, white);
        color: #344054;
    }

    .guardian-intro > i { margin-top: 3px; color: var(--primary); }
    .guardian-intro p { margin: 4px 0 0; color: #667085; font-size: .9rem; }

    .consent-row {
        display: flex;
        gap: 9px;
        align-items: flex-start;
        margin: 18px 0;
        color: #475467;
        line-height: 1.45;
    }

    .consent-row input { margin-top: 3px; accent-color: var(--primary); }

    .register-actions { display: flex; align-items: center; gap: 10px; margin-top: 22px; }
    .register-actions.end { justify-content: flex-end; }
    .register-actions.split { justify-content: space-between; }
    .register-actions .btn { min-height: var(--control-height); border-radius: 8px; justify-content: center; }

    .btn-outline { border: 1px solid var(--primary); background: #fff; color: var(--primary); }
    .btn-outline:hover,
    .btn-outline:focus-visible { background: var(--secondary); border-color: var(--secondary); color: #fff; }

    .register-login-link { margin-top: 22px; text-align: center; color: #667085; font-size: .92rem; }
    .register-login-link a { color: var(--primary); font-weight: 800; text-decoration: none; }
    .register-login-link a:hover,
    .register-login-link a:focus-visible { color: var(--secondary); text-decoration: underline; }

    @media (max-width: 650px) {
        .register-page { padding: 24px 14px 36px; }
        .register-card { padding: 22px 18px; }
        .register-grid { grid-template-columns: 1fr; }
        .register-tab { font-size: .8rem; gap: 5px; }
        .register-tab span { width: 20px; height: 20px; }
        .register-actions.split { flex-direction: column-reverse; align-items: stretch; }
        .register-actions.end { justify-content: stretch; }
        .register-actions .btn { width: 100%; }
        .register-logo,
        .register-logo-fallback { width: 62px; height: 62px; }
    }

    /* Theme: warm paper, crisp ink edges, sunflower accents. */
    .auth-page{background:var(--paper)!important}
    .auth-card,.register-card{border:var(--bw) solid var(--edge)!important;border-radius:26px!important;box-shadow:var(--pop)!important}
    .auth-brand-panel strong,.auth-hello h1{font-family:var(--font-display);letter-spacing:-.03em}
    .auth-hello{text-align:center;margin:-8px 0 22px}
    .auth-hello h1{font-size:clamp(1.7rem,5vw,2.2rem);margin:0 0 4px;color:var(--ink)}
    .auth-hello p{margin:0;color:var(--ink-soft)}
    .auth-logo-fallback{border:var(--bw) solid var(--edge)!important;border-radius:18px!important;transform:rotate(calc(-5deg * var(--tilt)));background:var(--sun)!important;color:var(--ink)!important}
    .auth-input-wrap input,.field{border:1.5px solid var(--line)!important;border-radius:14px!important}
    .auth-input-wrap input:focus,.field:focus{border-color:var(--edge-strong)!important;box-shadow:0 0 0 4px var(--sun-soft)!important}
    .auth-input-wrap>i{color:var(--muted)!important}
    .auth-card a.auth-secondary-action,.auth-card a.auth-secondary-action:visited{border:var(--bw) solid var(--edge)!important;border-radius:999px!important;color:var(--ink)!important}
    .auth-card a.auth-secondary-action:hover,.auth-card a.auth-secondary-action:focus-visible{background:var(--ink)!important;border-color:var(--edge-strong)!important}
    .auth-submit{border-radius:999px!important}
    .auth-alert,.form-errors{border-radius:14px!important}
    .register-tab{border-radius:999px!important}
    .register-tab.is-active{background:var(--ink)!important}
    .register-tab.is-active span{color:var(--ink)!important;background:var(--sun)!important;border-color:var(--sun)!important}
</style>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const tabs = Array.from(document.querySelectorAll('[data-tab-target]'));
        const panels = Array.from(document.querySelectorAll('.register-panel'));
        const accountPanel = document.getElementById('account-panel');
        const profilePanel = document.getElementById('profile-panel');
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('password_confirmation');
        const matchHint = document.getElementById('passwordMatchHint');

        // Keep "Confirm password" invalid while it differs from "Password", so the
        // step checks (reportValidity) refuse to move on until they match.
        function checkPasswordMatch() {
            if (!passwordInput || !confirmInput || !matchHint) return true;

            const confirmValue = confirmInput.value;
            const matches = confirmValue === passwordInput.value;

            confirmInput.setCustomValidity(confirmValue !== '' && !matches ? "Passwords don't match." : '');
            confirmInput.classList.toggle('is-mismatch', confirmValue !== '' && !matches);
            matchHint.classList.toggle('is-match', confirmValue !== '' && matches);
            matchHint.classList.toggle('is-mismatch', confirmValue !== '' && !matches);
            matchHint.textContent = confirmValue === ''
                ? ''
                : (matches ? 'Passwords match.' : "Passwords don't match.");

            return confirmValue === '' || matches;
        }

        passwordInput?.addEventListener('input', checkPasswordMatch);
        confirmInput?.addEventListener('input', checkPasswordMatch);

        function activatePanel(panelId) {
            tabs.forEach(function (tab) {
                const active = tab.getAttribute('data-tab-target') === panelId;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
            });

            panels.forEach(function (panel) {
                const active = panel.id === panelId;
                panel.classList.toggle('is-active', active);
                panel.hidden = !active;
            });

            const activePanel = document.getElementById(panelId);
            const firstInput = activePanel ? activePanel.querySelector('input') : null;
            if (firstInput) firstInput.focus({preventScroll: true});
        }

        function validatePanel(panel) {
            if (!panel) return true;
            if (panel === accountPanel) checkPasswordMatch();
            const requiredInputs = Array.from(panel.querySelectorAll('[required]'));
            const invalid = requiredInputs.find(function (input) { return !input.reportValidity(); });
            return !invalid;
        }

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                const target = tab.getAttribute('data-tab-target');
                if (target === 'profile-panel' && !validatePanel(accountPanel)) return;
                if (target === 'guardian-panel' && (!validatePanel(accountPanel) || !validatePanel(profilePanel))) return;
                activatePanel(target);
            });
        });

        document.getElementById('nextToProfile')?.addEventListener('click', function () {
            if (validatePanel(accountPanel)) activatePanel('profile-panel');
        });

        document.getElementById('backToAccount')?.addEventListener('click', function () {
            activatePanel('account-panel');
        });

        document.getElementById('nextToGuardian')?.addEventListener('click', function () {
            if (validatePanel(profilePanel)) activatePanel('guardian-panel');
        });

        document.getElementById('backToProfile')?.addEventListener('click', function () {
            activatePanel('profile-panel');
        });

        // Last line of defence before submitting: the browser cannot point at an
        // invalid field inside a hidden step, so reopen the account step first.
        document.getElementById('registrationForm')?.addEventListener('submit', function (event) {
            if (!checkPasswordMatch() || confirmInput?.value === '') {
                event.preventDefault();
                activatePanel('account-panel');
                confirmInput?.reportValidity();
            }
        });

        @if($errors->has('password') || $errors->has('phone') || $errors->has('email'))
            activatePanel('account-panel');
        @elseif($errors->has('guardian_name') || $errors->has('guardian_relationship') || $errors->has('guardian_phone') || $errors->has('guardian_email') || $errors->has('guardian_confirmed'))
            activatePanel('guardian-panel');
        @elseif($errors->has('date_of_birth') || $errors->has('diocese_id') || $errors->has('organisation_unit_id') || $errors->has('other_church_name') || $errors->has('school_institution'))
            activatePanel('profile-panel');
        @endif
    });
</script>
@endsection
