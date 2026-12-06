@php($p=$plan)
<x-admin.form-tabs :prefix="'workplan-'.($p->id ?? 'new')" :tabs="['plan' => 'Plan', 'delivery' => 'Owner & schedule', 'notes' => 'Notes']">
<x-admin.form-tab name="plan">
<div class="form-grid">
<label>Year<input placeholder="e.g. 2026" type="number" name="year" min="2020" max="2100" required value="{{ old('year',$p->year ?? date('Y')) }}"></label>
<label>Title<input placeholder="e.g. Diocesan youth leaders' retreat" name="title" required maxlength="180" value="{{ old('title',$p->title ?? '') }}"></label>
<label>Status<select name="status">@foreach(['planned','in_progress','completed','on_hold','cancelled'] as $s)<option value="{{ $s }}" @selected(old('status',$p->status ?? 'planned')===$s)>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach</select></label>
<label class="span-2">Goal<textarea placeholder="The overall change this plan should bring about" name="objective" rows="3">{{ old('objective',$p->objective ?? '') }}</textarea></label>
<label class="span-2">Summary<textarea placeholder="A short description of the plan. Add outcomes, milestones and activities after saving" name="activity" rows="3">{{ old('activity',$p->activity ?? '') }}</textarea></label>
</div>
</x-admin.form-tab>
<x-admin.form-tab name="delivery">
<div class="form-grid">
<label>Responsible person<input placeholder="e.g. Diocesan youth coordinator" name="responsible_person" value="{{ old('responsible_person',$p->responsible_person ?? '') }}"></label>
<label>Department<input placeholder="e.g. Youth Ministry" name="department" value="{{ old('department',$p->department ?? '') }}"></label>
<label>Total budget<input placeholder="e.g. 1500000" type="number" min="0" step="0.01" name="budget" value="{{ old('budget',$p->budget ?? 0) }}"></label>
<label>Start date<input type="date" name="start_date" value="{{ old('start_date',$p->start_date ?? '') }}"></label>
<label>End date<input type="date" name="end_date" value="{{ old('end_date',$p->end_date ?? '') }}"></label>
<label>Progress %<input placeholder="0 to 100" type="number" min="0" max="100" name="progress_percent" value="{{ old('progress_percent',$p->progress_percent ?? 0) }}"><small class="muted">Worked out from the activities once the plan has any.</small></label>
</div>
</x-admin.form-tab>
<x-admin.form-tab name="notes">
<div class="form-grid">
<label class="span-full">Notes<textarea placeholder="Anything worth remembering" name="notes" rows="6">{{ old('notes',$p->notes ?? '') }}</textarea></label>
</div>
</x-admin.form-tab>
</x-admin.form-tabs>
