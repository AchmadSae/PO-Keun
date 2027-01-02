<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    /** The input field with the role names. */
    protected string $field = 'selectedRoles';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $userId = $this->route('user')?->id ?? null;
        $isCreate = $this->isMethod('post');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'password' => [$isCreate ? 'required' : 'nullable', 'string', 'min:8', 'confirmed'],
            'avatar' => ['nullable', 'image', 'max:2048'],
            $this->field => ['required', 'array', 'min:1'],
            "{$this->field}.*" => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ];
    }

    public function field(): string
    {
        return $this->field;
    }

    /** @return string[] */
    public function roles(): array
    {
        return array_values(array_unique($this->validated($this->field)));
    }
}
