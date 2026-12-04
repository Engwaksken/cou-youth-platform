{{-- One lesson's fields. $prefix is '' for a single lesson, or e.g. "lessons[0]" in the multi-lesson form. --}}
@php
    $lesson ??= null;
    $prefix ??= '';
    $field = fn (string $name) => $prefix === '' ? $name : $prefix.'['.$name.']';
    $type = $lesson?->media_type ?? '';
    $dt = fn ($value) => $value ? $value->format('Y-m-d\TH:i') : '';
@endphp
<div class="form-grid lesson-fields" data-lesson-media>
    <label>Lesson title<input placeholder="e.g. Who is Jesus?" name="{{ $field('title') }}" value="{{ $lesson?->title }}" required maxlength="190"></label>
    <label>Position<input placeholder="Next in order" name="{{ $field('position') }}" type="number" min="1" value="{{ $lesson?->position }}"></label>
    <label>Opens on<input name="{{ $field('available_from') }}" type="datetime-local" value="{{ $dt($lesson?->available_from) }}"><small>Leave blank to open straight away.</small></label>
    <label>Closes on<input name="{{ $field('available_until') }}" type="datetime-local" value="{{ $dt($lesson?->available_until) }}"><small>Leave blank to keep it open.</small></label>
    <label class="span-2">Lesson content<textarea placeholder="Lesson text, Bible passages and questions" name="{{ $field('body') }}" rows="4">{{ $lesson?->body }}</textarea></label>
    <label>Lesson media<select name="{{ $field('media_type') }}" data-media-type>
        <option value="">No media</option>
        @foreach(\App\Models\Lesson::MEDIA_TYPES as $key => $option)<option value="{{ $key }}" @selected($type === $key)>{{ $option['label'] }}</option>@endforeach
    </select></label>
    <label data-media-url @if($type !== 'url') hidden @endif>Link<input placeholder="e.g. https://www.youtube.com/watch?v=..." name="{{ $field('media_url') }}" type="url" value="{{ $lesson?->media_url }}" @disabled($type !== 'url')></label>
    <label data-media-file @if($type === '' || $type === 'url') hidden @endif>Upload file
        <input name="{{ $field('media_file') }}" type="file" data-accepts='@json(collect(\App\Models\Lesson::MEDIA_TYPES)->map(fn ($o) => ['accept' => $o['accept'], 'max' => $o['max_kb'] ? round($o['max_kb'] / 1024).' MB' : null, 'mimes' => $o['mimes']]))' @disabled($type === '' || $type === 'url')>
        <small data-file-format></small>
        @if($lesson?->hasFile())<small data-saved-file data-saved-type="{{ $lesson->media_type }}">Saved: <a href="{{ route('admin.courses.lessons.media', [$lesson->course_id, $lesson]) }}" target="_blank" rel="noopener">{{ $lesson->media_name ?: 'current file' }}</a>. Choose a file only to replace it.</small>@endif
    </label>
    <label class="checkbox span-2"><input type="checkbox" name="{{ $field('is_published') }}" value="1" @checked($lesson?->is_published ?? true)> Published</label>
</div>
