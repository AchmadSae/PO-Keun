<?php

namespace App\Domain\Core\Customer\Http\Requests;

use App\Domain\Core\Customer\Services\LoyaltyService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The customer and member forms of the dashboard, which ask for the region. */
class CustomerWithRegionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // The column is a bigint.
            'no_telp' => ['required', 'regex:/^[0-9]{5,18}$/', Rule::unique('customers', 'no_telp')->ignore($this->route('customer') ?? $this->route('member'))],
            'address' => ['required', 'string'],
            'is_loyalty_member' => ['nullable', 'boolean'],
            'loyalty_tier' => ['nullable', 'string', Rule::in(array_keys(app(LoyaltyService::class)->tiers()))],
            'province_id' => ['required', 'string'],
            'regency_id' => ['required', 'string'],
            'district_id' => ['required', 'string'],
            'village_id' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return ['no_telp.regex' => 'Nomor telepon hanya boleh berisi 5 sampai 18 angka.'];
    }
}
