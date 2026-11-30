{{-- Shared body of Settings > Security for youth and admin accounts. --}}
<style>
    .sec-grid{display:grid;gap:18px;max-width:760px}
    .sec-card{background:#fff;border:1px solid #e4e7ec;border-radius:16px;padding:20px}
    .sec-card h2{margin:0 0 4px;font-size:1.1rem;display:flex;gap:10px;align-items:center}
    .sec-card > p{margin:0 0 14px;color:#667085;font-size:.92rem;line-height:1.5}
    .sec-list{list-style:none;margin:0;padding:0;display:grid;gap:10px}
    .sec-item{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 14px;border:1px solid #eaecf0;border-radius:12px;flex-wrap:wrap}
    .sec-item strong{display:block}
    .sec-item small{color:#667085}
    .sec-badge{display:inline-flex;gap:6px;align-items:center;padding:3px 10px;border-radius:999px;font-size:.8rem;font-weight:700}
    .sec-badge.ok{background:#ecfdf3;color:#067647}
    .sec-badge.warn{background:#fffaeb;color:#b54708}
    .sec-add{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}
    .sec-add input{flex:1;min-width:180px;min-height:42px;padding:6px 12px;border:1px solid #d0d5dd;border-radius:10px;font:inherit}
    .sec-status{color:#b42318;font-size:.88rem;margin:8px 0 0;min-height:1em}
    .sec-empty{color:#667085;font-size:.92rem;margin:0}
</style>

@if(session('status') === 'passkey-registered')
    <div class="flash" role="status">Passkey added. Next time, confirm with your fingerprint, face or screen lock.</div>
@elseif(session('status') === 'passkey-deleted')
    <div class="flash" role="status">Passkey removed.</div>
@endif
@if(session('error'))
    <div class="flash" role="alert" style="background:#fef2f2;color:#991b1b">{{ session('error') }}</div>
@endif

<div class="sec-grid">
    <section class="sec-card" aria-labelledby="sec-password">
        <h2 id="sec-password"><i class="fas fa-key" aria-hidden="true"></i> Change password</h2>
        <p>Choose a strong password you do not use elsewhere. You will stay signed in on this device.</p>
        <form method="post" action="{{ route('account.security.password') }}" class="sec-password-form">
            @csrf @method('PUT')
            <label>Current password<input placeholder="Your current password" type="password" name="current_password" autocomplete="current-password" required></label>
            @error('current_password')<p class="sec-status" role="alert">{{ $message }}</p>@enderror
            <label>New password<input placeholder="At least 8 characters" type="password" name="password" autocomplete="new-password" required><small>At least 8 characters with upper/lowercase letters and a number.</small></label>
            @error('password')<p class="sec-status" role="alert">{{ $message }}</p>@enderror
            <label>Confirm new password<input placeholder="Type the password again" type="password" name="password_confirmation" autocomplete="new-password" required></label>
            <button type="submit" class="btn btn-primary"><i class="fas fa-lock" aria-hidden="true"></i> Update password</button>
        </form>
    </section>

    <section class="sec-card" aria-labelledby="sec-email">
        <h2 id="sec-email"><i class="fas fa-envelope" aria-hidden="true"></i> Email address</h2>
        <p>Verifying your email or your mobile number unlocks the full portal. Codes are sent here when you have no verified number.</p>
        <div class="sec-item">
            <div>
                <strong>{{ \App\Http\Controllers\Auth\AccountVerificationController::maskEmail((string) $user->email) }}</strong>
                @if($user->hasVerifiedEmailAddress())
                    <span class="sec-badge ok"><i class="fas fa-circle-check" aria-hidden="true"></i> Verified {{ $user->email_verified_at->format('d M Y') }}</span>
                @else
                    <span class="sec-badge warn"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Not verified</span>
                @endif
            </div>
            @unless($user->hasVerifiedEmailAddress())<a class="btn btn-light" href="{{ route('verify.show', ['method' => 'email']) }}">Verify email</a>@endunless
        </div>
    </section>

    <section class="sec-card" aria-labelledby="sec-phone">
        <h2 id="sec-phone"><i class="fas fa-mobile-screen-button" aria-hidden="true"></i> Mobile number</h2>
        <p>Used for sign-in codes and security alerts. One verified account per number.</p>
        <div class="sec-item">
            <div>
                <strong>{{ $maskedPhone ? '+'.$maskedPhone : 'No number yet' }}</strong>
                @if($user->hasVerifiedPhone())
                    <span class="sec-badge ok"><i class="fas fa-circle-check" aria-hidden="true"></i> Verified {{ $user->phone_verified_at->format('d M Y') }}</span>
                @else
                    <span class="sec-badge warn"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Not verified</span>
                @endif
            </div>
            <a class="btn btn-light" href="{{ $user->hasVerifiedPhone() ? route('verify.show', ['change' => 1]) : route('verify.show', ['method' => 'phone']) }}">{{ $user->hasVerifiedPhone() ? 'Change number' : 'Verify number' }}</a>
        </div>
    </section>

    <section class="sec-card" aria-labelledby="sec-passkeys">
        <h2 id="sec-passkeys"><i class="fas fa-fingerprint" aria-hidden="true"></i> Passkeys</h2>
        <p>Set up a passkey to sign in with this device’s fingerprint, face recognition or screen lock. Your biometric data never leaves your device; we only store a public key.</p>

        @if($passkeys->isEmpty())
            <p class="sec-empty">No passkeys yet.</p>
        @else
            <ul class="sec-list">
                @foreach($passkeys as $passkey)
                    <li class="sec-item">
                        <div>
                            <strong>{{ $passkey->name }}</strong>
                            <small>Added {{ $passkey->created_at?->format('d M Y') }} · {{ $passkey->last_used_at ? 'last used '.$passkey->last_used_at->diffForHumans() : 'not used yet' }}</small>
                        </div>
                        <form method="post" action="{{ route('passkey.destroy', $passkey) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-light"><i class="fas fa-trash" aria-hidden="true"></i> Remove</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="sec-add">
            <label for="passkeyName" class="sr-only" style="position:absolute;left:-9999px">Device name</label>
            <input id="passkeyName" type="text" maxlength="60" placeholder="Name this device, e.g. My phone">
            <button type="button" class="btn btn-primary" data-passkey="register" data-passkey-name="passkeyName" data-passkey-status="passkeyAddStatus">
                <i class="fas fa-fingerprint" aria-hidden="true"></i> Set up biometric sign-in
            </button>
        </div>
        <p class="sec-status" id="passkeyAddStatus" role="alert"></p>
    </section>

    <section class="sec-card" aria-labelledby="sec-devices">
        <h2 id="sec-devices"><i class="fas fa-mobile" aria-hidden="true"></i> Phones with fingerprint or face sign-in</h2>
        <p>Turned on from the mobile app. Remove a phone if it is lost or no longer yours; it is signed out straight away.</p>
        @if($devices->isEmpty())
            <p class="sec-empty">None yet. Turn it on in the app under Settings &gt; Security.</p>
        @else
            <ul class="sec-list">
                @foreach($devices as $device)
                    <li class="sec-item">
                        <div>
                            <strong>{{ $device->name }}</strong>
                            <small>Added {{ $device->created_at?->format('d M Y') }} · {{ $device->last_used_at ? 'last used '.$device->last_used_at->diffForHumans() : 'not used yet' }}</small>
                        </div>
                        <form method="post" action="{{ route('account.security.devices.destroy', $device) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-light"><i class="fas fa-trash" aria-hidden="true"></i> Remove</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if($consent)
        <section class="sec-card" aria-labelledby="sec-guardian">
            <h2 id="sec-guardian"><i class="fas fa-shield-heart" aria-hidden="true"></i> Parent or guardian consent</h2>
            <div class="sec-item">
                <div>
                    <strong>{{ $consent->guardian_name }}</strong>
                    @if($consent->status === 'approved')
                        <span class="sec-badge ok"><i class="fas fa-circle-check" aria-hidden="true"></i> Consent given</span>
                    @else
                        <span class="sec-badge warn"><i class="fas fa-hourglass-half" aria-hidden="true"></i> {{ $consent->status === 'pending' ? 'Waiting for your guardian' : ucfirst($consent->status) }}</span>
                    @endif
                </div>
                @if($consent->status === 'pending')
                    <form method="post" action="{{ route('account.security.guardian-sms') }}">
                        @csrf
                        <button type="submit" class="btn btn-light"><i class="fas fa-paper-plane" aria-hidden="true"></i> Resend SMS</button>
                    </form>
                @endif
            </div>
        </section>
    @endif
</div>

<style>
    .sec-password-form{display:grid;gap:12px;max-width:520px}.sec-password-form label{display:grid;gap:5px;font-weight:700;color:#344054}.sec-password-form input{min-height:42px;padding:8px 12px;border:1px solid #d0d5dd;border-radius:10px;font:inherit}.sec-password-form small{font-weight:400;color:#667085}.sec-password-form .btn{justify-self:start}
</style>

@include('partials.passkeys-js')
