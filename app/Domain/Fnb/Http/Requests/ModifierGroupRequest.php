<?php

namespace App\Domain\Fnb\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ModifierGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'min_select' => ['required', 'integer', 'min:0'],
            'max_select' => ['required', 'integer', 'min:1', 'max:1000', 'gte:min_select'],
            'is_required' => ['nullable', 'boolean'],
            'modifiers' => ['required', 'array', 'min:1'],
            'modifiers.*.name' => ['required', 'string', 'max:255'],
            'modifiers.*.price_delta' => ['required', 'integer', 'between:-100000000,100000000'],
            'modifiers.*.is_active' => ['nullable', 'boolean'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ];
    }

    /** @return array{name: string, min_select: int, max_select: int, is_required: bool, modifiers: array, product_ids: array} */
    public function payload(): array
    {
        $validated = $this->validated();

        $validated['is_required'] = (bool) ($validated['is_required'] ?? false);
        $validated['modifiers'] = collect($validated['modifiers'])
            ->map(fn (array $modifier) => [
                'name' => $modifier['name'],
                'price_delta' => (int) $modifier['price_delta'],
                'is_active' => (bool) ($modifier['is_active'] ?? true),
            ])
            ->values()
            ->all();
        $validated['product_ids'] = collect($validated['product_ids'] ?? [])->map(fn ($id) => (int) $id)->values()->all();

        return $validated;
    }
}
