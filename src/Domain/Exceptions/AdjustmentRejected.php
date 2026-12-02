<?php

namespace Sd\TimeClock\Domain\Exceptions;

use DomainException;

/**
 * A correction refused by the adjustment rules. `errorCode` is stable and
 * maps to a translated message.
 */
final class AdjustmentRejected extends DomainException
{
    public const INCOMPLETE = 'incomplete_correction';

    public const PUNCH_NOT_FOUND = 'punch_not_found';

    public const ADJUSTMENT_NOT_FOUND = 'adjustment_not_found';

    public const ALREADY_VOIDED = 'already_voided';

    public const PUNCH_VOIDED = 'punch_voided';

    public const NOT_FLAGGED = 'not_flagged';

    public const INVALID_TIMELINE = 'invalid_timeline';

    public const FUTURE_TIME = 'future_time';

    public const TOO_OLD = 'too_old';

    public const REASON_TOO_SHORT = 'reason_too_short';

    public const SELF_ADJUSTMENT = 'self_adjustment';

    private const MESSAGES = [
        self::INCOMPLETE => 'The correction is missing required fields for its action.',
        self::PUNCH_NOT_FOUND => 'The punch does not exist for this employee.',
        self::ADJUSTMENT_NOT_FOUND => 'The added punch does not exist for this employee.',
        self::ALREADY_VOIDED => 'The punch is already voided.',
        self::PUNCH_VOIDED => 'A voided punch cannot be corrected.',
        self::NOT_FLAGGED => 'The punch is not flagged for review.',
        self::INVALID_TIMELINE => 'The correction would leave an invalid sequence of punches.',
        self::FUTURE_TIME => 'The time cannot be in the future.',
        self::TOO_OLD => 'The punch is too old to be corrected.',
        self::REASON_TOO_SHORT => 'The reason is too short.',
        self::SELF_ADJUSTMENT => 'Admins cannot correct their own punches.',
    ];

    /**
     * @param  array<string, scalar>  $context  replacements for the translated message
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly array $context = [],
    ) {
        parent::__construct(self::MESSAGES[$errorCode] ?? 'The correction was rejected.');
    }
}
