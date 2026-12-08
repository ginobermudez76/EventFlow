<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class MarkAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'registration_id' => ['required_without:qr_token', 'nullable', 'uuid'],
            'qr_token' => ['required_without:registration_id', 'nullable', 'string', 'min:40', 'max:128'],
        ];
    }
}
