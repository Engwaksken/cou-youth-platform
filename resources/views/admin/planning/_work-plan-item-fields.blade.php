{{-- Fields for one outcome, milestone, activity or risk of a work plan. Needs $section, $item (null when adding), $outcomes, $milestones. --}}
@php
    $WP = \App\Http\Controllers\Admin\WorkPlanController::class;
    $i = $item;
    $formKey = $section.'-'.($i->id ?? 'new');
    // After a failed save, only the form that was sent gets the typed values back.
    $mine = old('_form') === $formKey;
    $v = fn (string $field, $default = '') => $mine ? old($field, $i->{$field} ?? $default) : ($i->{$field} ?? $default);
@endphp
<input type="hidden" name="_form" value="{{ $formKey }}">
<div class="form-grid">
@switch($section)
@case('outcomes')
    <label class="span-2">Outcome<input name="title" required maxlength="180" placeholder="e.g. More young people leading in their local church" value="{{ $v('title') }}"></label>
    <label class="span-2">Description<textarea name="description" rows="2" placeholder="What will be different when this outcome is reached">{{ $v('description') }}</textarea></label>
    <label class="span-2">Indicator<input name="indicator" maxlength="255" placeholder="How you will measure it, e.g. Youth serving on church committees" value="{{ $v('indicator') }}"></label>
    <label>Baseline<input name="baseline" maxlength="255" placeholder="Where you start, e.g. 40" value="{{ $v('baseline') }}"></label>
    <label>Target<input name="target" maxlength="255" placeholder="Where you aim to be, e.g. 120" value="{{ $v('target') }}"></label>
    <label>Achieved so far<input name="achieved" maxlength="255" placeholder="e.g. 65" value="{{ $v('achieved') }}"></label>
    @break
@case('milestones')
    <label class="span-2">Milestone<input name="title" required maxlength="180" placeholder="e.g. Youth leaders trained in all archdeaconries" value="{{ $v('title') }}"></label>
    <label>Outcome<select name="outcome_id"><option value="">Not linked</option>@foreach($outcomes as $o)<option value="{{ $o->id }}" @selected((string) $v('outcome_id') === (string) $o->id)>{{ $o->title }}</option>@endforeach</select></label>
    <label>Due date<input type="date" name="due_date" value="{{ $v('due_date') }}"></label>
    <label>Status<select name="status">@foreach($WP::MILESTONE_STATUSES as $key => $label)<option value="{{ $key }}" @selected($v('status', 'pending') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label>Achieved on<input type="date" name="achieved_on" value="{{ $v('achieved_on') }}"></label>
    <label class="span-2">Notes<textarea name="notes" rows="2" placeholder="Anything worth noting">{{ $v('notes') }}</textarea></label>
    @break
@case('activities')
    <label class="span-2">Activity<input name="title" required maxlength="180" placeholder="e.g. Leadership training at St Paul's Cathedral" value="{{ $v('title') }}"></label>
    <label>Outcome<select name="outcome_id"><option value="">Not linked</option>@foreach($outcomes as $o)<option value="{{ $o->id }}" @selected((string) $v('outcome_id') === (string) $o->id)>{{ $o->title }}</option>@endforeach</select></label>
    <label>Milestone<select name="milestone_id"><option value="">Not linked</option>@foreach($milestones as $m)<option value="{{ $m->id }}" @selected((string) $v('milestone_id') === (string) $m->id)>{{ $m->title }}</option>@endforeach</select></label>
    <label class="span-2">Description<textarea name="description" rows="2" placeholder="What will be done">{{ $v('description') }}</textarea></label>
    <label>Responsible<input name="responsible_person" maxlength="180" placeholder="e.g. Diocesan youth coordinator" value="{{ $v('responsible_person') }}"></label>
    <label>Status<select name="status">@foreach($WP::ACTIVITY_STATUSES as $key => $label)<option value="{{ $key }}" @selected($v('status', 'not_started') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label>Start date<input type="date" name="start_date" value="{{ $v('start_date') }}"></label>
    <label>End date<input type="date" name="end_date" value="{{ $v('end_date') }}"></label>
    <label>Budget<input type="number" min="0" step="0.01" name="budget" placeholder="e.g. 500000" value="{{ $v('budget', 0) }}"></label>
    <label>Spent<input type="number" min="0" step="0.01" name="spent" placeholder="e.g. 120000" value="{{ $v('spent', 0) }}"></label>
    <label>Progress %<input type="number" min="0" max="100" name="progress_percent" placeholder="0 to 100" value="{{ $v('progress_percent', 0) }}"><small class="muted">Completed counts as 100%, not started as 0%.</small></label>
    @break
@case('risks')
    <label class="span-2">Risk<input name="title" required maxlength="180" placeholder="e.g. Low turnout during the rainy season" value="{{ $v('title') }}"></label>
    <label>Likelihood<select name="likelihood">@foreach($WP::LEVELS as $key => $label)<option value="{{ $key }}" @selected($v('likelihood', 'medium') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label>Impact<select name="impact">@foreach($WP::LEVELS as $key => $label)<option value="{{ $key }}" @selected($v('impact', 'medium') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label class="span-2">Mitigation<textarea name="mitigation" rows="2" placeholder="What you will do to prevent or reduce it">{{ $v('mitigation') }}</textarea></label>
    <label>Owner<input name="owner" maxlength="180" placeholder="Who keeps an eye on it" value="{{ $v('owner') }}"></label>
    <label>Status<select name="status"><option value="open" @selected($v('status', 'open') === 'open')>Open</option><option value="closed" @selected($v('status') === 'closed')>Closed</option></select></label>
    @break
@endswitch
</div>
