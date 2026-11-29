{{-- Survey fields. Expects $survey (null when creating). Blank question rows are ignored. --}}
@php
    $locked = $survey && $survey->responses_count > 0;
    $existing = $survey ? $survey->questions->values() : collect();
    $rowCount = max(8, $existing->count() + 2);
    $dt = fn ($value) => $value ? $value->format('Y-m-d\TH:i') : null;
@endphp
<x-admin.form-tabs :prefix="'survey-'.($survey?->id ?? 'new')" :tabs="['settings' => 'Settings', 'questions' => 'Questions']">
<x-admin.form-tab name="settings">
<div class="form-grid">
    <label class="span-2">Title<input name="title" value="{{ $survey?->title }}" required maxlength="200" placeholder="e.g. Youth Week feedback"></label>
    <label class="span-2">Introduction<textarea name="description" rows="2" maxlength="3000" placeholder="Why you're asking and how answers will be used">{{ $survey?->description }}</textarea></label>
    <label>Status<select name="status">@foreach(\App\Models\Survey::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($survey?->status ?? 'draft') === $value)>{{ $label }}</option>@endforeach</select></label>
    <label>Audience<select name="audience_age_category">@foreach(\App\Models\Survey::AUDIENCES as $value => $label)<option value="{{ $value }}" @selected(($survey?->audience_age_category ?? 'all') === $value)>{{ $label }}</option>@endforeach</select></label>
    <label>Opens<input name="opens_at" type="datetime-local" value="{{ $dt($survey?->opens_at) }}"></label>
    <label>Closes<input name="closes_at" type="datetime-local" value="{{ $dt($survey?->closes_at) }}"></label>
    <x-admin.unit-select :selected="$survey?->organisation_unit_id" />
    <label class="checkbox"><input type="hidden" name="is_anonymous" value="0"><input type="checkbox" name="is_anonymous" value="1" @checked($survey ? $survey->is_anonymous : true) @disabled($locked)> Anonymous (answers not linked to names)</label>
    @if($locked)<input type="hidden" name="is_anonymous" value="{{ $survey->is_anonymous ? 1 : 0 }}">@endif
</div>
</x-admin.form-tab>

<x-admin.form-tab name="questions">
@if($locked)
    <p class="muted">{{ $survey->responses_count === 1 ? '1 person has' : $survey->responses_count.' people have' }} responded, so questions can no longer change.</p>
    <ol class="q-locked">@foreach($existing as $q)<li>{{ $q->prompt }} <small>({{ \App\Models\SurveyQuestion::TYPES[$q->type] ?? $q->type }})</small></li>@endforeach</ol>
@else
    <p class="muted q-help">For "Pick one" and "Pick any", put one option per line. Leave a row blank to skip it.</p>
    <div class="q-rows">
        @for($i = 0; $i < $rowCount; $i++)
            @php $q = $existing->get($i); @endphp
            <div class="q-row">
                <span class="q-num">{{ $i + 1 }}</span>
                <input name="questions[{{ $i }}][prompt]" value="{{ $q?->prompt }}" maxlength="500" placeholder="Question">
                <select name="questions[{{ $i }}][type]">@foreach(\App\Models\SurveyQuestion::TYPES as $value => $label)<option value="{{ $value }}" @selected(($q?->type ?? 'single_choice') === $value)>{{ $label }}</option>@endforeach</select>
                <textarea name="questions[{{ $i }}][options]" rows="2" maxlength="2000" placeholder="Options, one per line">{{ $q && $q->options ? implode("\n", $q->options) : '' }}</textarea>
                <label class="q-req"><input type="hidden" name="questions[{{ $i }}][is_required]" value="0"><input type="checkbox" name="questions[{{ $i }}][is_required]" value="1" @checked($q ? $q->is_required : true)> Required</label>
            </div>
        @endfor
    </div>
@endif
</x-admin.form-tab>
</x-admin.form-tabs>
