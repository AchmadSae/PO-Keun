<?php

namespace App\Domain\Core\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SalesTargetRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'monthly_sales_target' => ['required', 'numeric', 'min:0'],
        ];
    }
}
