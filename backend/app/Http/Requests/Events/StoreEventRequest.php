<?php

namespace App\Http\Requests\Events;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'cover_image_url' => ['nullable', 'string', 'max:500'],
            'modality' => ['required', Rule::in(['in_person', 'virtual', 'hybrid'])],
            'visibility' => ['required', Rule::in(['public', 'private', 'unlisted'])],
            'location' => [
                Rule::requiredIf(fn () => in_array($this->input('modality'), ['in_person', 'hybrid'], true)),
                'nullable',
                'string',
                'max:255',
            ],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'registration_opens_at' => ['nullable', 'date'],
            'registration_closes_at' => ['nullable', 'date', 'after_or_equal:registration_opens_at'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'waitlist_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
