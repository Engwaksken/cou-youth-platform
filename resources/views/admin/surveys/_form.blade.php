{{--
    Survey fields with a Google Forms-style question builder. Expects $survey (null when creating).
    Questions are cards: keep adding them, drag (or use the arrows) to reorder, duplicate or delete.
    Cards left without a question are ignored. Builder behaviour lives in _builder-assets.
--}}
@php
    $locked = $survey && $survey->responses_count > 0;
    $formKey = $survey ? (string) $survey->id : 'new';
    // After a failed save, rebuild this form from what was submitted so nothing is lost.
    $useOld = old('_survey_form') === $formKey;
    $val = fn (string $key, $default) => $useOld ? old($key, $default) : $default;
    $dt = fn ($value) => $value ? $value->format('Y-m-d\TH:i') : null;

    if ($useOld) {
        $questions = collect((array) old('questions', []))->map(fn ($q) => [
            'prompt' => (string) ($q['prompt'] ?? ''),
            'help_text' => (string) ($q['help_text'] ?? ''),
            'type' => (string) ($q['type'] ?? 'single_choice'),
            'options' => is_array($q['options'] ?? null) ? $q['options'] : preg_split('/\R/', (string) ($q['options'] ?? '')),
            'is_required' => filter_var(is_array($q['is_required'] ?? null) ? end($q['is_required']) : ($q['is_required'] ?? false), FILTER_VALIDATE_BOOLEAN),
        ]);
    } else {
        $questions = ($survey ? $survey->questions : collect())->map(fn ($q) => [
            'prompt' => $q->prompt, 'help_text' => $q->help_text, 'type' => $q->type,
            'options' => $q->options ?? [], 'is_required' => $q->is_required,
        ]);
    }
    if ($questions->isEmpty()) {
        $questions = collect([null]);
    }
    $questions = $questions->values();
@endphp
<input type="hidden" name="_survey_form" value="{{ $formKey }}">
<x-admin.form-tabs :prefix="'survey-'.$formKey" :tabs="['settings' => 'Settings', 'questions' => 'Questions']">
<x-admin.form-tab name="settings">
<div class="form-grid">
    <label class="span-2">Title<input name="title" value="{{ $val('title', $survey?->title) }}" required maxlength="200" placeholder="e.g. Youth Week feedback"></label>
    <label class="span-2">Introduction<textarea name="description" rows="2" maxlength="3000" placeholder="Why you're asking and how answers will be used">{{ $val('description', $survey?->description) }}</textarea></label>
    <label>Status<select name="status">@foreach(\App\Models\Survey::STATUSES as $value => $label)<option value="{{ $value }}" @selected($val('status', $survey?->status ?? 'draft') === $value)>{{ $label }}</option>@endforeach</select></label>
    <label>Audience<select name="audience_age_category">@foreach(\App\Models\Survey::AUDIENCES as $value => $label)<option value="{{ $value }}" @selected($val('audience_age_category', $survey?->audience_age_category ?? 'all') === $value)>{{ $label }}</option>@endforeach</select></label>
    <label>Opens<input name="opens_at" type="datetime-local" value="{{ $val('opens_at', $dt($survey?->opens_at)) }}"></label>
    <label>Closes<input name="closes_at" type="datetime-local" value="{{ $val('closes_at', $dt($survey?->closes_at)) }}"></label>
    <x-admin.unit-select :selected="$val('organisation_unit_id', $survey?->organisation_unit_id)" />
    <label class="checkbox"><input type="hidden" name="is_anonymous" value="0"><input type="checkbox" name="is_anonymous" value="1" @checked($survey ? $survey->is_anonymous : true) @disabled($locked)> Anonymous (answers not linked to names)</label>
    @if($locked)<input type="hidden" name="is_anonymous" value="{{ $survey->is_anonymous ? 1 : 0 }}">@endif
</div>
</x-admin.form-tab>

<x-admin.form-tab name="questions">
@if($locked)
    <p class="qb-locked-note"><i class="fas fa-lock" aria-hidden="true"></i> {{ $survey->responses_count === 1 ? '1 person has' : $survey->responses_count.' people have' }} responded, so questions can no longer change.</p>
    <div class="qb-list">
        @foreach($survey->questions as $q)
            <div class="qb-card is-readonly">
                <p class="qb-ro-title"><span class="qb-num">{{ $loop->iteration }}</span> {{ $q->prompt }}@if($q->is_required) <span class="qb-req">*</span>@endif</p>
                @if($q->help_text)<p class="qb-ro-help">{{ $q->help_text }}</p>@endif
                <p class="qb-ro-type">{{ \App\Models\SurveyQuestion::TYPES[$q->type] ?? $q->type }}@if($q->options) · {{ implode(', ', $q->options) }}@endif</p>
            </div>
        @endforeach
    </div>
@else
    <div class="qb" data-survey-builder>
        @error('questions')<p class="qb-error" role="alert">{{ $message }}</p>@enderror
        <div class="qb-list" data-q-list>
            @foreach($questions as $i => $q)
                @include('admin.surveys._question', ['i' => $i, 'q' => $q, 'optionsError' => $useOld ? $errors->first('questions.'.$i.'.options') : null])
            @endforeach
        </div>
        <div class="qb-add-bar">
            <button type="button" class="btn btn-light qb-add" data-add-q><i class="fas fa-circle-plus" aria-hidden="true"></i> Add question</button>
            <span class="qb-count" data-q-count aria-live="polite"></span>
        </div>
        <template data-q-template>@include('admin.surveys._question', ['i' => 0, 'q' => null, 'optionsError' => null])</template>
    </div>
@endif
</x-admin.form-tab>
</x-admin.form-tabs>
