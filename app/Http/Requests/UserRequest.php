<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\PasswordLength;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-users') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($this->route('user')),
            ],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => [
                $this->route('user') ? 'nullable' : 'required',
                'string',
                'min:8',
                new PasswordLength,
                'confirmed',
            ],
        ];
    }
}
