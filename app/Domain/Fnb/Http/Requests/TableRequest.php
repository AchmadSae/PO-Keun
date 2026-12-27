<?php

namespace App\Domain\Fnb\Http\Requests;

use App\Domain\Fnb\Models\Table;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a table of the current outlet (P6-11). Names are unique per outlet. */
class TableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $table = $this->route('table');
        $tableId = $table instanceof Table ? $table->id : null;
        $outletId = $table instanceof Table ? $table->outlet_id : app(CurrentOutlet::class)->idOrDefault();

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('tables', 'name')->where('outlet_id', $outletId)->ignore($tableId),
            ],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama meja',
            'capacity' => 'kapasitas',
            'location' => 'lokasi',
        ];
    }
}
