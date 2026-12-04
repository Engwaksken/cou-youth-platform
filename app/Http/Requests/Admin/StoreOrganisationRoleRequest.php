<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Models\User;

final class StoreOrganisationRoleRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->can('create', \App\Models\OrganisationRole::class) ?? false; }

    /** Unknown entries are still sent on to validation, so they are refused rather than dropped. */
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('permissions'))) {
            $sent = $this->input('permissions');
            $unknown = array_values(array_diff(array_map('strval', $sent), OrganisationRolePermissions::allowed()));
            $this->merge(['permissions' => array_merge(OrganisationRolePermissions::expand($sent), $unknown)]);
        }
    }

    public function rules(): array
    {
        return [
            'organisation_unit_id' => ['required', 'integer', 'exists:organisation_units,id'],
            'name' => ['required', 'string', 'max:100', function ($attribute, $value, $fail): void {
                $builtInNames = array_map(fn (string $name): string => strtolower(trim($name)), User::CMS_ROLES);
                if (in_array(strtolower(trim((string) $value)), $builtInNames, true)) {
                    $fail('The selected name is reserved for a built-in role.');
                }
            }, Rule::unique('organisation_roles', 'name')->where(fn ($query) => $query->where('organisation_unit_id', $this->input('organisation_unit_id')))],
            'permissions' => ['nullable', 'array', 'max:100'],
            'permissions.*' => ['required', 'string', Rule::in(OrganisationRolePermissions::allowed())],
        ];
    }
}
