<?php

namespace Sd\TimeClock\Domain;

enum PunchType: string
{
    case In = 'in';
    case Out = 'out';
}
