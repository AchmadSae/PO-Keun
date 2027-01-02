<?php

namespace App\Domain\Core\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'store_name' => ['required', 'string', 'max:255'],
            'store_address' => ['required', 'string', 'max:500'],
            'store_phone' => ['nullable', 'string', 'max:50'],
            'store_email' => ['nullable', 'email', 'max:255'],
            'store_website' => ['nullable', 'string', 'max:255'],
            'store_city' => ['nullable', 'string', 'max:255'],
            'store_logo' => ['nullable', 'image', 'max:2048'],
        ];
    }
}
