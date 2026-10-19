<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParkingSpaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-parkings') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('number'))) {
            $this->merge(['number' => mb_strtoupper(trim($this->input('number')))]);
        }
    }

    public function rules(): array
    {
        $parking = $this->route('parking');
        $floor = match ($parking->type) {
            'outdoor' => ['in:0'],
            'underground' => ['between:-50,-1'],
            'multilevel' => ['between:1,100'],
        };

        return [
            'number' => ['required', 'string', 'max:20', Rule::unique('parking_spaces')->where('parking_id', $parking->id)->ignore($this->route('space'))],
            'floor' => ['required', 'integer', ...$floor],
            'hourly_rate' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000'],
            'is_accessible' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
