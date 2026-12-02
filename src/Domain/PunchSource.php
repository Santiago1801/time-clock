<?php

namespace Sd\TimeClock\Domain;

enum PunchSource: string
{
    /** Recorded at the kiosk (a `punch_events` row). */
    case Original = 'original';

    /** Created by an `add` adjustment. */
    case Added = 'added';
}
