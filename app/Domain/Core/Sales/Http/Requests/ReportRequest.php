<?php

namespace App\Domain\Core\Sales\Http\Requests;

use App\Domain\Core\Sales\Services\ReportScope;
use Illuminate\Foundation\Http\FormRequest;

/** Filters shared by the reports of /api/v1; each report uses the ones that apply to it. */
class ReportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'invoice' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:255'],
            'cashier_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'outlet' => ['nullable', 'in:all'],
            'business_profile' => ['nullable', 'string', 'max:50'],
        ];
    }

    /** The filters as the reports take them; `outlet` stays null for anyone but a super-admin. */
    public function filters(): array
    {
        return [...$this->validated(), ...app(ReportScope::class)->filters($this)];
    }
}
