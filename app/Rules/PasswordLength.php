<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PasswordLength implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Bcrypt принимает не более 72 байт, символ кириллицы занимает несколько байт.
        if (is_string($value) && strlen($value) > 72) {
            $fail('Пароль слишком длинный: максимум 72 латинских или 36 кириллических символов');
        }
    }
}
