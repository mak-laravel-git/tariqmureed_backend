<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/**
 * The same account details as an update; a new account also needs a password, a photo and an Employee ID.
 */
class StoreStaffRequest extends UpdateStaffRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string|object|null>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'password' => ['required', 'confirmed', Password::defaults()],
            'image' => ['required', 'string', 'max:255'],
            'employee_id' => ['required', 'string', 'max:30'],
        ];
    }
}
