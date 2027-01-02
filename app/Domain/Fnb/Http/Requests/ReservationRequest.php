<?php

namespace App\Domain\Fnb\Http\Requests;

use App\Domain\Fnb\Support\TenantTime;
use Illuminate\Foundation\Http\FormRequest;

/** A reservation at the current outlet; the table itself is checked by ReservationService. */
class ReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('reserved_at')) {
            $this->merge(['reserved_at' => TenantTime::withOffset($this->input('reserved_at'))]);
        }
    }

    public function rules(): array
    {
        return [
            'table_id' => ['required', 'integer'],
            'customer_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'party_size' => ['required', 'integer', 'min:1', 'max:1000'],
            'reserved_at' => ['required', 'date', 'after:now'],
        ];
    }
}
