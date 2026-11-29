<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\RoleEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept a role by its name as shown ("Super Admin") as well as "super-admin".
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('owner'))) {
            $this->merge(['owner' => Str::slug($this->input('owner'))]);
        }
    }

    /**
     * @return array<string, array<int, ValidationRule|string|object|null>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'subtitle' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($this->route('id'))],
            'owner' => ['required', Rule::exists('roles', 'name')->where('guard_name', RoleEnum::ADMIN->guard())],
            // Left empty, the account keeps its password.
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'image' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+()\-. ]{5,30}$/'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'employee_id' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => "Enter the person's name.",
            'subtitle.required' => 'Enter an email address.',
            'subtitle.email' => 'Enter a valid email address.',
            'subtitle.unique' => 'Another account already uses this email address.',
            'owner.exists' => 'Choose one of the roles listed under Roles & Permissions.',
            'password.required' => 'Enter a password for the new account.',
            'password.confirmed' => 'The two passwords do not match.',
            'image.required' => 'Choose a photo.',
            'image.max' => 'The photo address is too long. Upload the photo or choose it from the media library.',
            'phone.regex' => 'Enter a phone number with 5 to 30 digits, spaces or + ( ) - . characters.',
            'employee_id.required' => 'Press "Generate" to give the account an Employee ID.',
        ];
    }
}
