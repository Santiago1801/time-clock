<?php

namespace Sd\TimeClock\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Sd\TimeClock\Application\Correction;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\PunchType;

/**
 * One correction (top-level fields) or several validated and stored
 * together (`corrections: [...]`), sharing `user_id` and `reason`.
 * `occurred_at` is a local datetime (`Y-m-d\TH:i`) in the configured
 * timezone. The author is the authenticated user, never an input.
 * Authorization is done by the route middleware.
 */
final class StoreAdjustmentRequest extends FormRequest
{
    public const MAX_CORRECTIONS = 20;

    private const TIME_FORMAT = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $p = $this->isBatch() ? 'corrections.*.' : '';

        $rules = [
            'user_id' => ['required', 'integer', 'min:1', Rule::exists((string) config('time-clock.user_model'), $this->userKeyName())],
            'reason' => ['required', 'string', 'min:'.max(1, (int) config('time-clock.adjustment_reason_min_length', 5)), 'max:500'],
            $p.'action' => ['required', Rule::enum(AdjustmentAction::class)],
            $p.'type' => ["required_if:{$p}action,add", 'nullable', Rule::enum(PunchType::class)],
            $p.'occurred_at' => ["required_if:{$p}action,add,retime", 'nullable', 'date_format:'.self::TIME_FORMAT],
            $p.'punch_event_id' => ["required_if:{$p}action,retime,confirm", "prohibited_if:{$p}action,add", 'nullable', 'integer', 'min:1'],
            $p.'adjustment_id' => ["prohibited_unless:{$p}action,void", 'nullable', 'integer', 'min:1'],
        ];

        if ($this->isBatch()) {
            $rules['corrections'] = ['required', 'array', 'min:1', 'max:'.self::MAX_CORRECTIONS];
        }

        return $rules;
    }

    public function employeeId(): int
    {
        return (int) $this->validated('user_id');
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }

    /**
     * @return list<Correction>
     */
    public function corrections(): array
    {
        $items = $this->isBatch() ? $this->validated('corrections') : [$this->validated()];

        return array_values(array_map(fn (array $item) => new Correction(
            action: AdjustmentAction::from((string) $item['action']),
            punchEventId: isset($item['punch_event_id']) ? (int) $item['punch_event_id'] : null,
            adjustmentId: isset($item['adjustment_id']) ? (int) $item['adjustment_id'] : null,
            type: isset($item['type']) ? PunchType::from((string) $item['type']) : null,
            occurredAt: isset($item['occurred_at']) ? $this->toUtc((string) $item['occurred_at']) : null,
        ), $items));
    }

    private function isBatch(): bool
    {
        return $this->has('corrections');
    }

    private function toUtc(string $local): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!'.self::TIME_FORMAT, $local, (string) config('time-clock.timezone', 'UTC'))->utc();
    }

    private function userKeyName(): string
    {
        $model = (string) config('time-clock.user_model');

        return (new $model())->getKeyName();
    }
}
