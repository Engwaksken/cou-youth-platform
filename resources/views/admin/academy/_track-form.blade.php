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
        @php($selectedIds = array_map('intval', $selected))
        <div class="course-picker" data-course-picker>
            @if($courses->isNotEmpty())
                <div class="course-picker-bar">
                    <input type="search" placeholder="Search courses" aria-label="Search courses" data-course-search>
                    <span class="course-picker-count" data-course-count aria-live="polite">{{ count($selectedIds) }} selected</span>
                </div>
            @endif
            <div class="course-picker-list" role="group" aria-label="Courses in this track">
                @forelse($courses as $course)
                    <label class="course-option" data-course-title="{{ \Illuminate\Support\Str::lower($course->title) }}">
                        <input type="checkbox" name="course_ids[]" value="{{ $course->id }}" @checked(in_array((int) $course->id, $selectedIds, true))>
                        <span class="course-option-text">
                            <strong>{{ $course->title }}</strong>
                            <small>{{ $course->lessons_count ?? 0 }} {{ \Illuminate\Support\Str::plural('lesson', $course->lessons_count ?? 0) }}</small>
                        </span>
                        <span class="badge {{ $course->is_published ? 'badge-success' : 'badge-warning' }}">{{ $course->is_published ? 'Published' : 'Draft' }}</span>
                    </label>
                @empty
                    <span class="muted course-picker-empty">Create courses first under Courses.</span>
                @endforelse
                @if($courses->isNotEmpty())
                    <span class="muted course-picker-empty" data-course-none hidden>No courses match your search.</span>
                @endif
            </div>
        </div>
    </x-admin.form-tab>
</x-admin.form-tabs>
