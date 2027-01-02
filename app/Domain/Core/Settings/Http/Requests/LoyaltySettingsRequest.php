<?php

namespace App\Domain\Core\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LoyaltySettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'enable_earn' => ['required', 'boolean'],
            'enable_redeem' => ['required', 'boolean'],
            'earn_rate_amount' => ['required', 'integer', 'min:1'],
            'redeem_point_value' => ['required', 'integer', 'min:1'],
            'tiers' => ['required', 'array'],
            'tiers.regular' => ['required', 'integer', 'min:0'],
            'tiers.silver' => ['required', 'integer', 'min:0'],
            'tiers.gold' => ['required', 'integer', 'min:0'],
            'tiers.platinum' => ['required', 'integer', 'min:0'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $tiers = array_map('intval', $this->input('tiers'));
            if ($tiers['silver'] < $tiers['regular'] || $tiers['gold'] < $tiers['silver'] || $tiers['platinum'] < $tiers['gold']) {
                $validator->errors()->add('tiers', 'Threshold tier harus berurutan dari Regular ke Platinum.');
            }
        }];
    }
}
