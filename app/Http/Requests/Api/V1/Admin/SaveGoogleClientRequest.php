<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Support\GoogleCredentials;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Google Cloud OAuth client a dashboard page signs in with.
 */
abstract class SaveGoogleClientRequest extends FormRequest
{
    /** @return class-string<GoogleCredentials> */
    abstract protected function credentials(): string;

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
            'clientSecret' => [Rule::requiredIf(fn (): bool => $this->credentials()::clientSecret() === ''), 'nullable', 'string', 'max:200'],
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
