@php($f=$fee)
<x-admin.form-tabs :prefix="'fee-'.($f->id ?? 'new')" :tabs="['main' => 'Details', 'more' => 'Unit & description']">
<x-admin.form-tab name="main">
<div class="form-grid">
<label>Name<input placeholder="e.g. Annual youth membership" name="name" required value="{{ old('name',$f->name ?? '') }}"></label>
<label>Year<input placeholder="e.g. 2026" type="number" name="year" min="2020" max="2100" required value="{{ old('year',$f->year ?? date('Y')) }}"></label>
<label>Amount<input placeholder="e.g. 20000" type="number" name="amount" min="0" step="0.01" required value="{{ old('amount',$f->amount ?? '') }}"></label>
<label>Currency<input placeholder="UGX" name="currency" maxlength="3" required value="{{ old('currency',$f->currency ?? 'UGX') }}"></label>
<label class="checkbox"><input type="checkbox" name="is_active" value="1" @checked(old('is_active',$f->is_active ?? true))> Active</label>
</div>
</x-admin.form-tab>
<x-admin.form-tab name="more">
<div class="form-grid">
<label>Church unit<select name="organisation_unit_id"><option value="">All units</option>@foreach($organisations as $o)<option value="{{ $o->id }}" @selected((string)old('organisation_unit_id',$f->organisation_unit_id ?? '')===(string)$o->id)>{{ $o->name }}</option>@endforeach</select></label>
<label>Due date<input type="date" name="due_date" value="{{ old('due_date',$f->due_date ?? '') }}"></label>
<label class="span-2">Description<textarea placeholder="What the fee covers" name="description" rows="4">{{ old('description',$f->description ?? '') }}</textarea></label>
</div>
</x-admin.form-tab>
</x-admin.form-tabs>
