{{-- What a role can do, as a grid of areas and actions. Expects $selected (route names) and $formId. --}}
@php($groups = \App\Http\Requests\Admin\OrganisationRolePermissions::groups())
@php($actions = \App\Http\Requests\Admin\OrganisationRolePermissions::ACTIONS)
<fieldset class="span-2 perm-picker" data-perm-picker>
    <legend>What can people with this role do?</legend>
    <p class="perm-help">Tick what they may do in each area. They only see the pages ticked here. Adding, editing or deleting also lets them view that area.</p>
    <div class="perm-quick">
        <button type="button" class="btn btn-light btn-sm" data-perm-preset="view"><i class="fas fa-eye"></i> View everything</button>
        <button type="button" class="btn btn-light btn-sm" data-perm-preset="all"><i class="fas fa-check-double"></i> Tick all</button>
        <button type="button" class="btn btn-light btn-sm" data-perm-preset="none"><i class="fas fa-eraser"></i> Clear</button>
    </div>
    <div class="perm-table-wrap">
        <table class="perm-matrix" data-no-bulk-delete>
            <thead><tr><th scope="col">Area</th>@foreach($actions as $label)<th scope="col">{{ $label }}</th>@endforeach<th scope="col">All</th></tr></thead>
            <tbody>
            @foreach($groups as $area => $group)
                <tr data-perm-row>
                    <th scope="row">{{ $group['label'] }}</th>
                    @foreach($actions as $action => $label)
                        <td>
                            @if(isset($group['actions'][$action]))
                                @php($value = $group['actions'][$action][0])
                                <input type="checkbox" name="permissions[]" value="{{ $value }}" data-perm-action="{{ $action }}" id="{{ $formId }}-{{ $area }}-{{ $action }}" aria-label="{{ $label }} {{ $group['label'] }}" @checked(array_intersect($group['actions'][$action], $selected))>
                            @else
                                <span class="perm-none" aria-hidden="true">–</span>
                            @endif
                        </td>
                    @endforeach
                    <td><input type="checkbox" data-perm-all aria-label="Everything in {{ $group['label'] }}"></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</fieldset>
