{{-- One lesson's fields. $prefix is '' for a single lesson, or e.g. "lessons[0]" in the multi-lesson form. --}}
@php
    $lesson ??= null;
    $prefix ??= '';
    $field = fn (string $name) => $prefix === '' ? $name : $prefix.'['.$name.']';
    $type = $lesson?->media_type ?? '';
    // Word targets from the recommended lesson structure, for the live counters.
    $wordTargets = ['introduction' => [100, 150], 'body' => [500, 1000]];
    $lineTargets = ['objectives' => [3, 5], 'bible_references' => [2, 5], 'reflection_questions' => [3, 5]];
    $rows = ['introduction' => 3, 'objectives' => 4, 'body' => 8, 'bible_references' => 3, 'practical_activity' => 3, 'reflection_questions' => 4, 'memory_verse' => 2, 'closing_prayer' => 3];
    $placeholders = [
        'introduction' => 'Set the scene: why this topic matters for young people today',
        'objectives' => "Understand who Jesus is\nExplain why the cross matters\nRespond in personal prayer",
        'body' => 'The main teaching for this lesson',
        'bible_references' => "John 3:16-18\nRomans 5:8",
        'practical_activity' => 'e.g. In pairs, share one way you can show kindness this week',
        'reflection_questions' => "What did this lesson teach you about God?\nWhat will you do differently this week?",
        'memory_verse' => 'e.g. "For God so loved the world…" (John 3:16)',
        'closing_prayer' => 'A short prayer to end the lesson',
    ];
    $groups = [
        'Teaching' => ['introduction', 'objectives', 'body', 'bible_references'],
        'Activity & reflection' => ['practical_activity', 'reflection_questions', 'memory_verse', 'closing_prayer'],
    ];
@endphp
<div class="lesson-fields" data-lesson-media>
    <div class="form-grid">
        <label class="span-2">Lesson title<input placeholder="e.g. Who is Jesus?" name="{{ $field('title') }}" value="{{ $lesson?->title }}" required maxlength="190"><small>Clear and descriptive.</small></label>
        <label>Duration<select name="{{ $field('duration_minutes') }}">
            <option value="">Not set</option>
            @foreach(\App\Models\Lesson::DURATIONS as $minutes)<option value="{{ $minutes }}" @selected((int) $lesson?->duration_minutes === $minutes)>{{ \App\Models\Lesson::durationLabelFor($minutes) }}</option>@endforeach
        </select><small>How long the lesson takes. Recommended: 30–45 mins.</small></label>
        <label>Position<input placeholder="Next in order" name="{{ $field('position') }}" type="number" min="1" value="{{ $lesson?->position }}"></label>
    </div>

    @foreach($groups as $groupLabel => $fields)
        <details class="lesson-part" @if($loop->first) open @endif>
            <summary>{{ $groupLabel }} <span class="muted">{{ collect($fields)->map(fn ($f) => \App\Models\Lesson::SECTIONS[$f][0])->join(' · ') }}</span></summary>
            <div class="form-grid">
                @foreach($fields as $name)
                    @php([$heading, $hint] = \App\Models\Lesson::SECTIONS[$name])
                    <label class="span-2">{{ $heading }}
                        <textarea name="{{ $field($name) }}" rows="{{ $rows[$name] }}" placeholder="{{ $placeholders[$name] }}"
                            @isset($wordTargets[$name]) data-count="words" data-min="{{ $wordTargets[$name][0] }}" data-max="{{ $wordTargets[$name][1] }}" @endisset
                            @isset($lineTargets[$name]) data-count="lines" data-min="{{ $lineTargets[$name][0] }}" data-max="{{ $lineTargets[$name][1] }}" @endisset>{{ $lesson?->{$name} }}</textarea>
                        <small>{{ $hint }} <span data-counter aria-live="polite"></span></small>
                    </label>
                @endforeach
            </div>
        </details>
    @endforeach

    <details class="lesson-part" @if($type !== '') open @endif>
        <summary>Video teaching &amp; media <span class="muted">Recommended: a 5–15 minute video</span></summary>
        <div class="form-grid">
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
        </div>
    </details>

    <label class="checkbox lesson-publish"><input type="checkbox" name="{{ $field('is_published') }}" value="1" @checked($lesson?->is_published ?? true)> Published</label>
</div>
