@extends('youth.layout')
@section('title', $lifeGroup->name.' meetings | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>{{ $lifeGroup->name }}: <span class="scribble">meetings</span></h1>
    <p>Record each meeting and who came. Members not marked are counted as absent.</p>
</section>

@if($errors->any())<div class="form-errors" role="alert">{{ $errors->first() }}</div>@endif

<div class="meet-grid">
    <form class="card meet-form" method="POST" action="{{ route('life-groups.meetings.store', $lifeGroup) }}">
        @csrf
        <h2>Record a meeting</h2>
        <label>Date <input type="date" name="held_on" value="{{ old('held_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></label>
        <label>Topic or Bible passage <input type="text" name="topic" value="{{ old('topic') }}" maxlength="190" placeholder="e.g. John 15: Abide in me"></label>
        <label>Notes (optional) <textarea placeholder="What you discussed, prayer points" name="notes" rows="3" maxlength="2000">{{ old('notes') }}</textarea></label>

        <fieldset>
            <legend>Attendance ({{ $members->count() }} members)</legend>
            @forelse($members as $member)
                <div class="meet-row">
                    <span>{{ $member->name }}</span>
                    <select name="attendance[{{ $member->user_id }}]" aria-label="Attendance for {{ $member->name }}">
                        @foreach(['present' => 'Present', 'absent' => 'Absent', 'excused' => 'Excused'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('attendance.'.$member->user_id, 'present') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @empty
                <p class="muted">No active members yet.</p>
            @endforelse
        </fieldset>

        <button class="btn btn-primary" type="submit"><i class="fas fa-check"></i> Save meeting</button>
    </form>

    <section class="card">
        <h2>Recent meetings</h2>
        @forelse($meetings as $meeting)
            <div class="meet-row">
                <span><strong>{{ $meeting->held_on->format('D d M Y') }}</strong>@if($meeting->topic)<br><small class="muted">{{ $meeting->topic }}</small>@endif</span>
                <span>{{ $meeting->present_count }} of {{ $meeting->attendances_count }} present</span>
            </div>
        @empty
            <p class="muted">No meetings recorded yet.</p>
        @endforelse
    </section>
</div>

<style>
.meet-grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:18px;align-items:start}
.meet-form{display:grid;gap:12px}
.meet-form label{display:grid;gap:6px;font-weight:700}
.meet-form input,.meet-form textarea,.meet-form select{font:inherit;padding:8px 12px;border:1.5px solid var(--line);border-radius:12px;background:#fff}
.meet-form fieldset{border:0;padding:0;margin:0;display:grid;gap:8px}
.meet-form legend{font-weight:800;margin-bottom:6px}
.meet-row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid var(--line)}
.card h2{font-size:1.1rem;margin:0 0 8px}
.form-errors{margin-bottom:18px;padding:13px 16px;border-radius:14px;background:var(--coral-soft);border:1.5px solid var(--coral);font-weight:600}
@media(max-width:860px){.meet-grid{grid-template-columns:1fr}}
</style>
@endsection
