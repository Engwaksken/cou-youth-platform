@extends('admin.layout')
@section('title', 'Daily Bible Verse')
@section('content')
<div class="page-head"><div><h1><i class="fas fa-book-bible"></i> Daily Bible Verse</h1><p>Choose the Bible translation, where the verse appears, and the verses youth see each day.</p></div><button class="btn btn-primary" data-open-modal="verse-create"><i class="fas fa-plus"></i> Add verses</button></div>

<div class="dv-grid">
    <form method="post" action="{{ route('admin.daily-verse.settings') }}" class="card dv-settings">
        @csrf @method('PUT')
        <h2>Settings</h2>
        <label class="dv-switch"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])> <span><strong>Show the Daily Bible Verse</strong><small>Turn off to hide it everywhere.</small></span></label>
        <div class="form-grid">
            <label class="span-2">Bible translation<select name="translation">
                @foreach(\App\Models\DailyVerse::TRANSLATIONS as $code => $t)<option value="{{ $code }}" @selected($settings['translation'] === $code)>{{ $t['label'] }}@if(($counts[$code] ?? 0) > 0) · {{ $counts[$code] }} verses @endif</option>@endforeach
            </select><small>Youth see verses from this translation.</small></label>
        </div>
        <fieldset class="dv-places"><legend>Show on</legend>
            @foreach($places as $key => $label)<label class="checkbox"><input type="checkbox" name="places[]" value="{{ $key }}" @checked(in_array($key, $settings['places'], true))> {{ $label }}</label>@endforeach
        </fieldset>
        <div class="modal-actions"><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save settings</button></div>
    </form>

    <section class="card dv-today" aria-labelledby="dv-today-title">
        <p class="dv-kicker" id="dv-today-title">Today's verse @unless($settings['enabled'])<span class="badge badge-warning">Hidden</span>@endunless</p>
        @if($today)
            <blockquote>{{ $today['text'] }}</blockquote>
            <cite>{{ $today['ref'] }} · {{ $today['translation_label'] }}</cite>
        @else
            <p class="muted">No verse yet. Add some verses.</p>
        @endif
        @if($usesBuiltIn)
            <p class="dv-note"><i class="fas fa-circle-info"></i> No verses added for the {{ \App\Models\DailyVerse::labelFor($settings['translation']) }} yet, so youth see the built-in World English Bible list. Add verses in this translation to replace it.</p>
        @endif
    </section>
</div>

<div class="card table-card">
    <form method="get" class="filters dv-filter"><select name="translation" aria-label="Translation">@foreach(\App\Models\DailyVerse::TRANSLATIONS as $code => $t)<option value="{{ $code }}" @selected($filter === $code)>{{ $t['label'] }} ({{ $counts[$code] ?? 0 }})</option>@endforeach</select><button class="btn btn-light"><i class="fas fa-filter"></i> Show</button></form>
    <div class="table-wrap"><table><thead><tr><th>Reference</th><th>Verse</th><th>Shows</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    @forelse($verses as $verse)
        <tr><td><strong>{{ $verse->reference }}</strong></td><td>{{ \Illuminate\Support\Str::limit($verse->text, 140) }}</td><td>{{ $verse->show_on ? $verse->show_on->format('j M Y') : 'In rotation' }}</td><td><span class="badge {{ $verse->is_active ? 'badge-success' : 'badge-warning' }}">{{ $verse->is_active ? 'Active' : 'Hidden' }}</span></td>
        <td><div class="actions"><button class="icon-btn" title="Edit" aria-label="Edit {{ $verse->reference }}" data-open-modal="verse-edit-{{ $verse->id }}"><i class="fas fa-pen"></i></button><button class="icon-btn" title="Delete" aria-label="Delete {{ $verse->reference }}" data-open-modal="verse-delete-{{ $verse->id }}"><i class="fas fa-trash"></i></button></div></td></tr>
    @empty
        <tr><td colspan="5" class="empty">No verses in the {{ \App\Models\DailyVerse::labelFor($filter) }} yet.</td></tr>
    @endforelse
    </tbody></table></div>
    <div class="pagination">{{ $verses->links() }}</div>
</div>

<div id="verse-create" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Add verses</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
<form method="post" action="{{ route('admin.daily-verse.store') }}" data-verse-form>@csrf
<div class="form-grid">
    <label class="span-2">Translation<select name="translation" data-verse-translation>@foreach(\App\Models\DailyVerse::TRANSLATIONS as $code => $t)<option value="{{ $code }}" data-fetch="{{ $t['fetch'] ? '1' : '0' }}" @selected(old('translation', $filter) === $code)>{{ $t['label'] }}</option>@endforeach</select></label>
    <label class="span-2">Reference<textarea name="reference" rows="3" required placeholder="e.g. John 3:16">{{ old('reference') }}</textarea><small data-fetch-hint>For the King James and World English Bible, enter up to 15 references, one per line, and leave the text blank: it is filled in for you.</small></label>
    <label class="span-2">Verse text<textarea name="text" rows="4" placeholder="Type or paste the verse in the chosen translation">{{ old('text') }}</textarea><small data-copyright-hint>This translation is under copyright: type or paste the text, and keep within the publisher's quotation terms.</small></label>
    <label>Show on a set date<input type="date" name="show_on" value="{{ old('show_on') }}"><small>Leave blank to include it in the daily rotation.</small></label>
</div>
<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-plus"></i> Add</button></div>
</form></div></div>

@foreach($verses as $verse)
<div id="verse-edit-{{ $verse->id }}" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Edit {{ $verse->reference }}</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
<form method="post" action="{{ route('admin.daily-verse.update', $verse) }}">@csrf @method('PUT')
<div class="form-grid">
    <label>Reference<input name="reference" value="{{ $verse->reference }}" required maxlength="120" placeholder="e.g. John 3:16"></label>
    <label>Show on a set date<input type="date" name="show_on" value="{{ $verse->show_on?->format('Y-m-d') }}"></label>
    <label class="span-2">Verse text<textarea name="text" rows="5" required placeholder="The verse text">{{ $verse->text }}</textarea></label>
    <label class="checkbox"><input type="checkbox" name="is_active" value="1" @checked($verse->is_active)> Active</label>
</div>
<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save</button></div>
</form></div></div>
<div id="verse-delete-{{ $verse->id }}" class="modal"><div class="modal-card small"><div class="modal-head"><h2>Delete verse?</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><p class="danger-copy">Delete <strong>{{ $verse->reference }}</strong> ({{ $verse->translation }})?</p><form method="post" action="{{ route('admin.daily-verse.destroy', $verse) }}">@csrf @method('DELETE')<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger"><i class="fas fa-trash"></i> Delete</button></div></form></div></div>
@endforeach

<style>
.dv-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px;margin-bottom:16px}
.dv-settings h2{margin:0 0 12px;font-size:1.1rem}
.dv-switch{display:flex;gap:12px;align-items:flex-start;padding:12px;border:1px solid var(--border);border-radius:12px;margin-bottom:14px;cursor:pointer}.dv-switch input{width:20px;height:20px;margin-top:2px}.dv-switch small{display:block;color:var(--muted);font-weight:500}
.dv-places{border:0;padding:0;margin:14px 0 0;display:flex;flex-wrap:wrap;gap:8px 18px}.dv-places legend{font-size:.8125rem;font-weight:700;color:#475467;margin-bottom:6px}
.dv-today{display:flex;flex-direction:column;gap:8px;background:linear-gradient(135deg,var(--primary),#2d1b55);color:#fff}
.dv-kicker{margin:0;font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;opacity:.85;display:flex;gap:8px;align-items:center}
.dv-today blockquote{margin:0;font-size:1.15rem;line-height:1.6;font-style:italic}.dv-today cite{font-style:normal;font-weight:800;opacity:.9}
.dv-note{margin:6px 0 0;padding:10px 12px;border-radius:10px;background:rgba(255,255,255,.14);font-size:.85rem}
.dv-filter{grid-template-columns:minmax(0,320px) auto;padding:14px}
.form-grid small{display:block;font-weight:500;color:var(--muted);margin-top:4px}
@media(max-width:900px){.dv-grid{grid-template-columns:1fr}}
</style>
@endsection
@push('scripts')
<script>
(()=>{document.querySelectorAll('[data-verse-form]').forEach(form=>{const select=form.querySelector('[data-verse-translation]');const sync=()=>{const fetch=select.selectedOptions[0]?.dataset.fetch==='1';form.querySelector('[data-fetch-hint]').hidden=!fetch;form.querySelector('[data-copyright-hint]').hidden=fetch;};select.addEventListener('change',sync);sync();});
@if($errors->any())document.querySelector('[data-open-modal="verse-create"]')?.click();@endif})();
</script>
@endpush
