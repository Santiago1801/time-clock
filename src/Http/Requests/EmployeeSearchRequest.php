<?php

namespace Sd\TimeClock\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Employee search term. Authorization is done by the route middleware.
 */
final class EmployeeSearchRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function term(): string
    {
        return trim((string) $this->validated('q'));
    }
}
