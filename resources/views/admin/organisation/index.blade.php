@extends('admin.layout')
@section('title','Church Structure')
@section('content')
<div class="page-head"><div><h1><i class="fas fa-sitemap"></i> Church Structure</h1><p>Manage the organisational hierarchy used across the youth platform.</p></div><div class="actions"><button class="btn btn-light" data-open-modal="unit-import"><i class="fas fa-file-csv"></i> Import churches</button><button class="btn btn-primary" data-open-modal="unit-create"><i class="fas fa-plus"></i> Add Church Unit</button></div></div>
@if($report = session('import_report'))
@php
    $created = $report['created'] ?? null;
    $nothingNew = $created && array_sum($created) === 0 && ($report['updated'] ?? 0) === 0 && ($report['locations'] ?? 0) === 0;
    $unmapped = ($report['locations'] ?? 0) - ($report['mapped'] ?? 0);
    $locations = (int) ($report['locations'] ?? 0);
    $mapped = (int) ($report['mapped'] ?? 0);
    $locatorLine = number_format($locations).' Church Locator '.\Illuminate\Support\Str::plural('entry', $locations).match (true) {
        $mapped === $locations => ' with map positions',
        $mapped === 0 => ' (addresses and contacts only: none has a latitude and longitude, so they will not show on the map)',
        default => ' ('.number_format($mapped).' with map positions; '.number_format($unmapped).' without a latitude and longitude, so not on the map)',
    };
@endphp
<div class="card import-report {{ $report['errors'] ? 'bad' : 'ok' }}">
    <h2>
        @if($report['saved'])<i class="fas fa-circle-check"></i> Churches imported
        @elseif($report['errors'])<i class="fas fa-triangle-exclamation"></i> Nothing was imported
        @else<i class="fas fa-magnifying-glass"></i> The file is ready to import
        @endif
    </h2>
    @if($created)
        <p>
            {{ number_format($report['rows']) }} {{ \Illuminate\Support\Str::plural('row', $report['rows']) }} read{!! ($report['file_name'] ?? null) ? ' from <strong>'.e($report['file_name']).'</strong>' : '' !!}.
            @if($nothingNew) Everything in it is already on the platform. @else {{ $report['saved'] ? 'Added:' : 'Saving it will add:' }} @endif
        </p>
        @unless($nothingNew)
        <ul>
            @foreach([
                ['archdeaconry', 'archdeaconry', 'archdeaconries'],
                ['parish', 'parish', 'parishes'],
                ['local_church', 'local church', 'local churches'],
            ] as [$type, $one, $many])
                @if($created[$type] > 0)<li>{{ number_format($created[$type]) }} new {{ $created[$type] === 1 ? $one : $many }}</li>@endif
            @endforeach
            @if($report['updated'] > 0)<li>Updated contact details for {{ number_format($report['updated']) }} existing {{ \Illuminate\Support\Str::plural('church', $report['updated']) }}</li>@endif
            @if($report['locations'] > 0)<li>{{ $locatorLine }}</li>@endif
        </ul>
        @endunless
    @endif
    @if($report['errors'])
        <p><strong>Fix these rows in your spreadsheet, then upload it again. Rows that are already on the platform are matched, not duplicated.</strong></p>
        <ul class="errors">@foreach($report['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
        @if(($report['more_errors'] ?? 0) > 0)<p>…and {{ number_format($report['more_errors']) }} more.</p>@endif
    @elseif(! $report['saved'] && ($report['token'] ?? null) && ! $nothingNew)
        <form method="post" action="{{ route('admin.organisation-units.import.confirm') }}" class="import-confirm">@csrf
            <input type="hidden" name="token" value="{{ $report['token'] }}">
            <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save these churches now</button>
            <button type="button" class="btn btn-light" data-open-modal="unit-import">Upload a different file</button>
        </form>
        <p class="muted">Nothing is saved until you press Save. The checked file is kept for one hour.</p>
    @endif
</div>
@endif
<div data-tabs>
<div class="tabs"><button class="tab active" data-tab-target="units-overview"><i class="fas fa-chart-column"></i> Overview</button><button class="tab" data-tab-target="units-list"><i class="fas fa-list"></i> Church Units <span class="tab-count">{{ $units->total() }}</span></button></div>
<section id="units-overview" class="tab-panel active"><div class="grid stats-grid org-stats">@foreach([['Total units',$stats['total'],'fa-sitemap','#4b2e83'],['Active units',$stats['active'],'fa-circle-check','#15803d'],['Dioceses',$stats['dioceses'],'fa-landmark','#2563eb'],['Local churches',$stats['local_churches'],'fa-church','#b45309']] as [$label,$value,$icon,$tone])<div class="card stat-card org-stat" style="--tone:{{ $tone }}"><div class="stat-icon"><i class="fas {{ $icon }}"></i></div><div><strong>{{ number_format((int)$value) }}</strong><span>{{ $label }}</span></div></div>@endforeach</div>
<div class="viz-tabs" data-tabs>
<div class="tabs" aria-label="Church unit charts"><button type="button" class="tab active" data-tab-target="units-chart-type"><i class="fas fa-layer-group"></i> Units by type</button><button type="button" class="tab" data-tab-target="units-chart-added"><i class="fas fa-chart-column"></i> Units added</button><button type="button" class="tab" data-tab-target="units-chart-dioceses"><i class="fas fa-landmark"></i> Largest dioceses</button><button type="button" class="tab" data-tab-target="units-chart-youth"><i class="fas fa-users"></i> Youth by diocese</button></div>
<section id="units-chart-type" class="tab-panel active"><x-admin.chart.ranked title="Units by type" subtitle="How the church units you can see are spread across each level" :rows="$charts['byType']" label-heading="Type" empty="No church units yet." :open="true" /></section>
<section id="units-chart-added" class="tab-panel"><x-admin.chart.bars title="Units added" subtitle="New church units added, last 6 months" :series="$charts['added']" empty="No church units added in the last 6 months." :open="true" /></section>
<section id="units-chart-dioceses" class="tab-panel"><x-admin.chart.ranked title="Largest dioceses" subtitle="Dioceses with the most church units below them" :rows="$charts['unitsByDiocese']" label-heading="Diocese" empty="No units are linked to a diocese yet." :open="true" /></section>
<section id="units-chart-youth" class="tab-panel"><x-admin.chart.ranked title="Youth by diocese" subtitle="Registered youth whose home church sits in each diocese" :rows="$charts['youthByDiocese']" label-heading="Diocese" empty="No youth are linked to a church yet." :open="true" /></section>
</div></section>
<section id="units-list" class="tab-panel"><div class="card"><form method="get" class="filters"><input name="q" value="{{ $filters['q'] }}" placeholder="Search name, code, email or phone"><select name="diocese_id"><option value="">All dioceses</option>@foreach($dioceses as $diocese)<option value="{{ $diocese->id }}" @selected((string)$filters['diocese_id']===(string)$diocese->id)>{{ $diocese->name }}</option>@endforeach</select><select name="type"><option value="">All types</option>@foreach(['province','diocese','archdeaconry','parish','local_church','chaplaincy','institution'] as $type)<option value="{{ $type }}" @selected($filters['type']===$type)>{{ ucwords(str_replace('_',' ',$type)) }}</option>@endforeach</select><select name="status"><option value="">All statuses</option><option value="active" @selected($filters['status']==='active')>Active</option><option value="inactive" @selected($filters['status']==='inactive')>Inactive</option></select><button class="btn btn-primary"><i class="fas fa-search"></i> Search</button><a class="btn btn-light" href="{{ route('admin.organisation-units.index') }}#units-list">Reset</a></form></div>
<div class="card table-card"><div class="table-wrap"><table><thead><tr><th>Name</th><th>Type</th><th>Parent</th><th>Code</th><th>Status</th><th>Actions</th></tr></thead><tbody>@forelse($units as $unit)<tr><td><strong>{{ $unit->name }}</strong><small>{{ $unit->email ?: '' }} {{ $unit->phone ? ' · '.$unit->phone : '' }}</small></td><td>{{ ucwords(str_replace('_',' ',$unit->type)) }}</td><td>{{ $unit->parent?->name ?: '—' }}</td><td>{{ $unit->code ?: '—' }}</td><td><span class="badge {{ $unit->is_active?'badge-success':'badge-warning' }}">{{ $unit->is_active?'Active':'Inactive' }}</span></td><td><div class="actions"><button class="icon-btn" data-open-modal="unit-view-{{ $unit->id }}"><i class="fas fa-eye"></i></button><button class="icon-btn" data-open-modal="unit-edit-{{ $unit->id }}"><i class="fas fa-pen"></i></button><button class="icon-btn" data-open-modal="unit-delete-{{ $unit->id }}"><i class="fas fa-trash"></i></button></div></td></tr>@empty<tr><td colspan="6" class="empty">No church units match your filters.</td></tr>@endforelse</tbody></table></div><div class="pagination">{{ $units->withQueryString()->links() }}</div></div></section></div>

@if(request()->boolean('import'))<script>document.addEventListener('DOMContentLoaded',()=>window.openModal&&window.openModal('unit-import'));</script>@endif
<div id="unit-import" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Import churches and locations</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
<form method="post" action="{{ route('admin.organisation-units.import') }}" enctype="multipart/form-data">@csrf
<div class="modal-body import-help">
    <p>Add churches for one or more dioceses from a spreadsheet, one row per church. <a href="{{ route('admin.organisation-units.import-template') }}"><i class="fas fa-download"></i> Download the template</a>, fill it in (Excel or Google Sheets), and save or download it as <strong>CSV</strong>.</p>
    <ul>
        <li><strong>diocese</strong> and <strong>church</strong> are required. The diocese must already be on the platform, for example <em>Kampala</em> or <em>Kampala Diocese</em>.</li>
        <li><strong>archdeaconry</strong> and <strong>parish</strong> are optional and are created if new. A church goes under its parish; if you give an archdeaconry, give the parish too.</li>
        <li><strong>address</strong>, <strong>latitude</strong>/<strong>longitude</strong> (decimal, e.g. 0.3136 and 32.5811), <strong>service_times</strong>, <strong>youth_fellowship_times</strong>, <strong>phone</strong> and <strong>email</strong> are optional and show in the Church Locator.</li>
        <li>Names are matched, ignoring capitals and spacing, so you can fix the file and upload it again without making duplicates. Blank cells never clear existing details.</li>
        <li>If any row has a problem, nothing is saved and you get a list of rows to fix.</li>
    </ul>
    <div class="form-grid"><label class="span-2">CSV file<input type="file" name="file" accept=".csv,text/csv" required></label>
    <label class="checkbox span-2"><input type="checkbox" name="dry_run" value="1" checked> Only check the file (nothing is saved)</label></div>
</div>
<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-file-import"></i> Upload</button></div>
</form></div></div>
<style>.import-report{margin-bottom:14px;border-left:4px solid #15803d}.import-report.bad{border-left-color:#b42318}.import-report h2{margin:0 0 8px;font-size:1.1rem}.import-report ul{margin:6px 0 10px;padding-left:20px}.import-help ul{padding-left:18px;display:grid;gap:6px;margin:10px 0 14px}.import-help p{line-height:1.55}.import-confirm{display:flex;gap:9px;flex-wrap:wrap;margin:6px 0 8px}</style>
<div id="unit-create" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Add Church Unit</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><form method="post" action="{{ route('admin.organisation-units.store') }}" data-organisation-form>@csrf<x-admin.form-tabs :prefix="'unit-new'" :tabs="['main' => 'Details', 'more' => 'Contact & location']"><x-admin.form-tab name="main"><div class="form-grid"><label>Name<input placeholder="e.g. St Luke's Ntinda" name="name" maxlength="160" required></label><label>Type<select name="type" data-unit-type required>@foreach(['province','diocese','archdeaconry','parish','local_church','fellowship','chaplaincy','institution'] as $type)<option value="{{ $type }}">{{ ucwords(str_replace('_',' ',$type)) }}</option>@endforeach</select></label><label data-diocese-picker hidden>Diocese<select name="diocese_picker"><option value="">Choose a diocese</option>@foreach($dioceses as $diocese)<option value="{{ $diocese->id }}">{{ $diocese->name }}</option>@endforeach</select></label><label data-parent-picker>Parent unit<select name="parent_id" data-parent-select><option value="">Choose parent unit</option>@foreach($parentUnits as $parent)<option value="{{ $parent->id }}" data-parent-type="{{ $parent->type }}" data-diocese="{{ $parent->diocese_id }}">{{ $parent->name }} ({{ ucwords(str_replace('_',' ',$parent->type)) }})</option>@endforeach</select></label><label>Code<input placeholder="e.g. KAM-STL" name="code" maxlength="50"></label></div></x-admin.form-tab><x-admin.form-tab name="more"><div class="form-grid"><label>Email<input placeholder="name@example.com" name="email" type="email" maxlength="255"></label><label>Phone<input placeholder="e.g. 0772 123456" name="phone" maxlength="40"></label><label class="span-2">Address<input placeholder="e.g. Plot 12, Namirembe Hill, Kampala" name="address" maxlength="255"></label><label>Latitude<input placeholder="e.g. 0.3136" name="latitude" type="number" step="any" min="-90" max="90"></label><label>Longitude<input placeholder="e.g. 32.5811" name="longitude" type="number" step="any" min="-180" max="180"></label><label class="checkbox"><input type="checkbox" name="is_active" value="1" checked> Active</label></div></x-admin.form-tab></x-admin.form-tabs><div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save Unit</button></div></form></div></div>
@foreach($units as $unit)
<div id="unit-view-{{ $unit->id }}" class="modal"><div class="modal-card"><div class="modal-head"><h2>{{ $unit->name }}</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><div class="detail-grid"><div class="detail-item"><span>Type</span><strong>{{ ucwords(str_replace('_',' ',$unit->type)) }}</strong></div><div class="detail-item"><span>Status</span><strong>{{ $unit->is_active?'Active':'Inactive' }}</strong></div><div class="detail-item"><span>Parent</span><strong>{{ $unit->parent?->name ?: '—' }}</strong></div><div class="detail-item"><span>Code</span><strong>{{ $unit->code ?: '—' }}</strong></div><div class="detail-item"><span>Email</span><strong>{{ $unit->email ?: '—' }}</strong></div><div class="detail-item"><span>Phone</span><strong>{{ $unit->phone ?: '—' }}</strong></div><div class="detail-item"><span>Address</span><strong>{{ $unit->address ?: '—' }}</strong></div><div class="detail-item"><span>Latitude</span><strong>{{ $unit->latitude ?? '—' }}</strong></div><div class="detail-item"><span>Longitude</span><strong>{{ $unit->longitude ?? '—' }}</strong></div></div><div class="modal-actions"><button class="btn btn-light" data-close-modal>Close</button><button class="btn btn-primary" data-close-modal data-open-modal="unit-edit-{{ $unit->id }}"><i class="fas fa-pen"></i> Edit</button></div></div></div>
<div id="unit-edit-{{ $unit->id }}" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Edit Church Unit</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>@php($selectedParent = $parentUnits->firstWhere('id', $unit->parent_id))<form method="post" action="{{ route('admin.organisation-units.update',$unit) }}" data-organisation-form>@csrf @method('PUT')<x-admin.form-tabs :prefix="'unit-'.$unit->id" :tabs="['main' => 'Details', 'more' => 'Contact & location']"><x-admin.form-tab name="main"><div class="form-grid"><label>Name<input placeholder="e.g. St Luke's Ntinda" name="name" value="{{ $unit->name }}" maxlength="160" required></label><label>Type<select name="type" data-unit-type required>@foreach(['province','diocese','archdeaconry','parish','local_church','fellowship','chaplaincy','institution'] as $type)<option value="{{ $type }}" @selected($unit->type === $type)>{{ ucwords(str_replace('_',' ',$type)) }}</option>@endforeach</select></label><label data-diocese-picker @if($unit->type !== 'local_church') hidden @endif>Diocese<select name="diocese_picker"><option value="">Choose a diocese</option>@foreach($dioceses as $diocese)<option value="{{ $diocese->id }}" @selected((int)($selectedParent?->diocese_id) === (int)$diocese->id)>{{ $diocese->name }}</option>@endforeach</select></label><label data-parent-picker>Parent unit<select name="parent_id" data-parent-select><option value="">No parent / choose parent</option>@foreach($parentUnits as $parent)<option value="{{ $parent->id }}" data-parent-type="{{ $parent->type }}" data-diocese="{{ $parent->diocese_id }}" @selected((int)$unit->parent_id === (int)$parent->id)>{{ $parent->name }} ({{ ucwords(str_replace('_',' ',$parent->type)) }})</option>@endforeach</select></label><label>Code<input placeholder="e.g. KAM-STL" name="code" value="{{ $unit->code }}" maxlength="50"></label></div></x-admin.form-tab><x-admin.form-tab name="more"><div class="form-grid"><label>Email<input placeholder="name@example.com" name="email" type="email" value="{{ $unit->email }}" maxlength="255"></label><label>Phone<input placeholder="e.g. 0772 123456" name="phone" value="{{ $unit->phone }}" maxlength="40"></label><label class="span-2">Address<input placeholder="e.g. Plot 12, Namirembe Hill, Kampala" name="address" value="{{ $unit->address }}" maxlength="255"></label><label>Latitude<input placeholder="e.g. 0.3136" name="latitude" type="number" step="any" min="-90" max="90" value="{{ $unit->latitude }}"></label><label>Longitude<input placeholder="e.g. 32.5811" name="longitude" type="number" step="any" min="-180" max="180" value="{{ $unit->longitude }}"></label><label class="checkbox"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($unit->is_active)> Active</label></div></x-admin.form-tab></x-admin.form-tabs><div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save all changes</button></div></form></div></div>
<div id="unit-delete-{{ $unit->id }}" class="modal"><div class="modal-card small"><div class="modal-head"><h2>Delete Church Unit?</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><p class="danger-copy">Delete <strong>{{ $unit->name }}</strong>? Units with children cannot be deleted.</p><form method="post" action="{{ route('admin.organisation-units.destroy',$unit) }}">@csrf @method('DELETE')<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger"><i class="fas fa-trash"></i> Delete</button></div></form></div></div>
@endforeach
<style>.org-stats{grid-template-columns:repeat(4,minmax(0,1fr))}.org-stat{border-left:5px solid var(--tone)}.org-stat .stat-icon{color:var(--tone);background:#f6f4fb}[data-diocese-picker][hidden]{display:none}@media(max-width:900px){.org-stats{grid-template-columns:repeat(2,1fr)}}@media(max-width:600px){.org-stats{grid-template-columns:1fr}}</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const allowedParentTypes = {
        province: [], diocese: ['province'], archdeaconry: ['diocese'],
        parish: ['archdeaconry', 'diocese'], local_church: ['parish', 'diocese'],
        fellowship: ['local_church'], chaplaincy: ['diocese'], institution: ['diocese', 'province'],
    };
    document.querySelectorAll('[data-organisation-form]').forEach(form => {
        const typeControl = form.querySelector('[data-unit-type]');
        const dioceseField = form.querySelector('[data-diocese-picker]');
        const parentField = form.querySelector('[data-parent-picker]');
        const diocese = dioceseField?.querySelector('select');
        const parent = form.querySelector('[data-parent-select]');
        if (!typeControl || !parent) return;
        const filterParents = reset => {
            const type = typeControl.value;
            const permitted = allowedParentTypes[type] || [];
            if (reset) parent.value = '';
            if (dioceseField) dioceseField.hidden = type !== 'local_church';
            if (parentField) parentField.hidden = type === 'province';
            [...parent.options].forEach(option => {
                if (!option.value) return;
                const typeAllowed = permitted.includes(option.dataset.parentType);
                const dioceseAllowed = type !== 'local_church' || !diocese?.value || option.dataset.diocese === diocese.value;
                option.hidden = !typeAllowed || !dioceseAllowed;
                option.disabled = option.hidden;
            });
            if (parent.selectedOptions[0]?.disabled) parent.value = '';
        };
        filterParents(false);
        typeControl.addEventListener('change', () => filterParents(true));
        diocese?.addEventListener('change', () => filterParents(true));
    });
});
</script>
@endsection
