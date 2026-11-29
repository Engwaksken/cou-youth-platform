@extends('admin.layout')
@section('title', 'Security')
@section('content')
<div class="page-head"><div><h1><i class="fas fa-shield-halved"></i> Security</h1><p>Two-step sign-in, passkeys and devices for your administrator account.</p></div></div>

@include('auth.partials.security-panel')
@endsection
