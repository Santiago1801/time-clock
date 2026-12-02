<?php

namespace Sd\TimeClock\Application\Exceptions;

use RuntimeException;

/**
 * Base class for kiosk punches refused before the shift rules are evaluated.
 * Messages are deliberately generic: they must not reveal which check failed
 * beyond what the caller needs (no user enumeration).
 */
abstract class PunchDenied extends RuntimeException
{
}
