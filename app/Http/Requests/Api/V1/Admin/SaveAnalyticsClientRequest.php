<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Support\AnalyticsCredentials;
use Illuminate\Contracts\Validation\ValidationRule;

class SaveAnalyticsClientRequest extends SaveGoogleClientRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'propertyId' => ['required', 'string', 'regex:/^\d{6,15}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'propertyId.required' => 'Enter the property ID.',
            'propertyId.regex' => 'The property ID is a number, such as 123456789. It is not the "G-…" measurement ID.',
        ];
    }

    protected function credentials(): string
    {
        return AnalyticsCredentials::class;
    }
}
