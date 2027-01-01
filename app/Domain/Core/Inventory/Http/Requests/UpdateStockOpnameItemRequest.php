<?php

namespace App\Domain\Core\Inventory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStockOpnameItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'physical_stock' => ['nullable', 'integer', 'min:0'],
            'adjustment_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Null when the product has not been counted yet. */
    public function physicalStock(): ?int
    {
        $counted = $this->validated('physical_stock');

        return $counted === null ? null : (int) $counted;
    }
}
