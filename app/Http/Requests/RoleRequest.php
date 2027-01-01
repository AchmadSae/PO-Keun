<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Create or update a role. The dashboard sends permission ids; names are accepted too,
 * so API clients can use the readable form.
 */
class RoleRequest extends FormRequest
{
    /** The input field with the permissions. */
    protected string $field = 'selectedPermission';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $role = $this->route('role');
        $roleId = $role instanceof Role ? $role->id : null;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($roleId),
            ],
            $this->field => ['present', 'array'],
            "{$this->field}.*" => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_int($value) && ! is_string($value)) {
                        $fail('Permission tidak valid.');

                        return;
                    }

                    if ($this->findPermissions([$value])->isEmpty()) {
                        $fail('Permission tidak dikenal.');
                    }
                },
            ],
        ];
    }

    public function field(): string
    {
        return $this->field;
    }

    /**
     * The selected permissions as models, in the order given, without duplicates.
     *
     * @return Collection<int, Permission>
     */
    public function permissions(): Collection
    {
        return $this->findPermissions($this->validated($this->field, []));
    }

    /**
     * @param  array<int, int|string>  $values
     * @return Collection<int, Permission>
     */
    private function findPermissions(array $values): Collection
    {
        $values = collect($values);
        $ids = $values->filter(fn ($value) => is_int($value) || ctype_digit((string) $value))
            ->map(fn ($value) => (int) $value);
        $names = $values->reject(fn ($value) => is_int($value) || ctype_digit((string) $value))
            ->map(fn ($value) => (string) $value);

        if ($ids->isEmpty() && $names->isEmpty()) {
            return collect();
        }

        return Permission::query()
            ->where('guard_name', 'web')
            ->where(function ($query) use ($ids, $names) {
                $query->whereIn('id', $ids->all())->orWhereIn('name', $names->all());
            })
            ->get()
            ->unique('id')
            ->values();
    }
}
