{{-- Track fields. Expects $track (null when creating) and $courses. Courses run in the order listed. --}}
@php $selected = $track ? $track->courses->pluck('id')->all() : []; @endphp
<div class="form-grid">
    <label>Title<input name="title" value="{{ $track?->title }}" required maxlength="180" placeholder="e.g. Servant Leadership Foundations"></label>
    <label>Level<select name="level">@foreach(\App\Models\AcademyTrack::LEVELS as $value => $label)<option value="{{ $value }}" @selected(($track?->level ?? 'foundation') === $value)>{{ $label }}</option>@endforeach</select></label>
    <label>Church unit ID<input name="organisation_unit_id" type="number" value="{{ $track?->organisation_unit_id }}" placeholder="Blank for all church"></label>
    <label class="checkbox"><input type="hidden" name="is_published" value="0"><input type="checkbox" name="is_published" value="1" @checked($track?->is_published)> Published to youth</label>
    <label class="span-2">Description<textarea name="description" rows="3" maxlength="5000">{{ $track?->description }}</textarea></label>
    <div class="span-2">
        <strong style="font-size:.8125rem;color:#475467">Courses in this track</strong>
        <div class="course-picker">
            @forelse($courses as $course)
                <label><input type="checkbox" name="course_ids[]" value="{{ $course->id }}" @checked(in_array((int) $course->id, array_map('intval', $selected), true))> {{ $course->title }}@unless($course->is_published) <small>(draft)</small>@endunless</label>
            @empty
                <span class="muted">Create courses first under Courses.</span>
            @endforelse
        </div>
        <small class="muted">To earn the certificate, members must finish each course, pass its published quizzes, and get a leader's sign-off.</small>
    </div>
</div>
