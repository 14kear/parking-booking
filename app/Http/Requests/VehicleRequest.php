<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('vehicle')
            ? $this->user()?->can('manage-vehicle', $this->route('vehicle')) ?? false
            : $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('plate'))) {
            $plate = mb_strtoupper(preg_replace('/[\s-]+/u', '', $this->input('plate')));
            $this->merge([
                'plate' => strtr($plate, [
                    'А' => 'A',
                    'В' => 'B',
                    'Е' => 'E',
                    'К' => 'K',
                    'М' => 'M',
                    'Н' => 'H',
                    'О' => 'O',
                    'Р' => 'P',
                    'С' => 'C',
                    'Т' => 'T',
                    'У' => 'Y',
                    'Х' => 'X',
                ]),
            ]);
        }
    }

    public function rules(): array
    {
        $ownerId = $this->route('vehicle')?->user_id ?? $this->user()->id;

        return [
            'plate' => [
                'required',
                'string',
                'min:3',
                'max:20',
                'regex:/^[A-ZА-ЯЁ0-9]+$/u',
                Rule::unique('vehicles')->where('user_id', $ownerId)->ignore($this->route('vehicle')),
            ],
            'brand' => ['required', 'string', 'max:80'],
            'model' => ['required', 'string', 'max:80'],
            'proof' => [
                'nullable',
                'image',
                'mimes:jpeg,png,webp',
                'max:4096',
                'dimensions:max_width=5000,max_height=5000',
            ],
            'accessibility_requested' => ['required', 'boolean'],
        ];
    }
}
