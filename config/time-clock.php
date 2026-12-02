<?php

return [

    /*
    | Timezone used to present punches and shifts. Punches are always stored
    | in UTC; this only affects how they are displayed and grouped.
    */
    'timezone' => env('TIME_CLOCK_TIMEZONE', config('app.timezone', 'UTC')),

    /*
    | Eloquent model of the employees who punch.
    */
    'user_model' => env('TIME_CLOCK_USER_MODEL', 'App\\User'),

    /*
    | An open shift (an `in` without its `out`) older than this many hours is
    | flagged for review.
    */
    'open_shift_review_hours' => (int) env('TIME_CLOCK_OPEN_SHIFT_REVIEW_HOURS', 16),

    /*
    | HTTP routes. Every route gets `middleware`; admin routes also get
    | `auth` and `can:{admin_ability}`. The punch route never depends on the
    | logged-in user.
    */
    'route_prefix' => env('TIME_CLOCK_ROUTE_PREFIX', 'time-clock'),

    'middleware' => ['web'],

    /*
    | Gate ability required by admin routes. If the app does not define it,
    | the package defines it as "deny everyone".
    */
    'admin_ability' => env('TIME_CLOCK_ADMIN_ABILITY', 'time-clock.admin'),

    /*
    | Device enrollment cookie (httpOnly, SameSite=Lax; encrypted by the
    | `web` group's EncryptCookies). Lifetime in minutes, default 5 years.
    */
    'device_cookie' => env('TIME_CLOCK_DEVICE_COOKIE', 'time_clock_device'),

    'device_cookie_minutes' => (int) env('TIME_CLOCK_DEVICE_COOKIE_MINUTES', 60 * 24 * 365 * 5),

    /*
    | Employee PIN: digits only, within this length range.
    */
    'pin_min_length' => (int) env('TIME_CLOCK_PIN_MIN_LENGTH', 4),

    'pin_max_length' => (int) env('TIME_CLOCK_PIN_MAX_LENGTH', 8),

    /*
    | Per-employee lockout: after this many consecutive wrong PINs the
    | employee is locked for `lockout_minutes`.
    */
    'max_failed_attempts' => (int) env('TIME_CLOCK_MAX_FAILED_ATTEMPTS', 5),

    'lockout_minutes' => (int) env('TIME_CLOCK_LOCKOUT_MINUTES', 15),

    /*
    | Per-device limit of failed punch attempts per minute.
    */
    'device_max_attempts_per_minute' => (int) env('TIME_CLOCK_DEVICE_MAX_ATTEMPTS_PER_MINUTE', 10),

    /*
    | Longest report / export range, in days (inclusive).
    */
    'report_max_days' => (int) env('TIME_CLOCK_REPORT_MAX_DAYS', 93),

    /*
    | Audited corrections. Times (and the punch being voided or retimed)
    | cannot be older than this many days, nor in the future.
    */
    'adjustment_max_age_days' => (int) env('TIME_CLOCK_ADJUSTMENT_MAX_AGE_DAYS', 62),

    'adjustment_reason_min_length' => (int) env('TIME_CLOCK_ADJUSTMENT_REASON_MIN_LENGTH', 5),

    /*
    | Anti-fraud: by default an admin cannot correct their own punches.
    */
    'allow_self_adjustment' => (bool) env('TIME_CLOCK_ALLOW_SELF_ADJUSTMENT', false),

];
