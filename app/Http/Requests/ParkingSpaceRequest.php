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

    public function messages(): array
    {
        return ['map_col.unique' => 'На этом этаже уже есть место с такими координатами'];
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
            'closure_reason' => ['nullable', 'string', 'max:160'],
            'map_row' => ['nullable', 'integer', 'min:1', 'max:1000', 'required_with:map_col'],
            'map_col' => [
                'nullable',
                'integer',
                'min:1',
                'max:12',
                'required_with:map_row',
                Rule::unique('parking_spaces', 'map_col')
                    ->where('parking_id', $parking->id)
                    ->where('floor', $this->integer('floor'))
                    ->where('map_row', $this->integer('map_row'))
                    ->ignore($this->route('space')),
            ],
            'number' => [
                'required',
                'string',
                'max:20',
                Rule::unique('parking_spaces')
                    ->where('parking_id', $parking->id)
                    ->ignore($this->route('space')),
            ],
            'floor' => ['required', 'integer', ...$floor],
            'hourly_rate' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000'],
            'is_accessible' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
