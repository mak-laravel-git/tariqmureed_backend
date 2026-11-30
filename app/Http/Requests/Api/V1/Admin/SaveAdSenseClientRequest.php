<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Support\AdSenseCredentials;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveAdSenseClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The secret may stay blank once one is saved: the dashboard never shows it again.
     *
     * @return array<string, array<int, ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'clientId' => ['required', 'string', 'max:200', 'ends_with:.apps.googleusercontent.com'],
            'clientSecret' => [Rule::requiredIf(fn (): bool => AdSenseCredentials::clientSecret() === ''), 'nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'clientId.ends_with' => 'The client ID ends with .apps.googleusercontent.com.',
            'clientSecret.required' => 'Enter the client secret.',
        ];
    }
}
