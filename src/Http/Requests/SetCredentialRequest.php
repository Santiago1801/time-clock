<?php

namespace Sd\TimeClock\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Sd\TimeClock\Domain\PinPolicy;
use Sd\TimeClock\Models\Credential;

/**
 * Set or reset an employee's code and PIN. Authorization is done by the
 * route middleware.
 */
final class SetCredentialRequest extends FormRequest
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
        $table = (new Credential())->getTable();

        return [
            'employee_code' => [
                'required',
                'string',
                'max:32',
                Rule::unique($table, 'employee_code')->ignore((int) $this->route('user'), 'user_id'),
            ],
            'pin' => ['required', 'string', 'regex:'.$this->container->make(PinPolicy::class)->pattern()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin.regex' => __('time-clock::messages.validation.pin_format', [
                'min' => config('time-clock.pin_min_length'),
                'max' => config('time-clock.pin_max_length'),
            ]),
        ];
    }

    public function employeeCode(): string
    {
        return (string) $this->validated('employee_code');
    }

    public function pin(): string
    {
        return (string) $this->validated('pin');
    }
}
