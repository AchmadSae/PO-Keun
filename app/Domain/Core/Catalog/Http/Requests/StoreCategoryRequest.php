<?php

namespace App\Domain\Core\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Creating a category, on the dashboard and in /api/v1. */
class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimes:jpeg,jpg,png', 'max:2048'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
        ];
    }
}
