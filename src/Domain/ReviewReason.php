<?php

namespace Sd\TimeClock\Domain;

/**
 * Why a shift is flagged for review.
 */
enum ReviewReason: string
{
    /** Still open after `open_shift_review_hours`. */
    case OpenTooLong = 'open_too_long';

    /** Contains a punch stored as `needs_review` that was not confirmed. */
    case FlaggedPunch = 'flagged_punch';

    /** An `in` followed by another `in`: its `out` is missing. */
    case UnmatchedIn = 'unmatched_in';
}
