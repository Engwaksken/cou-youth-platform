@extends('public.layout')

@section('title', 'Delete Your Account')

@section('content')
@php($supportEmail = trim((string) config('branding.support_email')))
<section class="hero">
    <h1>Delete your account</h1>
    <p>You can permanently delete your COU Youth Platform account and its personal data at any time.</p>
</section>

<div class="delete-grid">
    <article class="card delete-card">
        <h2>What gets deleted</h2>
        <ul>
            <li>Your profile, profile photo, contact details and sign-in details</li>
            <li>Event and group registrations, course progress, certificates and survey answers</li>
            <li>Notification devices, fingerprint and Face ID sign-in keys, and messages</li>
        </ul>
        <h2>What may be kept</h2>
        <p>Donation records may be kept for financial reporting and safeguarding records for child protection, as the law requires. They are detached from your account. See our <a href="{{ route('public.privacy') }}">Privacy Policy</a>.</p>
        <h2>From the mobile app</h2>
        <p>Open <strong>Profile</strong>, tap <strong>Delete account</strong> and enter your password.</p>
    </article>

    <article class="card delete-card">
        @auth
            <h2>Delete my account now</h2>
            <p>Signed in as <strong>{{ auth()->user()->email ?? auth()->user()->name }}</strong>. This cannot be undone.</p>

            @if($errors->accountDeletion->any())
                <div class="form-errors" role="alert"><ul>@foreach($errors->accountDeletion->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <form method="POST" action="{{ route('account.delete.destroy') }}" class="delete-form">
                @csrf
                @method('DELETE')
                <label for="password">Confirm your password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="Your current password">
                <label class="confirm"><input type="checkbox" name="confirm" value="1" required> I understand my account and data will be permanently deleted.</label>
                <button class="btn btn-danger" type="submit"><i class="fas fa-trash" aria-hidden="true"></i> Permanently delete my account</button>
            </form>
        @else
            <h2>Sign in to continue</h2>
            <p>To protect your account, please sign in first. You will then be able to delete it from this page.</p>
            <a class="btn btn-primary" href="{{ route('login') }}">Sign in</a>
            @if($supportEmail !== '')
                <p class="muted help">Can't sign in? Email <a href="mailto:{{ $supportEmail }}?subject=Account%20deletion%20request">{{ $supportEmail }}</a> from the email address on your account and we will delete it within 30 days.</p>
            @endif
        @endauth
    </article>
</div>

<style>.delete-grid{display:grid;grid-template-columns:1.2fr 1fr;gap:20px;margin-bottom:40px}.delete-card{padding:26px}.delete-card h2{margin:0 0 8px}.delete-card h2:not(:first-child){margin-top:22px}.delete-card ul{padding-left:20px;display:grid;gap:6px}.delete-form{display:grid;gap:10px;margin-top:14px}.delete-form input[type=password],.delete-form input[data-eye]{width:100%;border:1px solid #d0d5dd;border-radius:10px;padding:12px 13px;font:inherit}.delete-form label{font-weight:800}.delete-form .confirm{display:flex;gap:10px;align-items:flex-start;font-weight:600}.btn-danger{background:#b42318;border-color:#b42318;color:#fff}.btn-danger:hover,.btn-danger:focus-visible{background:#912018;border-color:#912018}.form-errors{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3;border-radius:10px;padding:12px 14px}.form-errors ul{margin:0;padding-left:20px}.help{margin-top:16px}@media(max-width:760px){.delete-grid{grid-template-columns:1fr}}</style>
@endsection
