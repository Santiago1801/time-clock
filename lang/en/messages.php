<?php

return [

    // Punch errors, keyed by the stable `code` of the JSON response.
    'errors' => [
        'device_not_enrolled' => 'This device is not enrolled for the time clock.',
        'too_many_attempts' => 'Too many attempts. Try again later.',
        'invalid_credentials' => 'Invalid employee code or PIN.',
        'already_clocked_in' => 'The employee is already clocked in.',
        'not_clocked_in' => 'The employee is not clocked in.',
        'punch_rejected' => 'The punch was rejected.',
    ],

    'validation' => [
        'pin_format' => 'The PIN must be :min to :max digits.',
        'report_range' => 'The range cannot exceed :days days.',
    ],

    // XLSX export.
    'export' => [
        'employee' => 'Employee',
        'code' => 'Code',
        'date' => 'Date',
        'in' => 'In',
        'out' => 'Out',
        'hours' => 'Hours',
        'needs_review' => 'Needs review',
        'yes' => 'Yes',
        'no' => 'No',
    ],

];
