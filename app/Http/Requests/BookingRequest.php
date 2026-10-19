<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');

        return $booking ? ($this->user()?->can('manage-booking', $booking) ?? false) : $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'parking_space_id' => ['required', 'integer'],
            'vehicle_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'request_token' => ['required', 'uuid'],
            'version' => $this->route('booking') ? ['required', 'integer', 'min:1'] : ['nullable', 'integer'],
        ];
    }
}
