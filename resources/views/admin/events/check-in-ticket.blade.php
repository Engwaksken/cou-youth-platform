@extends('admin.layout')
@section('title', 'Ticket '.$registration->formattedTicketCode())
@section('content')
<div class="page-head">
    <div><h1><i class="fas fa-ticket"></i> Ticket {{ $registration->formattedTicketCode() }}</h1><p>{{ $event->title }} · {{ $event->starts_at?->format('D j M Y, g:i A') }}</p></div>
    <a class="btn btn-light" href="{{ route('admin.events.check-in', $event) }}"><i class="fas fa-qrcode"></i> Check-in desk</a>
</div>
<div class="card ci-ticket">
    @include('admin.events._check-in-flash')
    <div class="ci-person">
        <span class="ci-avatar">{{ mb_strtoupper(mb_substr($registration->name, 0, 1)) }}</span>
        <div>
            <strong>{{ $registration->name }}</strong>
            <span>{{ $registration->phone ?: $registration->user?->phone ?: 'No phone' }} · {{ $registration->email ?: $registration->user?->email ?: 'No email' }}</span>
        </div>
    </div>
    <div class="detail-grid">
        <div class="detail-item"><span>Registration</span><strong>{{ ucfirst($registration->status ?: 'registered') }}</strong></div>
        <div class="detail-item"><span>Payment</span><strong>{{ ucfirst(str_replace('_', ' ', $registration->payment_status ?: 'not required')) }}</strong></div>
        <div class="detail-item"><span>Attendance</span><strong>{{ $registration->hasAttended() ? 'Checked in '.$registration->attended_at?->format('g:i A, j M') : 'Not checked in' }}</strong></div>
        <div class="detail-item"><span>Account</span><strong>{{ $registration->user ? 'Member' : 'Guest' }}</strong></div>
    </div>
    @if(! $registration->hasAttended() && $registration->status !== 'cancelled')
        <form method="post" action="{{ route('admin.events.check-in.confirm', $registration->ticket_code) }}">
            @csrf
            <button class="btn btn-primary ci-big"><i class="fas fa-user-check"></i> Check in {{ \Illuminate\Support\Str::before($registration->name, ' ') }}</button>
        </form>
    @endif
</div>
@endsection
@push('styles')
@include('admin.events._check-in-styles')
@endpush
