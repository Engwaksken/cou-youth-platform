@extends('admin.layout')
@section('title','Events')
@section('content')
@php $maxStatus=max(1,(int)collect($statusCounts)->max()); @endphp

<div class="page-head">
    <div>
        <h1><i class="fas fa-calendar-days"></i> Events</h1>
        <p>Manage youth events, registration and attendance.</p>
    </div>
    <button class="btn btn-primary" data-open-modal="event-create"><i class="fas fa-plus"></i> Add Event</button>
</div>

<div data-tabs>
    <div class="tabs">
        <button class="tab active" data-tab-target="events-overview"><i class="fas fa-chart-column"></i> Overview</button>
        <button class="tab" data-tab-target="events-list"><i class="fas fa-list"></i> Events <span class="tab-count">{{ $events->total() }}</span></button>
    </div>

    <section id="events-overview" class="tab-panel active">
        <div class="grid stats-grid event-stats">
            @foreach([['Total events',$stats['total'],'fa-calendar','#4b2e83'],['Published',$stats['published'],'fa-circle-check','#15803d'],['Upcoming',$stats['upcoming'],'fa-clock','#2563eb'],['Completed',$stats['completed'],'fa-flag-checkered','#b45309']] as [$label,$value,$icon,$tone])
                <div class="card stat-card event-stat" style="--tone:{{ $tone }}">
                    <div class="stat-icon"><i class="fas {{ $icon }}"></i></div>
                    <div><strong>{{ number_format((int)$value) }}</strong><span>{{ $label }}</span></div>
                </div>
            @endforeach
        </div>
        <div class="card">
            <h2 style="margin-top:0">Events by status</h2>
            <div class="event-bars">
                @forelse($statusCounts as $status=>$total)
                    <div class="event-bar-row"><span>{{ ucfirst($status) }}</span><div class="event-bar-track"><span style="width:{{ round(((int)$total/$maxStatus)*100) }}%"></span></div><strong>{{ $total }}</strong></div>
                @empty
                    <div class="empty">No event data yet.</div>
                @endforelse
            </div>
        </div>
    </section>

    <section id="events-list" class="tab-panel">
        <div class="card">
            <form method="get" class="filters">
                <input name="q" value="{{ $filters['q'] }}" placeholder="Search event, venue, category or speaker">
                <select name="status"><option value="">All statuses</option>@foreach(['draft','published','cancelled','completed'] as $status)<option value="{{ $status }}" @selected($filters['status']===$status)>{{ ucfirst($status) }}</option>@endforeach</select>
                <button class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
                <a class="btn btn-light" href="{{ route('admin.events.index') }}#events-list">Reset</a>
            </form>
        </div>

        <div class="card table-card">
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Event</th><th>Date</th><th>Venue</th><th>Attendance</th><th>Church Unit</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    @forelse($events as $event)
                        <tr>
                            <td><strong>{{ $event->title }}</strong><small>@if($event->isMission())<span class="badge badge-warning"><i class="fas fa-hands-praying"></i> Mission</span>@else{{ $event->category ?: 'Uncategorised' }}@endif @if($event->poster_path)<i class="fas fa-image" title="Has poster" aria-label="Has poster"></i>@endif</small></td>
                            <td>{{ optional($event->starts_at)->format('d M Y H:i') }}</td>
                            <td>{{ $event->venue ?: '—' }}</td>
                            <td>
                                <strong>{{ (int)$event->attended_count }}/{{ (int)$event->registrations_count }}</strong>
                                <small>{{ (int)$event->absent_count }} absent</small>
                            </td>
                            <td>{{ $event->organisationUnit?->name ?: 'All Church' }}</td>
                            <td><span class="badge {{ $event->status==='published'?'badge-success':($event->status==='cancelled'?'badge-danger':'badge-warning') }}">{{ ucfirst($event->status) }}</span></td>
                            <td><div class="actions"><button class="icon-btn" title="View event, QR and attendance" data-open-modal="event-view-{{ $event->id }}"><i class="fas fa-eye"></i></button><button class="icon-btn" title="Edit" data-open-modal="event-edit-{{ $event->id }}"><i class="fas fa-pen"></i></button><button class="icon-btn" title="Delete" data-open-modal="event-delete-{{ $event->id }}"><i class="fas fa-trash"></i></button></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">No events match your filters.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="pagination">{{ $events->withQueryString()->links() }}</div>
        </div>
    </section>
</div>

<div id="event-create" class="modal"><div class="modal-card large"><div class="modal-head"><h2><i class="fas fa-plus"></i> Add Event</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><form method="post" action="{{ route('admin.events.store') }}" enctype="multipart/form-data">@csrf @include('admin.events._form', ['event' => null])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save Event</button></div></form></div></div>
<datalist id="event-category-options">@foreach(['mission','conference','camp','worship','training','fellowship','sports','outreach'] as $option)<option value="{{ $option }}"></option>@endforeach</datalist>

@foreach($events as $event)
@php $vUrl = $event->qr_token ? route('public.event.register', $event->qr_token) : null; @endphp
<div id="event-view-{{ $event->id }}" class="modal">
    <div class="modal-card large">
        <div class="modal-head"><div><h2>{{ $event->title }}</h2><p>Event details, registration QR and attendance.</p></div><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>

        <div class="attendance-summary">
            <div><i class="fas fa-users"></i><strong>{{ (int)$event->registrations_count }}</strong><span>Registered</span></div>
            <div><i class="fas fa-user-check"></i><strong>{{ (int)$event->attended_count }}</strong><span>Attended</span></div>
            <div><i class="fas fa-user-xmark"></i><strong>{{ (int)$event->absent_count }}</strong><span>Absent</span></div>
            <div><i class="fas fa-hourglass-half"></i><strong>{{ max(0,(int)$event->registrations_count-(int)$event->attended_count-(int)$event->absent_count) }}</strong><span>Unmarked</span></div>
        </div>

        @if($event->poster_path)<img class="event-view-poster" src="{{ asset('storage/'.$event->poster_path) }}" alt="Poster for {{ $event->title }}">@endif
        <div class="detail-grid">
            <div class="detail-item"><span>Status</span><strong>{{ ucfirst($event->status) }}</strong></div><div class="detail-item"><span>Category</span><strong>{{ $event->category ?: '—' }}</strong></div><div class="detail-item"><span>Starts</span><strong>{{ optional($event->starts_at)->format('d M Y H:i') ?: '—' }}</strong></div><div class="detail-item"><span>Ends</span><strong>{{ optional($event->ends_at)->format('d M Y H:i') ?: '—' }}</strong></div><div class="detail-item"><span>Venue</span><strong>{{ $event->venue ?: '—' }}</strong></div><div class="detail-item"><span>Church Unit</span><strong>{{ $event->organisationUnit?->name ?: 'All Church' }}</strong></div><div class="detail-item"><span>Speaker</span><strong>{{ $event->speaker ?: '—' }}</strong></div><div class="detail-item"><span>Organizer</span><strong>{{ $event->organizer ?: '—' }}</strong></div><div class="detail-item"><span>Fee</span><strong>{{ $event->currency }} {{ number_format((float)$event->fee,2) }}</strong></div><div class="detail-item"><span>Capacity</span><strong>{{ $event->capacity ?: '—' }}</strong></div><div class="detail-item"><span>Registration</span><strong>{{ $event->registration_required ? $event->registrationStateLabel() : 'Not required' }}</strong></div><div class="detail-item"><span>Registration deadline</span><strong>{{ optional($event->registration_deadline)->format('d M Y H:i') ?: '—' }}</strong></div><div class="detail-item"><span>Contact</span><strong>{{ collect([$event->contact_name, $event->contact_phone, $event->contact_email])->filter()->implode(' · ') ?: '—' }}</strong></div><div class="detail-item"><span>Poster</span><strong>{{ $event->poster_path ? 'Uploaded' : 'None' }}</strong></div><div class="detail-item span-2"><span>Description</span><strong>{{ $event->description ?: 'No description.' }}</strong></div>@if($event->directions)<div class="detail-item span-2"><span>Directions</span><strong>{!! nl2br(e($event->directions)) !!}</strong></div>@endif
        </div>

        @if($vUrl)
            <div class="event-qr-card">
                <div><span>Registration QR</span><strong style="word-break:break-all">{{ $vUrl }}</strong><button type="button" class="btn btn-light" onclick="navigator.clipboard.writeText('{{ $vUrl }}')"><i class="fas fa-copy"></i> Copy link</button></div>
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&data={{ urlencode($vUrl) }}" width="140" height="140" alt="Registration QR for {{ $event->title }}">
            </div>
        @endif

        @php($eventMedia = $event->relationLoaded('media') ? $event->media : collect())
        <div class="event-day-tools">
            <a class="btn btn-primary" href="{{ route('admin.events.check-in', $event) }}"><i class="fas fa-qrcode"></i> Open check-in desk</a>
            <span class="muted">Every registration gets a ticket QR by email/SMS. Scan it at the door to check people in.</span>
        </div>

        <section class="event-media-admin">
            <div class="attendance-head">
                <h3 class="attendance-title"><i class="fas fa-images"></i> Photos &amp; videos <span class="tab-count">{{ $eventMedia->count() }}</span></h3>
                @if((int) $event->attended_count > 0)
                    <form method="post" action="{{ route('admin.events.thank-you', $event) }}">@csrf
                        <button class="btn btn-light" title="Email/SMS everyone marked as attended who has not been thanked yet"><i class="fas fa-heart"></i> Send thank-you{{ $eventMedia->isNotEmpty() ? ' with photos' : '' }}</button>
                    </form>
                @endif
            </div>
            <p class="muted event-media-note">Only people checked in as attended (and staff) can see these. @if($event->thank_you_sent_at)Thank-you last sent {{ $event->thank_you_sent_at->format('j M Y, g:i A') }}; sending again only reaches attendees not yet thanked.@else Upload the photos first, then send the thank-you so it includes the download link.@endif</p>
            <form method="post" action="{{ route('admin.events.media.store', $event) }}" enctype="multipart/form-data" class="event-media-upload">@csrf
                <input type="file" name="files[]" multiple required accept="image/jpeg,image/png,image/webp,image/heic,video/mp4,video/webm,video/quicktime,.m4v">
                <input name="caption" maxlength="200" placeholder="Caption (optional, applies to this batch)">
                <button class="btn btn-primary"><i class="fas fa-upload"></i> Upload</button>
            </form>
            @if($eventMedia->isNotEmpty())
                <div class="event-media-grid">
                    @foreach($eventMedia as $item)
                        <div class="event-media-tile">
                            @if($item->isVideo())<video src="{{ route('events.gallery.media', [$event, $item]) }}" preload="metadata" muted></video><span class="event-media-kind"><i class="fas fa-play"></i></span>@else<img src="{{ route('events.gallery.media', [$event, $item]) }}" alt="" loading="lazy">@endif
                            <form method="post" action="{{ route('admin.events.media.destroy', [$event, $item]) }}">@csrf @method('DELETE')<button class="icon-btn" title="Remove"><i class="fas fa-trash"></i></button></form>
                        </div>
                    @endforeach
                </div>
                <a class="btn btn-light" href="{{ route('events.gallery', $event) }}" target="_blank"><i class="fas fa-arrow-up-right-from-square"></i> View gallery as attendees see it</a>
            @endif
        </section>

        @php($certified = $event->registrations->filter(fn ($r) => $r->certificate)->count())
        <div class="attendance-head">
            <h3 class="attendance-title"><i class="fas fa-clipboard-check"></i> Attendance</h3>
            @if((int) $event->attended_count > 0)
            <form method="post" action="{{ route('admin.events.certificates.issue', $event) }}" class="certificate-issue">
                @csrf
                <span class="muted">{{ $certified }} of {{ (int) $event->attended_count }} attendees have a certificate</span>
                <button class="btn btn-primary" @disabled($certified >= (int) $event->attended_count)><i class="fas fa-award"></i> Issue certificates</button>
            </form>
            @endif
        </div>
        <div class="table-wrap attendance-table"><table><thead><tr><th>Participant</th><th>Contact</th><th>Registration</th><th>Attendance</th><th>Certificate</th><th>Update</th></tr></thead><tbody>
            @forelse($event->registrations as $registration)
                <tr>
                    <td><strong>{{ $registration->name ?: $registration->user?->name ?: 'Youth member' }}</strong>@if($registration->ticket_code)<small class="ticket-code">Ticket {{ $registration->formattedTicketCode() }}</small>@endif</td>
                    <td>{{ $registration->phone ?: $registration->email ?: '—' }}</td>
                    <td>{{ ucfirst($registration->status ?: 'registered') }}</td>
                    <td><span class="badge {{ $registration->attendance_status==='attended'?'badge-success':($registration->attendance_status==='absent'?'badge-danger':'badge-warning') }}">{{ ucfirst($registration->attendance_status ?: 'registered') }}</span>@if($registration->attended_at)<small>{{ $registration->attended_at->format('d M Y H:i') }}</small>@endif</td>
                    <td>@if($registration->certificate)<a class="btn btn-light btn-sm" href="{{ route('admin.events.certificates.show', [$event, $registration->certificate]) }}" target="_blank" rel="noopener"><i class="fas fa-award"></i> View</a>@else<span class="muted">—</span>@endif</td>
                    <td><form method="post" action="{{ route('admin.events.attendance.update',[$event,$registration]) }}" class="attendance-form">@csrf @method('PUT')<select name="attendance_status"><option value="registered" @selected(($registration->attendance_status?:'registered')==='registered')>Unmarked</option><option value="attended" @selected($registration->attendance_status==='attended')>Attended</option><option value="absent" @selected($registration->attendance_status==='absent')>Absent</option></select><button class="btn btn-primary" title="Save attendance"><i class="fas fa-check"></i></button></form></td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No registrations yet.</td></tr>
            @endforelse
        </tbody></table></div>

        <div class="modal-actions"><button class="btn btn-light" data-close-modal>Close</button><button class="btn btn-primary" data-close-modal data-open-modal="event-edit-{{ $event->id }}"><i class="fas fa-pen"></i> Edit</button></div>
    </div>
</div>

<div id="event-edit-{{ $event->id }}" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Edit Event</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><form method="post" action="{{ route('admin.events.update',$event) }}" enctype="multipart/form-data">@csrf @method('PUT') @include('admin.events._form', ['event' => $event])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Update Event</button></div></form></div></div>

<div id="event-delete-{{ $event->id }}" class="modal"><div class="modal-card small"><div class="modal-head"><h2>Delete Event?</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><p class="danger-copy">Delete <strong>{{ $event->title }}</strong>? Youth will be notified if this published event is removed.</p><form method="post" action="{{ route('admin.events.destroy',$event) }}">@csrf @method('DELETE')<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger"><i class="fas fa-trash"></i> Delete</button></div></form></div></div>
@endforeach

<style>
.event-stats{grid-template-columns:repeat(4,minmax(0,1fr))}.event-stat{border-left:5px solid var(--tone)}.event-stat .stat-icon{color:var(--tone);background:#f6f4fb}.event-bars{display:grid;gap:12px}.event-bar-row{display:grid;grid-template-columns:90px 1fr 40px;gap:10px;align-items:center}.event-bar-row>span{font-size:0.8125rem;font-weight:700}.event-bar-track{height:12px;background:#f3f4f6;border-radius:99px;overflow:hidden}.event-bar-track span{display:block;height:100%;background:var(--primary);border-radius:99px}.attendance-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:18px}.attendance-summary>div{display:grid;grid-template-columns:36px 1fr;grid-template-rows:auto auto;gap:0 10px;align-items:center;padding:12px;border:1px solid #e5e7eb;border-radius:10px}.attendance-summary i{grid-row:1/3;width:36px;height:36px;display:grid;place-items:center;border-radius:10px;background:#f2edfa;color:var(--primary)}.attendance-summary strong{font-size:1.25rem;line-height:1}.attendance-summary span{font-size:0.75rem;color:var(--muted)}.event-qr-card{display:flex;justify-content:space-between;align-items:center;gap:18px;margin:18px 0;padding:16px;border:1px solid #e5e7eb;border-radius:10px;background:#faf9fc}.event-qr-card>div{display:grid;gap:8px}.event-qr-card span{font-size:0.75rem;color:var(--muted);font-weight:700}.event-qr-card img{border-radius:10px}.attendance-title{margin:22px 0 10px}.form-section{margin:8px 0 -4px;font-size:.8rem;text-transform:uppercase;letter-spacing:.06em;color:var(--primary)}.field-hint{display:block;font-weight:500;color:var(--muted);margin-top:4px}.poster-current{display:flex;gap:14px;align-items:center;flex-wrap:wrap}.poster-current img{width:160px;height:90px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb}.event-view-poster{width:100%;max-height:260px;object-fit:cover;border-radius:10px;margin-bottom:14px}.attendance-form{display:flex;gap:7px;align-items:center}.attendance-form select{min-width:110px;border:1px solid #d1d5db;border-radius:8px;padding:8px;background:#fff}.attendance-form .btn{min-height:38px;padding:8px 10px}.attendance-table small{display:block;color:var(--muted);margin-top:3px}@media(max-width:900px){.event-stats,.attendance-summary{grid-template-columns:repeat(2,1fr)}}@media(max-width:600px){.event-stats,.attendance-summary{grid-template-columns:1fr}.event-qr-card{flex-direction:column;align-items:flex-start}.attendance-form{min-width:180px}}
.attendance-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.certificate-issue{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.certificate-issue .muted{font-size:.85rem}
.event-day-tools{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0;padding:14px;border:1px dashed var(--border,#e5e7eb);border-radius:12px}.event-media-admin{margin:8px 0 18px}.event-media-note{margin:0 0 10px;font-size:.85rem}.event-media-upload{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px}.event-media-upload input[name=caption]{flex:1;min-width:180px}.event-media-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px;margin-bottom:10px}.event-media-tile{position:relative;aspect-ratio:1;border-radius:10px;overflow:hidden;background:#0f0a1e}.event-media-tile img,.event-media-tile video{width:100%;height:100%;object-fit:cover;display:block}.event-media-tile form{position:absolute;top:4px;right:4px}.event-media-tile .icon-btn{background:rgba(255,255,255,.92)}.event-media-kind{position:absolute;left:6px;bottom:6px;color:#fff;font-size:.8rem;text-shadow:0 1px 3px #000}.ticket-code{display:block;font-family:ui-monospace,Menlo,Consolas,monospace;color:var(--muted);letter-spacing:.06em}
</style>
@endsection
