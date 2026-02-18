<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SimulateUsageRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'tokens_to_spend' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tokens_to_spend.required' => 'Please specify the number of tokens to spend.',
            'tokens_to_spend.integer' => 'Tokens must be a whole number.',
            'tokens_to_spend.min' => 'You must spend at least 1 token.',
        ];
    }
}
