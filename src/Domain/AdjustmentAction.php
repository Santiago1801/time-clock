<?php

namespace Sd\TimeClock\Domain;

/**
 * What an admin correction does to the effective timeline.
 */
enum AdjustmentAction: string
{
    /** A punch that was never recorded. */
    case Add = 'add';

    /** Ignore an original punch (or an added one, through its adjustment). */
    case Void = 'void';

    /** Change the effective time of an original punch. */
    case Retime = 'retime';

    /** Reviewed a punch stored as `needs_review`; clears the flag. */
    case Confirm = 'confirm';
}
