<?php

namespace Sd\TimeClock\Domain\Exceptions;

use DomainException;

/**
 * Base class for punches refused by the shift rules.
 */
abstract class PunchRejected extends DomainException
{
}
