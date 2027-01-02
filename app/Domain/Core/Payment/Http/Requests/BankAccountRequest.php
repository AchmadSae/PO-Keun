<?php

namespace App\Domain\Core\Payment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BankAccountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'max:50'],
            'account_name' => ['required', 'string', 'max:100'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,svg', 'max:1024'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** The dashboard form sends the current logo path back when no new file was chosen. */
    protected function prepareForValidation(): void
    {
        if (! $this->hasFile('logo')) {
            $this->request->remove('logo');
            $this->json()->remove('logo');
        }
    }
}
