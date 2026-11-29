@extends('youth.layout')
@section('title', 'Security | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>Keep your account <span class="scribble">safe</span></h1>
    <p>Your verified number, passkeys and the phones that can sign in with your fingerprint or face.</p>
</section>

@include('auth.partials.security-panel')
@endsection
