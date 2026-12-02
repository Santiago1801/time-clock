<?php

namespace Sd\TimeClock\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Sd\TimeClock\Domain\PunchType;

/**
 * Only the employee code, PIN and intent are accepted. Time, date, user and
 * device never come from the client; any other input is ignored.
 */
final class PunchRequest extends FormRequest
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
            'employee_code' => ['required', 'string', 'max:32'],
            'pin' => ['required', 'string', 'max:32'],
            'type' => ['required', 'string', Rule::enum(PunchType::class)],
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

    public function punchType(): PunchType
    {
        return PunchType::from($this->validated('type'));
    }
}
