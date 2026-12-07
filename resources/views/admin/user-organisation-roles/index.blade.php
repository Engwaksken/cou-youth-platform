@extends('admin.layout')
@section('title', 'Role assignments')

@section('content')
@php
    $cmsRoles = \App\Models\User::CMS_ROLES;
    $failedForm = $errors->any() ? old('_assignment_form') : null;
    $failedAssignment = (string) old('_assignment_id');
@endphp
<div class="page-head">
    <div><h1><i class="fas fa-user-shield" aria-hidden="true"></i> Organisation role assignments</h1><p>Who has which role. To make a new role or change what a role can do, go to <a href="{{ route('admin.roles.index') }}">Roles</a>.</p></div>
    <button class="btn btn-primary" type="button" data-user-dialog="create-assignment"><i class="fas fa-plus" aria-hidden="true"></i> Assign role</button>
</div>

<div class="card table-card">
    <div class="users-table-heading"><h2>People with roles</h2><span class="badge">{{ number_format($people->total()) }} {{ $people->total() === 1 ? 'person' : 'people' }} · {{ number_format($assignmentTotal) }} {{ $assignmentTotal === 1 ? 'role' : 'roles' }}</span></div>
    <div class="table-wrap">
        <table class="users-table assignments-table">
            <caption class="users-sr-only">People with organisation roles, each role with its actions</caption>
            <thead><tr><th scope="col">User</th><th scope="col">Roles</th><th scope="col">Actions</th></tr></thead>
            <tbody>
            @forelse($people as $person)
                <tr>
                    <td><div class="user-identity"><span class="user-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($person->name ?? '?', 0, 1)) }}</span><div><strong>{{ $person->name }}</strong><small>{{ $person->email }}</small></div></div></td>
                    <td><ul class="assignment-list">
                        @foreach($person->organisationRoles as $assignment)
                            <li>
                                <div><strong>{{ $assignment->role }}</strong><small>{{ $assignment->organisationUnit?->name ?? 'Global' }}</small></div>
                                <span class="assignment-status {{ $assignment->is_active ? 'is-active' : 'is-inactive' }}">{{ $assignment->is_active ? 'Active' : 'Inactive' }}</span>
                                <div class="actions">
                                    <button class="icon-btn" type="button" data-user-dialog="edit-assignment-{{ $assignment->id }}" title="Edit assignment" aria-label="Edit {{ $assignment->role }} for {{ $person->name }}"><i class="fas fa-pen" aria-hidden="true"></i></button>
                                    <button class="icon-btn icon-btn-danger" type="button" data-user-dialog="delete-assignment-{{ $assignment->id }}" title="Remove assignment" aria-label="Remove {{ $assignment->role }} from {{ $person->name }}"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </div>
                            </li>
                        @endforeach
                    </ul></td>
                    <td><button class="btn btn-light" type="button" data-user-dialog="create-assignment" data-assign-user="{{ $person->id }}" aria-label="Add another role for {{ $person->name }}"><i class="fas fa-plus" aria-hidden="true"></i> Add role</button></td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty"><i class="fas fa-user-shield" aria-hidden="true"></i><p>No role assignments. Assign a role to get started.</p></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination users-pagination">{{ $people->links() }}</div>
</div>

<dialog class="user-dialog" id="create-assignment" aria-labelledby="create-assignment-title" @if($failedForm === 'create' || ($failedForm === null && request()->boolean('assign'))) data-auto-open @endif>
    <div class="user-dialog-heading"><div><h2 id="create-assignment-title">Assign role</h2><p>Choose the person, the church unit where they will use the role, and the role. A person who already has a role keeps it: this adds another.</p></div><button class="icon-btn" type="button" data-user-dialog-close aria-label="Close assign role dialog"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.user-organisation-roles.store') }}">
        @csrf
        <input type="hidden" name="_assignment_form" value="create">
        @include('admin.user-organisation-roles.partials.form', ['formId' => 'create', 'editingAssignment' => null, 'restoreInput' => $failedForm === 'create'])
        <div class="modal-actions"><button class="btn btn-light" type="button" data-user-dialog-close>Cancel</button><button class="btn btn-primary" type="submit">Create assignment</button></div>
    </form>
</dialog>

@foreach($assignments as $assignment)
    @php($restoreEdit = $failedForm === 'edit' && $failedAssignment === (string) $assignment->id)
    <dialog class="user-dialog" id="edit-assignment-{{ $assignment->id }}" aria-labelledby="edit-assignment-title-{{ $assignment->id }}" @if($restoreEdit) data-auto-open @endif>
        <div class="user-dialog-heading"><div><h2 id="edit-assignment-title-{{ $assignment->id }}">Edit role assignment</h2><p>{{ $assignment->user?->name }} — {{ $assignment->user?->email }}</p></div><button class="icon-btn" type="button" data-user-dialog-close aria-label="Close edit assignment dialog"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
        <form method="POST" action="{{ route('admin.user-organisation-roles.update', $assignment) }}">
            @csrf @method('PUT')
            <input type="hidden" name="_assignment_form" value="edit"><input type="hidden" name="_assignment_id" value="{{ $assignment->id }}">
            @include('admin.user-organisation-roles.partials.form', ['formId' => 'assignment-'.$assignment->id, 'editingAssignment' => $assignment, 'restoreInput' => $restoreEdit])
            <div class="modal-actions"><button class="btn btn-light" type="button" data-user-dialog-close>Cancel</button><button class="btn btn-primary" type="submit">Save changes</button></div>
        </form>
    </dialog>
    <dialog class="user-dialog user-dialog-confirm" id="delete-assignment-{{ $assignment->id }}" aria-labelledby="delete-assignment-title-{{ $assignment->id }}" @if($failedForm === 'delete' && $failedAssignment === (string) $assignment->id) data-auto-open @endif>
        <div class="user-dialog-heading"><h2 id="delete-assignment-title-{{ $assignment->id }}">Remove assignment?</h2><button class="icon-btn" type="button" data-user-dialog-close aria-label="Close remove assignment dialog"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
        <p>Remove <strong>{{ $assignment->role }}</strong> from <strong>{{ $assignment->user?->name }}</strong> in {{ $assignment->organisationUnit?->name ?? 'Global' }}? The user account will not be deleted.</p>
        @if($failedForm === 'delete' && $failedAssignment === (string) $assignment->id)<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('admin.user-organisation-roles.destroy', $assignment) }}">
            @csrf @method('DELETE')
            <input type="hidden" name="_assignment_form" value="delete"><input type="hidden" name="_assignment_id" value="{{ $assignment->id }}">
            <div class="modal-actions"><button class="btn btn-light" type="button" data-user-dialog-close autofocus>Cancel</button><button class="btn btn-danger" type="submit">Remove assignment</button></div>
        </form>
    </dialog>
@endforeach
@endsection

@include('admin.partials.account-modals')

@push('styles')
<style>
    .assignments-table{min-width:760px}.assignment-hint{display:block;margin-top:5px;font-weight:400;font-size:.8rem;color:var(--muted);line-height:1.4}.assignment-status{display:inline-flex;padding:5px 9px;border-radius:999px;font-size:0.75rem;font-weight:800}.assignment-status.is-active{background:#ecfdf5;color:#166534}.assignment-status.is-inactive{background:#f2f4f7;color:#475467}.assignment-active{display:flex;align-items:center;gap:8px;margin-top:16px}.assignment-active input{width:18px;height:18px;accent-color:var(--primary)}.assignment-list{list-style:none;margin:0;padding:0;display:grid;gap:8px}.assignment-list li{display:grid;grid-template-columns:minmax(0,1fr) auto auto;gap:10px;align-items:center}.assignment-list small{display:block;color:var(--muted)}
</style>
@endpush

@push('scripts')
<script>
// "Add role" on a person opens the assign dialog with that person chosen.
document.querySelectorAll('[data-assign-user]').forEach(button => {
    button.addEventListener('click', () => {
        const select = document.querySelector('#create-assignment select[name="user_id"]');
        if (select) select.value = button.dataset.assignUser;
    });
});
document.querySelectorAll('[data-role-scope]').forEach(scope => {
    const form = scope.closest('form');
    const roleSelect = form.querySelector('[data-scoped-roles]');
    const status = form.querySelector('[data-role-status]');
    const initialRoleValue = roleSelect.value;
    let initialRender = true;
    const filterRoles = () => {
        let visibleNamedRoles = 0;
        let selectedRoleIsValid = true;
        Array.from(roleSelect.options).forEach(option => {
            if (!option.hasAttribute('data-organisation-id')) return;
            const matches = option.dataset.organisationId === '' || option.dataset.organisationId === scope.value;
            const preserveInitialAssignment = initialRender && roleSelect.hasAttribute('data-preserve-assignment') && option.value === initialRoleValue;
            option.hidden = !matches && !preserveInitialAssignment;
            option.disabled = !matches && !preserveInitialAssignment;
            if (!option.hidden) visibleNamedRoles++;
            if (option.selected && option.disabled) selectedRoleIsValid = false;
        });
        if (!selectedRoleIsValid) roleSelect.value = '';
        if (status) status.textContent = visibleNamedRoles
            ? `${visibleNamedRoles} organisation role${visibleNamedRoles === 1 ? '' : 's'} available for this scope.`
            : 'No organisation-specific roles available for this scope.';
    };
    scope.addEventListener('change', filterRoles);
    filterRoles();
    initialRender = false;
});
</script>
@endpush
