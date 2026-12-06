{{-- One lesson's fields, in tabs: Details, Notes, Quiz, Assignment. $prefix is '' for a single lesson, or e.g. "lessons[0]" in the multi-lesson form. --}}
@php
    $lesson ??= null;
    $prefix ??= '';
    $field = fn (string $name) => $prefix === '' ? $name : $prefix.'['.$name.']';
    $tabPrefix = 'lesson-'.($lesson?->id ?? 'new-'.(preg_replace('/\D|_/', '', $prefix) ?: (str_contains($prefix, '__INDEX__') ? '__INDEX__' : '0')));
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
    $existingQuiz = $lesson ? \App\Models\CourseQuiz::query()->where('lesson_id', $lesson->id)->withCount('questions')->latest('id')->first() : null;
    $submissionCount = $lesson ? $lesson->assignmentSubmissions()->count() : 0;
    $toReview = $lesson ? $lesson->assignmentSubmissions()->where('status', 'submitted')->count() : 0;
@endphp
<div class="lesson-fields" data-lesson-media>
<x-admin.form-tabs :prefix="$tabPrefix" :tabs="['details' => 'Details', 'notes' => 'Notes', 'quiz' => 'Quiz', 'assignment' => 'Assignment']">
    <x-admin.form-tab name="details">
        <div class="form-grid">
            <label class="span-2">Lesson title<input placeholder="e.g. Who is Jesus?" name="{{ $field('title') }}" value="{{ $lesson?->title }}" required maxlength="190"><small>Clear and descriptive.</small></label>
            <label>Duration<select name="{{ $field('duration_minutes') }}">
                <option value="">Not set</option>
                @foreach(\App\Models\Lesson::DURATIONS as $minutes)<option value="{{ $minutes }}" @selected((int) $lesson?->duration_minutes === $minutes)>{{ \App\Models\Lesson::durationLabelFor($minutes) }}</option>@endforeach
            </select><small>How long the lesson takes. Recommended: 30–45 mins.</small></label>
            <label>Position<input placeholder="Next in order" name="{{ $field('position') }}" type="number" min="1" value="{{ $lesson?->position }}"></label>
            <label>Lesson media<select name="{{ $field('media_type') }}" data-media-type>
                <option value="">No media</option>
                @foreach(\App\Models\Lesson::MEDIA_TYPES as $key => $option)<option value="{{ $key }}" @selected($type === $key)>{{ $option['label'] }}</option>@endforeach
            </select><small>Recommended: a 5–15 minute video.</small></label>
            <label data-media-url @if($type !== 'url') hidden @endif>Link<input placeholder="e.g. https://www.youtube.com/watch?v=..." name="{{ $field('media_url') }}" type="url" value="{{ $lesson?->media_url }}" @disabled($type !== 'url')></label>
            <label data-media-file @if($type === '' || $type === 'url') hidden @endif>Upload file
                <input name="{{ $field('media_file') }}" type="file" data-accepts='@json(collect(\App\Models\Lesson::MEDIA_TYPES)->map(fn ($o) => ['accept' => $o['accept'], 'max' => $o['icon'] !== 'fa-file-image' && $o['max_kb'] ? round($o['max_kb'] / 1024).' MB' : null, 'mimes' => $o['mimes']]))' @disabled($type === '' || $type === 'url')>
                <small data-file-format></small>
                @if($lesson?->hasFile())<small data-saved-file data-saved-type="{{ $lesson->media_type }}">Saved: <a href="{{ route('admin.courses.lessons.media', [$lesson->course_id, $lesson]) }}" target="_blank" rel="noopener">{{ $lesson->media_name ?: 'current file' }}</a>. Choose a file only to replace it.</small>@endif
            </label>
            <label class="checkbox span-2 lesson-publish"><input type="checkbox" name="{{ $field('is_published') }}" value="1" @checked($lesson?->is_published ?? true)> Published</label>
        </div>
    </x-admin.form-tab>

    <x-admin.form-tab name="notes">
        <p class="muted lesson-tab-intro">The lesson notes youth read: teaching first, then activity and reflection.</p>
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
    </x-admin.form-tab>

    <x-admin.form-tab name="quiz">
        @if($existingQuiz)
            <div class="lesson-linked">
                <i class="fas fa-circle-question" aria-hidden="true"></i>
                <div><strong>{{ $existingQuiz->title }}</strong><small>{{ $existingQuiz->questions_count }} {{ \Illuminate\Support\Str::plural('question', $existingQuiz->questions_count) }} · {{ $existingQuiz->is_published ? 'Published' : 'Draft' }}</small></div>
                <a class="btn btn-light" href="{{ route('admin.courses.quizzes.index', $lesson->course_id) }}">Edit questions</a>
            </div>
        @else
            <p class="muted lesson-tab-intro">Write up to {{ \App\Services\Courses\LessonQuizBuilder::QUESTIONS }} multiple-choice questions and pick the right answer for each. Leave a question blank to skip it, or the whole tab blank for no quiz. You can add other question types later from Quizzes.</p>
            @for($q = 0; $q < \App\Services\Courses\LessonQuizBuilder::QUESTIONS; $q++)
                <fieldset class="lesson-question">
                    <legend>Question {{ $q + 1 }}</legend>
                    <label class="lesson-question-text"><span class="sr-only">Question {{ $q + 1 }}</span><input name="{{ $field('quiz_questions') }}[{{ $q }}][question]" maxlength="500" placeholder="{{ $q === 0 ? 'e.g. Who is the Son of God?' : 'Question '.($q + 1).' (optional)' }}"></label>
                    <div class="lesson-options">
                        @for($o = 0; $o < \App\Services\Courses\LessonQuizBuilder::OPTIONS; $o++)
                            <div class="lesson-option">
                                <input type="radio" name="{{ $field('quiz_questions') }}[{{ $q }}][correct]" value="{{ $o }}" id="{{ $tabPrefix }}-q{{ $q }}-c{{ $o }}" aria-label="Answer {{ chr(65 + $o) }} is right">
                                <label for="{{ $tabPrefix }}-q{{ $q }}-c{{ $o }}" class="lesson-option-letter" title="Mark as the right answer">{{ chr(65 + $o) }}</label>
                                <input name="{{ $field('quiz_questions') }}[{{ $q }}][options][{{ $o }}]" maxlength="190" placeholder="Answer {{ chr(65 + $o) }}" aria-label="Question {{ $q + 1 }} answer {{ chr(65 + $o) }}">
                            </div>
                        @endfor
                    </div>
                </fieldset>
            @endfor
            <small class="muted">Select the letter beside the right answer. The pass mark is the course pass mark.</small>
        @endif
    </x-admin.form-tab>

    <x-admin.form-tab name="assignment">
        <p class="muted lesson-tab-intro">Give youth a task to hand in, such as a short reflection, a Bible study write-up or a photo of a service project. A leader approves it or asks for changes.</p>
        <div class="form-grid">
            <label class="span-2">Assignment instructions
                <textarea name="{{ $field('assignment_instructions') }}" rows="5" maxlength="5000" placeholder="e.g. Read Luke 10:25-37. In 150 words, describe one way you will be a good neighbour this week, then do it and share what happened.">{{ $lesson?->assignment_instructions }}</textarea>
                <small>Leave blank for no assignment.</small>
            </label>
            <label>How youth hand it in<select name="{{ $field('assignment_submission') }}">
                @foreach(\App\Models\Lesson::SUBMISSION_TYPES as $key => $label)<option value="{{ $key }}" @selected(($lesson?->assignment_submission ?? 'either') === $key)>{{ $label }}</option>@endforeach
            </select><small>Files: PDF, Word, PowerPoint, text or images, up to 10 MB.</small></label>
            <label class="checkbox"><input type="checkbox" name="{{ $field('assignment_required') }}" value="1" @checked($lesson?->assignment_required)> Must be handed in before the lesson can be marked complete</label>
        </div>
        @if($lesson && $submissionCount > 0)
            <div class="lesson-linked">
                <i class="fas fa-inbox" aria-hidden="true"></i>
                <div><strong>{{ $submissionCount }} {{ \Illuminate\Support\Str::plural('submission', $submissionCount) }}</strong><small>{{ $toReview }} waiting for review</small></div>
                <a class="btn btn-light" href="{{ route('admin.courses.assignments.index', [$lesson->course_id, 'lesson' => $lesson->id]) }}">Review</a>
            </div>
        @endif
    </x-admin.form-tab>
</x-admin.form-tabs>
</div>
@once
<style>
.lesson-tab-intro{margin:0 0 12px;font-size:.85rem}
.lesson-question{border:1px solid var(--border);border-radius:12px;padding:10px 12px 12px;margin:0 0 10px;background:#fff}
.lesson-question legend{padding:0 6px;font-weight:800;color:var(--primary);font-size:.8125rem}
.lesson-question-text{display:block}.lesson-question-text input,.lesson-option input:not([type=radio]){width:100%;border:1px solid #d0d5dd;border-radius:10px;padding:9px 11px}
.lesson-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-top:8px}
.lesson-option{position:relative;display:flex;align-items:center;gap:6px}
.lesson-option input[type=radio]{position:absolute;opacity:0;width:1px;height:1px}
.lesson-option-letter{flex:0 0 30px;height:30px;display:grid;place-items:center;border-radius:50%;border:2px solid #d0d5dd;font-weight:800;font-size:.8rem;color:var(--muted);cursor:pointer}
.lesson-option input[type=radio]:checked+.lesson-option-letter{background:#15803d;border-color:#15803d;color:#fff}
.lesson-option input[type=radio]:focus-visible+.lesson-option-letter{outline:3px solid var(--primary);outline-offset:2px}
.lesson-linked{display:flex;gap:12px;align-items:center;margin-top:12px;padding:12px 14px;border:1px solid var(--border);border-radius:12px;background:var(--primary-soft)}
.lesson-linked>i{color:var(--primary);font-size:1.2rem}.lesson-linked>div{flex:1}.lesson-linked small{display:block;color:var(--muted)}
.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
@media(max-width:600px){.lesson-options{grid-template-columns:1fr}}
</style>
@endonce
