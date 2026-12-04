@extends('admin.layout')
@section('title', 'Roles')
@section('content')
@php
    $failedForm = $errors->any() ? old('_role_form') : null;
    $assignUrl = fn ($role = null) => route('admin.user-organisation-roles.index', array_filter(['assign' => 1, 'role' => $role?->name, 'organisation_unit_id' => $role?->organisation_unit_id]));
@endphp
<div class="page-head">
    <div><h1><i class="fas fa-shield-halved"></i> Roles</h1><p>A role is a list of things a person may do in the admin area. Create the role here, then give it to people.</p></div>
    <div class="role-head-actions">
        <a class="btn btn-light" href="{{ $assignUrl() }}"><i class="fas fa-user-plus"></i> Assign a role to someone</a>
        <button class="btn btn-primary" type="button" data-open-modal="role-create"><i class="fas fa-plus"></i> Create role</button>
    </div>
</div>

<div class="card role-steps">
    <h2>How to give someone access</h2>
    <ol>
        <li><span class="role-step-no">1</span><div><strong>Create a role</strong><p>Name it after the job, for example "Diocesan Youth Coordinator", choose its church unit and tick what it can do.</p></div></li>
        <li><span class="role-step-no">2</span><div><strong>Assign it to a person</strong><p>Press <em>Assign</em> next to the role, choose the person and save. You can also use <a href="{{ $assignUrl() }}">Role assignments</a>.</p></div></li>
        <li><span class="role-step-no">3</span><div><strong>They sign in</strong><p>The next time they sign in, they see only the pages the role allows, for their church unit.</p></div></li>
    </ol>
    <p class="role-builtin"><i class="fas fa-circle-info"></i> The built-in roles (such as {{ implode(', ', array_slice(\App\Models\User::CMS_ROLES, 0, 3)) }}) already exist and can be assigned straight away. Create a role here only when you need a different mix of access.</p>
</div>

<div class="card table-card">
    <div class="table-wrap"><table>
        <thead><tr><th>Role</th><th>Church unit</th><th>What it can do</th><th>People</th><th>Actions</th></tr></thead>
        <tbody>
        @forelse($roles as $role)
            @php($summary = \App\Http\Requests\Admin\OrganisationRolePermissions::summary($role->permissions ?? []))
            <tr>
                <td><strong>{{ $role->name }}</strong></td>
                <td>{{ $role->organisationUnit?->name ?? 'All Church' }}</td>
                <td class="role-summary">{{ $summary !== '' ? $summary : 'Nothing ticked yet' }}</td>
                <td>{{ number_format((int) $role->assignments_count) }}</td>
                <td><div class="actions">
                    <a class="btn btn-primary btn-sm" href="{{ $assignUrl($role) }}" title="Give this role to a person"><i class="fas fa-user-plus"></i> Assign</a>
                    <button class="icon-btn" type="button" data-open-modal="role-edit-{{ $role->id }}" title="Edit" aria-label="Edit {{ $role->name }}"><i class="fas fa-pen"></i></button>
                    <button class="icon-btn" type="button" data-open-modal="role-delete-{{ $role->id }}" title="Delete" aria-label="Delete {{ $role->name }}"><i class="fas fa-trash"></i></button>
                </div></td>
            </tr>
        @empty
            <tr><td colspan="5" class="empty">No roles yet. Press <strong>Create role</strong> to make one, or assign a built-in role.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="pagination">{{ $roles->links() }}</div>
</div>

<div id="role-create" class="modal @if($failedForm === 'create') open @endif"><div class="modal-card large">
    <div class="modal-head"><h2>Create role</h2><button class="icon-btn" type="button" data-close-modal aria-label="Close"><i class="fas fa-xmark"></i></button></div>
    @if($failedForm === 'create')<div class="alert alert-error" role="alert"><ul class="errors">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
    <form method="post" action="{{ route('admin.roles.store') }}">@csrf
        <input type="hidden" name="_role_form" value="create">
        <div class="form-grid">
            <label>Role name<input name="name" maxlength="100" required placeholder="e.g. Diocesan Youth Coordinator" value="{{ $failedForm === 'create' ? old('name') : '' }}"><small>Name it after the job people do.</small></label>
            <x-admin.unit-select label="Church unit" :required="true" :selected="$failedForm === 'create' ? old('organisation_unit_id') : null" />
            @include('admin.organisation-roles._permissions', ['selected' => $failedForm === 'create' ? (array) old('permissions', []) : [], 'formId' => 'create'])
        </div>
        <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-plus"></i> Create role</button></div>
    </form>
</div></div>

@foreach($roles as $role)
    @php($restore = $failedForm === 'edit-'.$role->id)
    <div id="role-edit-{{ $role->id }}" class="modal @if($restore) open @endif"><div class="modal-card large">
        <div class="modal-head"><h2>Edit {{ $role->name }}</h2><button class="icon-btn" type="button" data-close-modal aria-label="Close"><i class="fas fa-xmark"></i></button></div>
        @if($restore)<div class="alert alert-error" role="alert"><ul class="errors">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('admin.roles.update', $role) }}">@csrf @method('PUT')
            <input type="hidden" name="_role_form" value="edit-{{ $role->id }}">
            <div class="form-grid">
                <label>Role name<input name="name" maxlength="100" required placeholder="e.g. Diocesan Youth Coordinator" value="{{ $restore ? old('name') : $role->name }}"></label>
                <x-admin.unit-select label="Church unit" :required="true" :selected="$restore ? old('organisation_unit_id') : $role->organisation_unit_id" />
                @include('admin.organisation-roles._permissions', ['selected' => $restore ? (array) old('permissions', []) : ($role->permissions ?? []), 'formId' => 'role-'.$role->id])
            </div>
            @if($role->assignments_count)<p class="muted role-note"><i class="fas fa-circle-info"></i> {{ $role->assignments_count }} {{ \Illuminate\Support\Str::plural('person', (int) $role->assignments_count) }} with this role get the changes straight away.</p>@endif
            <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save role</button></div>
        </form>
    </div></div>
    <div id="role-delete-{{ $role->id }}" class="modal"><div class="modal-card small">
        <div class="modal-head"><h2>Delete role?</h2><button class="icon-btn" type="button" data-close-modal aria-label="Close"><i class="fas fa-xmark"></i></button></div>
        @if($role->assignments_count)
            <p class="danger-copy"><strong>{{ $role->name }}</strong> is given to {{ $role->assignments_count }} {{ \Illuminate\Support\Str::plural('person', (int) $role->assignments_count) }}. Remove it from them in <a href="{{ route('admin.user-organisation-roles.index') }}">Role assignments</a> first.</p>
            <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Close</button></div>
        @else
            <p class="danger-copy">Delete <strong>{{ $role->name }}</strong>? This cannot be undone.</p>
            <form method="post" action="{{ route('admin.roles.destroy', $role) }}">@csrf @method('DELETE')
                <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger"><i class="fas fa-trash"></i> Delete</button></div>
            </form>
        @endif
    </div></div>
@endforeach

<style>
.role-head-actions{display:flex;gap:8px;flex-wrap:wrap}
.role-steps h2{margin:0 0 12px;font-size:1.05rem}
.role-steps ol{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.role-steps li{display:flex;gap:12px;align-items:flex-start;padding:12px;border:1px solid var(--border);border-radius:12px;background:#fafafa}
.role-steps p{margin:4px 0 0;color:var(--muted);font-size:.85rem;line-height:1.45}
.role-step-no{flex:0 0 2rem;height:2rem;border-radius:50%;display:grid;place-items:center;background:var(--primary);color:#fff;font-weight:800}
.role-builtin{margin:12px 0 0;font-size:.85rem;color:var(--muted)}.role-builtin i{color:var(--primary);margin-right:4px}
.role-summary{max-width:420px;font-size:.85rem;color:#475467;line-height:1.45}
.role-note{font-size:.85rem;margin:10px 0 0}
.perm-picker{border:1px solid var(--border);border-radius:12px;padding:12px 14px;margin:0}
.perm-picker legend{font-weight:800;padding:0 6px}
.perm-help{margin:0 0 10px;color:var(--muted);font-size:.85rem}
.perm-quick{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px}
.perm-table-wrap{overflow-x:auto}
.perm-matrix{min-width:0;width:100%;border-collapse:collapse}
.perm-matrix th,.perm-matrix td{padding:7px 10px;text-align:center;border-bottom:1px solid #eef0f3}
.perm-matrix thead th{font-size:.7rem}
.perm-matrix tbody th{text-align:left;background:none;color:inherit;font-size:.88rem;text-transform:none;letter-spacing:0;font-weight:700}
.perm-matrix input{width:18px;height:18px;margin:0;cursor:pointer;accent-color:var(--primary)}
.perm-matrix tr:hover td,.perm-matrix tr:hover th{background:#faf8ff}
.perm-none{color:#c0c4cc}
@media(max-width:900px){.role-steps ol{grid-template-columns:1fr}}
</style>
<script>
(() => {
    document.querySelectorAll('[data-perm-picker]').forEach((picker) => {
        const rows = Array.from(picker.querySelectorAll('[data-perm-row]'));
        const boxes = (row) => Array.from(row.querySelectorAll('[data-perm-action]'));
        const syncRow = (row) => {
            const all = row.querySelector('[data-perm-all]');
            const ticked = boxes(row).filter((b) => b.checked).length;
            all.checked = ticked === boxes(row).length;
            all.indeterminate = ticked > 0 && ticked < boxes(row).length;
        };
        rows.forEach((row) => {
            const view = row.querySelector('[data-perm-action="view"]');
            boxes(row).forEach((box) => box.addEventListener('change', () => {
                // Adding, editing or deleting happens on the area's page, so it needs View.
                if (box !== view && box.checked && view) view.checked = true;
                if (box === view && !view.checked) boxes(row).forEach((b) => { b.checked = false; });
                syncRow(row);
            }));
            row.querySelector('[data-perm-all]').addEventListener('change', (e) => {
                boxes(row).forEach((b) => { b.checked = e.target.checked; });
                syncRow(row);
            });
            syncRow(row);
        });
        picker.querySelectorAll('[data-perm-preset]').forEach((button) => button.addEventListener('click', () => {
            const preset = button.dataset.permPreset;
            rows.forEach((row) => {
                boxes(row).forEach((b) => { b.checked = preset === 'all' || (preset === 'view' && b.dataset.permAction === 'view'); });
                syncRow(row);
            });
        }));
    });
})();
</script>
@endsection
