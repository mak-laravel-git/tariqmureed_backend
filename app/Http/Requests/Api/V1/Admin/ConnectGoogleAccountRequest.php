<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ConnectGoogleAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * What Google adds to the address it sends the administrator back to.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:2048'],
            'state' => ['required', 'string', 'max:100'],
        ];
    }
}
