<?php

namespace App\Domain\Core\Outlet\Http\Requests;

use App\Domain\Core\Outlet\Services\OutletService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OutletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'business_profile' => $this->input('business_profile') ?: null,
            'active' => $this->boolean('active', $this->route('outlet')?->active ?? true),
        ]);
    }

    public function rules(): array
    {
        $outlet = $this->route('outlet');

        return [
            'code' => ['required', 'string', 'max:32', 'alpha_dash', Rule::unique('outlets', 'code')->ignore($outlet?->id)],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:32'],
            'business_profile' => ['nullable', 'string', Rule::in(app(OutletService::class)->enabledProfiles())],
            'active' => ['boolean'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ];
    }

    public function attributesForOutlet(): array
    {
        return collect($this->validated())->only(['code', 'name', 'address', 'phone', 'business_profile', 'active'])->all();
    }

    /** @return int[]|null null when the request does not name the users */
    public function userIds(): ?array
    {
        if (! $this->has('user_ids')) {
            return null;
        }

        return array_values(array_unique(array_map('intval', $this->validated('user_ids') ?? [])));
    }
}
