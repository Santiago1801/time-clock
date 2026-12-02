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

];
