{{--
    One question card in the survey builder. Expects $i (index) and $q (array with prompt, help_text,
    type, options, is_required; null for a fresh card) and $optionsError (string|null).
    Field names are rewritten by the builder script whenever cards move, so the saved order is the order on screen.
--}}
@php
    $q = $q ?? null;
    $type = $q['type'] ?? 'single_choice';
    $options = array_values($q['options'] ?? []);
    while (count($options) < 2) { $options[] = ''; }
    $required = $q ? (bool) $q['is_required'] : true;
    $base = 'questions['.$i.']';
@endphp
<div class="qb-card @if(!empty($optionsError)) has-error @endif" data-q data-type="{{ $type }}">
    <button type="button" class="qb-grip" data-drag-handle="q" title="Drag to reorder" aria-label="Drag to reorder"><i class="fas fa-grip" aria-hidden="true"></i></button>
    <div class="qb-head">
        <span class="qb-num" data-q-num>{{ is_int($i) ? $i + 1 : '' }}</span>
        <input class="qb-prompt" data-field="prompt" name="{{ $base }}[prompt]" value="{{ $q['prompt'] ?? '' }}" maxlength="500" placeholder="Question" aria-label="Question">
        <select class="qb-type" data-field="type" name="{{ $base }}[type]" data-type-select aria-label="Question type">
            @foreach(\App\Models\SurveyQuestion::TYPES as $value => $label)<option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <input class="qb-help" data-field="help_text" name="{{ $base }}[help_text]" value="{{ $q['help_text'] ?? '' }}" maxlength="500" placeholder="Description (optional)" aria-label="Question description">

    <div class="qb-body">
        <div class="qb-choices">
            <ol class="qb-options" data-options>
                @foreach($options as $n => $option)
                    <li class="qb-opt" data-opt>
                        <button type="button" class="qb-opt-grip" data-drag-handle="opt" tabindex="-1" aria-hidden="true"><i class="fas fa-grip-vertical"></i></button>
                        <span class="qb-mark" aria-hidden="true"></span>
                        <input data-field="options" name="{{ $base }}[options][]" value="{{ $option }}" maxlength="200" placeholder="Option {{ $n + 1 }}" aria-label="Option {{ $n + 1 }}">
                        <button type="button" class="qb-x" data-remove-opt title="Remove option" aria-label="Remove option"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </li>
                @endforeach
            </ol>
            <button type="button" class="qb-addopt" data-add-opt><span class="qb-mark" aria-hidden="true"></span> Add option</button>
            @if(!empty($optionsError))<p class="qb-error" role="alert">{{ $optionsError }}</p>@endif
        </div>
        <p class="qb-preview" data-preview="short_text">Short answer text</p>
        <p class="qb-preview" data-preview="text">Long answer text</p>
        <div class="qb-preview qb-scale" data-preview="rating"><span>Not at all</span>@foreach(range(1, 5) as $n)<b>{{ $n }}</b>@endforeach<span>Very much</span></div>
        <p class="qb-preview" data-preview="date"><i class="far fa-calendar" aria-hidden="true"></i> Day, month, year</p>
    </div>

    <footer class="qb-foot">
        <div class="qb-tools">
            <button type="button" data-move="-1" title="Move up" aria-label="Move question up"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
            <button type="button" data-move="1" title="Move down" aria-label="Move question down"><i class="fas fa-arrow-down" aria-hidden="true"></i></button>
            <button type="button" data-duplicate title="Duplicate" aria-label="Duplicate question"><i class="far fa-copy" aria-hidden="true"></i></button>
            <button type="button" data-delete title="Delete" aria-label="Delete question"><i class="far fa-trash-can" aria-hidden="true"></i></button>
        </div>
        <label class="qb-required">Required
            <input type="hidden" data-field="is_required" name="{{ $base }}[is_required]" value="0">
            <input type="checkbox" class="qb-switch" data-field="is_required" name="{{ $base }}[is_required]" value="1" @checked($required)>
        </label>
    </footer>
</div>
