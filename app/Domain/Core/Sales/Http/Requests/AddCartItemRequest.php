<?php

namespace App\Domain\Core\Sales\Http\Requests;

use App\Domain\Shared\Sales\LineExtras;
use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'product_variant_id' => ['nullable', 'integer'],
            'product_unit_id' => ['nullable', 'integer'],
            'qty' => ['required', 'integer', 'min:1'],
            // F&B only (P7-07.2).
            'modifier_ids' => ['nullable', 'array', 'max:50'],
            'modifier_ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:'.LineExtras::NOTE_MAX],
        ];
    }

    /** @return array<int, int> */
    public function modifierIds(): array
    {
        return array_map('intval', array_values($this->validated('modifier_ids') ?? []));
    }
}
