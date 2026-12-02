<?php

namespace Sd\TimeClock\Domain;

enum PunchStatus: string
{
    case Ok = 'ok';
    case NeedsReview = 'needs_review';
}
