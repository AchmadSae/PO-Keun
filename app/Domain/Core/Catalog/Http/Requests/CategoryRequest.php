<?php

namespace App\Domain\Core\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Updating a category, on the dashboard and in /api/v1. Without an image the old one stays. */
class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png', 'max:2048'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
        ];
    }
}
