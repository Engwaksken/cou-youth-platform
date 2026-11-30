{{-- Track fields. Expects $track (null when creating) and $courses. Courses run in the order listed. --}}
@php $selected = $track ? $track->courses->pluck('id')->all() : []; @endphp
<x-admin.form-tabs :prefix="'track-'.($track?->id ?? 'new')" :tabs="['details' => 'Track details', 'courses' => 'Courses']">
    <x-admin.form-tab name="details">
        <div class="form-grid">
            <label>Title<input name="title" value="{{ $track?->title }}" required maxlength="180" placeholder="e.g. Servant Leadership Foundations"></label>
            <label>Level<select name="level">@foreach(\App\Models\AcademyTrack::LEVELS as $value => $label)<option value="{{ $value }}" @selected(($track?->level ?? 'foundation') === $value)>{{ $label }}</option>@endforeach</select></label>
            <x-admin.unit-select :selected="$track?->organisation_unit_id" />
            <label class="checkbox span-full"><input type="hidden" name="is_published" value="0"><input type="checkbox" name="is_published" value="1" @checked($track?->is_published)> Published to youth</label>
            <label class="span-full">Description<textarea placeholder="What this track covers and who it is for" name="description" rows="5" maxlength="5000">{{ $track?->description }}</textarea></label>
        </div>
    </x-admin.form-tab>
    <x-admin.form-tab name="courses">
        <p class="muted" style="margin:0 0 10px">To earn the certificate, members must finish each course, pass its published quizzes, and get a leader's sign-off.</p>
        <div class="course-picker">
            @forelse($courses as $course)
                <label><input type="checkbox" name="course_ids[]" value="{{ $course->id }}" @checked(in_array((int) $course->id, array_map('intval', $selected), true))> {{ $course->title }}@unless($course->is_published) <small>(draft)</small>@endunless</label>
            @empty
                <span class="muted">Create courses first under Courses.</span>
            @endforelse
        </div>
    </x-admin.form-tab>
</x-admin.form-tabs>
