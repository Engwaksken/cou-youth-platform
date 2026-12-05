@extends('admin.layout')
@section('title', 'Birthdays')
@section('content')
@php
    $statusLabels = ['sent' => ['Delivered', 'badge-success'], 'app_only' => ['In app only', 'badge-warning'], 'failed' => ['Failed', 'badge-danger']];
@endphp
<div class="page-head">
    <div>
        <h1><i class="fas fa-cake-candles"></i> Birthdays</h1>
        <p>Every young person gets a greeting from the church on their birthday, at 8:00 am. Follow up with a call or a prayer. Only the day and month are shown here, never ages.</p>
    </div>
</div>

@if(session('error'))<div class="alert alert-error"><i class="fas fa-triangle-exclamation"></i> {{ session('error') }}</div>@endif

@if(! $settings['enabled'])
    <div class="alert alert-error"><i class="fas fa-pause"></i> Birthday greetings are switched off. @if($canConfigure)Turn them on under Settings below.@else Ask a platform administrator to turn them on.@endif</div>
@endif

<div class="grid stats-grid bd-stats">
    <div class="card stat-card"><div class="stat-icon"><i class="fas fa-cake-candles"></i></div><div><strong>{{ $upcoming->filter(fn ($r) => $r['date']->isSameDay($today))->count() }}</strong><span>Birthdays today</span></div></div>
    <div class="card stat-card"><div class="stat-icon"><i class="fas fa-circle-check"></i></div><div><strong>{{ number_format($stats['sent']) }}</strong><span>Delivered in {{ $today->year }}</span></div></div>
    <div class="card stat-card"><div class="stat-icon"><i class="fas fa-mobile-screen"></i></div><div><strong>{{ number_format($stats['app_only']) }}</strong><span>In app only</span></div></div>
    <div class="card stat-card"><div class="stat-icon"><i class="fas fa-circle-exclamation"></i></div><div><strong>{{ number_format($stats['failed']) }}</strong><span>Failed</span></div></div>
</div>

<div data-tabs>
    <div class="tabs">
        <button class="tab active" data-tab-target="bd-upcoming"><i class="fas fa-calendar-day"></i> Upcoming <span class="tab-count">{{ $upcoming->count() }}</span></button>
        <button class="tab" data-tab-target="bd-log"><i class="fas fa-list-check"></i> Greetings sent</button>
        @if($canConfigure)<button class="tab" data-tab-target="bd-settings"><i class="fas fa-gear"></i> Settings</button>@endif
    </div>

    <section id="bd-upcoming" class="tab-panel active">
        <div class="card">
            <div class="bd-head">
                <h3>Next {{ $days }} days</h3>
                <div class="bd-range">
                    @foreach([7 => 'This week', 30 => 'Next 30 days'] as $value => $label)
                        <a class="btn {{ $days === $value ? 'btn-primary' : 'btn-light' }}" href="{{ route('admin.birthdays.index', ['days' => $value]) }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="table-wrap"><table><thead><tr><th>Member</th><th>Church</th><th>Birthday</th><th>Greeting</th><th></th></tr></thead><tbody>
            @forelse($upcoming as $row)
                @php
                    $profile = $row['profile'];
                    $greeting = $row['greeting'];
                    $isToday = $row['date']->isSameDay($today);
                    $inDays = (int) $today->diffInDays($row['date']);
                @endphp
                <tr class="{{ $isToday ? 'bd-today' : '' }}">
                    <td><strong>{{ $profile->user?->name }}</strong></td>
                    <td>{{ $profile->organisationUnit?->name ?: '—' }}</td>
                    <td>
                        {{ $row['date']->format('j F') }}
                        <small>{{ $isToday ? 'Today 🎉' : ($inDays === 1 ? 'Tomorrow' : 'In '.$inDays.' days') }}</small>
                    </td>
                    <td>
                        @if($greeting)
                            <span class="badge {{ $statusLabels[$greeting->status][1] ?? '' }}">{{ $statusLabels[$greeting->status][0] ?? ucfirst($greeting->status) }}</span>
                            <small>{{ implode(' · ', $greeting->channels()) ?: '—' }}</small>
                        @elseif($isToday)
                            <span class="badge">Due at 8:00 am</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($isToday)
                            <form method="post" action="{{ route('admin.birthdays.resend', $profile) }}">@csrf
                                <button class="btn btn-light" title="Send the greeting now">{{ $greeting ? 'Send again' : 'Send now' }}</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">No birthdays in the next {{ $days }} days among the youth you look after.</td></tr>
            @endforelse
            </tbody></table></div>
        </div>
    </section>

    <section id="bd-log" class="tab-panel">
        <div class="card">
            <form method="get" class="filters">
                <select name="status" onchange="this.form.submit()">
                    <option value="">All greetings in {{ $today->year }}</option>
                    @foreach($statusLabels as $value => [$label])
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-primary">Filter</button></noscript>
            </form>
            <p class="muted bd-legend"><strong>Delivered</strong>: reached them by push, SMS or email. <strong>In app only</strong>: saved in their app notifications, but they have no app installed, verified phone or email. <strong>Failed</strong>: something went wrong; use Send again on their birthday or within a week after.</p>
            <div class="table-wrap"><table><thead><tr><th>Member</th><th>Church</th><th>Birthday</th><th>Status</th><th>Channels</th><th>Sent</th><th></th></tr></thead><tbody>
            @forelse($log as $greeting)
                <tr>
                    <td><strong>{{ $greeting->user?->name ?: 'Former member' }}</strong></td>
                    <td>{{ $greeting->organisationUnit?->name ?: '—' }}</td>
                    <td>{{ $greeting->birthday_on?->format('j F') }}</td>
                    <td><span class="badge {{ $statusLabels[$greeting->status][1] ?? '' }}">{{ $statusLabels[$greeting->status][0] ?? ucfirst($greeting->status) }}</span>@if($greeting->error)<small class="bd-error">{{ $greeting->error }}</small>@endif</td>
                    <td>
                        {{ implode(' · ', $greeting->channels()) ?: '—' }}
                        @if($greeting->sms_status === 'failed')<small class="bd-error">SMS failed</small>@endif
                        @if($greeting->email_status === 'failed')<small class="bd-error">Email failed</small>@endif
                    </td>
                    <td>{{ $greeting->sent_at?->timezone(\App\Models\NotificationPreference::timezone())->format('j M, g:i A') }}@if($greeting->sent_by)<small>Sent by hand</small>@endif</td>
                    <td>
                        @php $profileId = $profileIds[$greeting->user_id] ?? null; @endphp
                        @if($greeting->status !== 'sent' && $profileId && $greeting->birthday_on && $greeting->birthday_on->gte($today->copy()->subDays(7)))
                            <form method="post" action="{{ route('admin.birthdays.resend', $profileId) }}">@csrf<button class="btn btn-light">Send again</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No birthday greetings {{ $status ? 'with this status ' : '' }}yet this year.</td></tr>
            @endforelse
            </tbody></table></div>
            <div class="pagination">{{ $log->links() }}</div>
        </div>
    </section>

    @if($canConfigure)
    <section id="bd-settings" class="tab-panel">
        <div class="card">
            <form method="post" action="{{ route('admin.birthdays.settings') }}" class="form-grid">
                @csrf @method('PUT')
                <label class="checkbox span-2"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])> Send birthday greetings automatically every morning at 8:00 am</label>
                <label class="checkbox span-2"><input type="checkbox" name="sms" value="1" @checked($settings['sms'])> Send by SMS (members without a verified phone, or when SMS fails, get an email instead)</label>
                <label class="span-2">Greeting message
                    <textarea name="message" rows="5" maxlength="480" required placeholder="Happy birthday, {first_name}! Your church family thanks God for you…">{{ old('message', $settings['message']) }}</textarea>
                </label>
                <small class="field-hint span-2">Use <code>{first_name}</code> or <code>{name}</code> for the member's name. Avoid emoji: they make each SMS shorter and cost more. Never mention age.</small>
                <div class="span-2 bd-readiness">
                    <span class="badge {{ $settings['smsReady'] ? 'badge-success' : 'badge-warning' }}"><i class="fas fa-comment-sms"></i> SMS {{ $settings['smsReady'] ? 'ready' : 'not set up: emails are used instead' }}</span>
                    <span class="badge {{ $settings['pushReady'] ? 'badge-success' : 'badge-warning' }}"><i class="fas fa-mobile-screen"></i> App push {{ $settings['pushReady'] ? 'ready' : 'not set up (Firebase): greetings still appear in the app' }}</span>
                </div>
                <div class="modal-actions span-2"><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save settings</button></div>
            </form>
        </div>
    </section>
    @endif
</div>
@endsection
@push('styles')
<style>
.bd-stats .stat-card{border-left:5px solid var(--primary)}
.bd-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.bd-head h3{margin:0}
.bd-range{display:flex;gap:8px}
.bd-today td{background:color-mix(in srgb,var(--primary) 6%,#fff)}
.bd-legend{font-size:.85rem;margin:0 0 12px}
.bd-error{display:block;color:#b42318}
.bd-readiness{display:flex;gap:8px;flex-wrap:wrap}
td small{display:block;color:var(--muted)}
.field-hint{color:var(--muted);font-size:.8rem;margin-top:-6px}
</style>
@endpush
