<?php

namespace Sd\TimeClock\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;
use Sd\TimeClock\Domain\ReportPeriod;

/**
 * Report filters: inclusive local dates (`Y-m-d`, report timezone) and an
 * optional user id. Authorization is done by the route middleware.
 */
final class ReportRequest extends FormRequest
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
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'user_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $maxDays = $this->maxDays();
            if ($this->period()->days() > $maxDays) {
                $validator->errors()->add('end', __('time-clock::messages.validation.report_range', ['days' => $maxDays]));
            }
        }];
    }

    /**
     * @throws InvalidArgumentException only if called before validation passed
     */
    public function period(): ReportPeriod
    {
        return ReportPeriod::fromLocalDates(
            (string) $this->input('start'),
            (string) $this->input('end'),
            (string) config('time-clock.timezone', 'UTC'),
        );
    }

    public function startDate(): string
    {
        return (string) $this->validated('start');
    }

    public function endDate(): string
    {
        return (string) $this->validated('end');
    }

    public function userId(): ?int
    {
        $userId = $this->validated('user_id');

        return $userId === null ? null : (int) $userId;
    }

    private function maxDays(): int
    {
        return max(1, (int) config('time-clock.report_max_days', 93));
    }
}
