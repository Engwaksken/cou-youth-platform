@extends('public.layout')
@section('title','Reset Password | COU Youth')
@section('inline_flash', '1')
@section('content')
<section class="reset-wrap">
    <div class="card">
        @include('auth.partials.brand')
        <h1 style="margin-top:0"><i class="fas fa-lock"></i> Reset Password</h1>
        <p class="muted">Enter the six-digit code from your email and choose a new password.</p>

        <form method="post" action="{{ route('password.update') }}" novalidate>
            @csrf

            @if($errors->any())
                <div class="form-msg is-error" role="alert">
                    <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @elseif(session('success'))
                <div class="form-msg is-success" role="status">
                    <i class="fas fa-circle-check" aria-hidden="true"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            <label>Email address
                <input placeholder="name@example.com" class="field @error('email') is-invalid @enderror" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email">
                @error('email')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <label>Reset code
                <input placeholder="6-digit code from your email" class="field @error('code') is-invalid @enderror" name="code" value="{{ old('code') }}" inputmode="numeric" maxlength="6" required autocomplete="one-time-code">
                @error('code')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <label>New password
                <input placeholder="At least 8 characters" class="field @error('password') is-invalid @enderror" type="password" name="password" required autocomplete="new-password">
                @error('password')<small class="field-error">{{ $message }}</small>@enderror
                <small class="muted">At least 8 characters with upper/lowercase letters and a number.</small>
            </label>
            <label>Confirm new password
                <input placeholder="Type the password again" class="field @error('password_confirmation') is-invalid @enderror" type="password" name="password_confirmation" required autocomplete="new-password">
                @error('password_confirmation')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <button class="btn btn-primary" style="width:100%;justify-content:center"><i class="fas fa-lock-open"></i> Update Password</button>
        </form>
        <p style="margin-bottom:0"><a href="{{ route('password.request') }}">Didn't get a code? Send a new one</a></p>
    </div>
</section>
<style>
    .reset-wrap{max-width:520px;margin:40px auto}
    .reset-wrap label{display:block;margin-bottom:14px}
    .reset-wrap .field{display:block;width:100%;padding:11px;margin:6px 0 4px;border:1px solid #d1d5db;border-radius:9px}
    .reset-wrap .field.is-invalid{border-color:#dc2626}
    .reset-wrap .field-error{display:block;color:#b91c1c;margin-bottom:2px}
    .form-msg{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border-radius:9px;margin-bottom:16px;border:1px solid}
    .form-msg.is-error{background:#fef2f2;border-color:#fecaca;color:#991b1b}
    .form-msg.is-success{background:#f0fdf4;border-color:#bbf7d0;color:#166534}
</style>
@endsection
