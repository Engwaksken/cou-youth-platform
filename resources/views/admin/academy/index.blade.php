@extends('admin.layout')
@section('title','Leadership Academy')
@section('content')
<div class="page-head">
    <div>
        <h1><i class="fas fa-graduation-cap"></i> Leadership Academy</h1>
        <p>Leadership tracks, certificate sign-off, and one-to-one mentorships.</p>
    </div>
    <div class="actions">
        <button class="btn btn-light" data-open-modal="mentorship-create"><i class="fas fa-handshake"></i> Pair Mentor</button>
        <button class="btn btn-primary" data-open-modal="track-create"><i class="fas fa-plus"></i> Add Track</button>
    </div>
</div>

<div class="grid stats-grid academy-stats">
    @foreach([['Tracks',$stats['tracks'],'fa-route'],['Certified leaders',$stats['certified'],'fa-award'],['Awaiting sign-off',$stats['pending'],'fa-inbox'],['Active mentorships',$stats['active_mentorships'],'fa-handshake']] as [$label,$value,$icon])
        <div class="card stat-card"><div class="stat-icon"><i class="fas {{ $icon }}"></i></div><div><strong>{{ number_format((int) $value) }}</strong><span>{{ $label }}</span></div></div>
    @endforeach
</div>

<div data-tabs>
    <div class="tabs">
        <button class="tab active" data-tab-target="academy-tracks"><i class="fas fa-route"></i> Tracks <span class="tab-count">{{ $tracks->count() }}</span></button>
        <button class="tab" data-tab-target="academy-signoff"><i class="fas fa-inbox"></i> Sign-off <span class="tab-count">{{ $pending->count() }}</span></button>
        <button class="tab" data-tab-target="academy-mentoring"><i class="fas fa-handshake"></i> Mentorships <span class="tab-count">{{ $mentorships->total() }}</span></button>
    </div>

    <section id="academy-tracks" class="tab-panel active">
        <div class="card table-card"><div class="table-wrap"><table>
            <thead><tr><th>Track</th><th>Level</th><th>Courses</th><th>Church unit</th><th>Certified</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($tracks as $track)
                <tr>
                    <td><strong>{{ $track->title }}</strong><small>{{ \Illuminate\Support\Str::limit($track->description, 90) }}</small></td>
                    <td>{{ $track->levelLabel() }}</td>
                    <td>{{ $track->courses->count() }}<small>{{ $track->courses->pluck('title')->implode(', ') }}</small></td>
                    <td>{{ $track->organisationUnit?->name ?: 'All Church' }}</td>
                    <td>{{ $track->certified_count }}</td>
                    <td><span class="badge {{ $track->is_published ? 'badge-success' : 'badge-warning' }}">{{ $track->is_published ? 'Published' : 'Draft' }}</span></td>
                    <td><button class="icon-btn" title="Edit" data-open-modal="track-edit-{{ $track->id }}"><i class="fas fa-pen"></i></button></td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No leadership tracks yet. Add one and choose the courses it includes.</td></tr>
            @endforelse
            </tbody>
        </table></div></div>
    </section>

    <section id="academy-signoff" class="tab-panel">
        @forelse($pending as $cert)
            <article class="card signoff-card">
                <h3>{{ $cert->user?->name }} · {{ $cert->track?->title }}</h3>
                <small class="muted">Requested {{ $cert->requested_at?->format('d M Y H:i') }}</small>
                @if($cert->progress)
                    <ul class="signoff-courses">
                        @foreach($cert->progress['courses'] as $row)
                            <li><i class="fas {{ $row['done'] ? 'fa-circle-check ok' : 'fa-circle-xmark no' }}"></i> {{ $row['course']->title }}@if($row['quizzes_total']) <small>({{ $row['quizzes_passed'] }}/{{ $row['quizzes_total'] }} quizzes passed)</small>@endif</li>
                        @endforeach
                    </ul>
                @endif
                <form method="post" action="{{ route('admin.academy.certifications.review', $cert) }}" class="review-form">
                    @csrf @method('PUT')
                    <input name="notes" maxlength="2000" placeholder="Note to the member (optional)">
                    <button class="btn btn-primary" name="decision" value="certify" @disabled($cert->progress && ! $cert->progress['complete'])><i class="fas fa-award"></i> Sign off certificate</button>
                    <button class="btn btn-light" name="decision" value="decline"><i class="fas fa-rotate-left"></i> Return</button>
                </form>
            </article>
        @empty
            <div class="card empty">No certificates waiting for sign-off.</div>
        @endforelse
    </section>

    <section id="academy-mentoring" class="tab-panel">
        <div class="card table-card"><div class="table-wrap"><table>
            <thead><tr><th>Mentor</th><th>Mentee</th><th>Track</th><th>Check-ins</th><th>Last met</th><th>Status</th><th>Update</th></tr></thead>
            <tbody>
            @forelse($mentorships as $m)
                <tr>
                    <td><strong>{{ $m->mentor?->name }}</strong><small>{{ $m->organisationUnit?->name ?: 'All Church' }}</small></td>
                    <td>{{ $m->mentee?->name }}</td>
                    <td>{{ $m->track?->title ?: '—' }}</td>
                    <td>{{ $m->checkins_count }}</td>
                    <td>{{ $m->checkins_max_met_on ? \Illuminate\Support\Carbon::parse($m->checkins_max_met_on)->format('d M Y') : 'Not yet' }}</td>
                    <td><span class="badge {{ $m->status === 'active' ? 'badge-success' : ($m->status === 'ended' ? 'badge-danger' : 'badge-warning') }}">{{ ucfirst($m->status) }}</span></td>
                    <td><form method="post" action="{{ route('admin.academy.mentorships.update', $m) }}" class="inline-form">@csrf @method('PUT')<input type="hidden" name="goals" value="{{ $m->goals }}"><select name="status">@foreach(\App\Models\Mentorship::STATUSES as $s)<option value="{{ $s }}" @selected($m->status === $s)>{{ ucfirst($s) }}</option>@endforeach</select><button class="btn btn-primary" title="Save"><i class="fas fa-check"></i></button></form></td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No mentorships yet.</td></tr>
            @endforelse
            </tbody>
        </table></div><div class="pagination">{{ $mentorships->links() }}</div></div>
    </section>
</div>

<div id="track-create" class="modal"><div class="modal-card large"><div class="modal-head"><h2><i class="fas fa-plus"></i> Add Leadership Track</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.academy.tracks.store') }}">@csrf @include('admin.academy._track-form', ['track' => null])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save Track</button></div></form>
</div></div>

@foreach($tracks as $track)
<div id="track-edit-{{ $track->id }}" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Edit {{ $track->title }}</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.academy.tracks.update', $track) }}">@csrf @method('PUT') @include('admin.academy._track-form', ['track' => $track])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Update Track</button></div></form>
</div></div>
@endforeach

<div id="mentorship-create" class="modal"><div class="modal-card"><div class="modal-head"><h2><i class="fas fa-handshake"></i> Pair a Mentor</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.academy.mentorships.store') }}">@csrf
        <div class="form-grid">
            <label class="span-2">Mentor (email or phone)<input placeholder="Email or phone number" name="mentor" value="{{ old('mentor') }}" required maxlength="254"></label>
            <label class="span-2">Mentee (email or phone)<input placeholder="Email or phone number" name="mentee" value="{{ old('mentee') }}" required maxlength="254"></label>
            <x-admin.unit-select :selected="old('organisation_unit_id')" />
            <label>Start date<input name="started_on" type="date" value="{{ old('started_on', now()->toDateString()) }}"></label>
            <label class="span-2">Track (optional)<select name="academy_track_id"><option value="">None</option>@foreach($tracks as $track)<option value="{{ $track->id }}">{{ $track->title }}</option>@endforeach</select></label>
            <label class="span-2">Goals<textarea placeholder="What the mentee hopes to grow in" name="goals" rows="3" maxlength="3000">{{ old('goals') }}</textarea></label>
        </div>
        <p class="muted safety-copy"><i class="fas fa-shield-halved"></i> Mentors must be adults. Teen mentees need guardian consent first. Mentors and mentees both see the check-in notes.</p>
        <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-handshake"></i> Pair</button></div>
    </form>
</div></div>

<style>
.academy-stats{grid-template-columns:repeat(4,minmax(0,1fr))}
.signoff-card{margin-bottom:12px}.signoff-card h3{margin:0 0 4px}.signoff-courses{list-style:none;padding:0;margin:12px 0;display:grid;gap:6px}.signoff-courses .ok{color:#15803d}.signoff-courses .no{color:#b91c1c}
.review-form{display:flex;gap:8px;flex-wrap:wrap}.review-form input{flex:1;min-width:200px;border:1px solid #d0d5dd;border-radius:10px;padding:10px 11px}
.inline-form{display:flex;gap:6px}.inline-form select{border:1px solid #d1d5db;border-radius:8px;padding:8px;background:#fff}
.course-picker{max-height:340px;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));overflow:auto;border:1px solid #e5e7eb;border-radius:10px;padding:8px;display:grid;gap:4px}.course-picker label{display:flex;gap:8px;align-items:center;font-weight:500}
.safety-copy{font-size:.8rem;margin-top:12px}
@media(max-width:900px){.academy-stats{grid-template-columns:repeat(2,1fr)}}
</style>
@endsection
