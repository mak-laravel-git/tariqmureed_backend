<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMailSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mailer' => ['required', 'string', Rule::in(['smtp', 'log'])],
            'host' => ['nullable', 'string', 'max:255', 'required_if:mailer,smtp'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535', 'required_if:mailer,smtp'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'scheme' => ['nullable', 'string', Rule::in(['', 'smtp', 'smtps'])],
            'fromAddress' => ['required', 'string', 'email:rfc', 'max:254'],
            'fromName' => ['required', 'string', 'max:120'],
        ];
    }
}
