<?php

namespace App\Http\Requests;

use App\Models\Parking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParkingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('manage-parkings') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Parking::TYPES))],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Заполните это поле.',
            'string' => 'Введите текст.',
            'max' => 'Не более :max символов.',
            'in' => 'Выберите значение из списка.',
            'boolean' => 'Недопустимое значение.',
        ];
    }
}
