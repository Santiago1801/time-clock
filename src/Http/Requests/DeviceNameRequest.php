<?php

namespace Sd\TimeClock\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Enroll or rename a device. Authorization is done by the route middleware.
 */
final class DeviceNameRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    public function deviceName(): string
    {
        return trim((string) $this->validated('name'));
    }
}
