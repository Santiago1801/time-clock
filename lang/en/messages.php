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

        // Corrections.
        'incomplete_correction' => 'The correction is missing required fields for its action.',
        'punch_not_found' => 'That punch does not exist for this employee.',
        'adjustment_not_found' => 'That added punch does not exist for this employee.',
        'already_voided' => 'That punch is already voided.',
        'punch_voided' => 'A voided punch cannot be corrected.',
        'not_flagged' => 'That punch is not flagged for review.',
        'invalid_timeline' => 'The correction would leave an invalid sequence (two ins in a row or an out without an in).',
        'future_time' => 'The time cannot be in the future.',
        'too_old' => 'Punches older than :days days cannot be corrected.',
        'reason_too_short' => 'The reason must have at least :min characters.',
        'self_adjustment' => 'Admins cannot correct their own punches.',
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
        'adjusted' => 'Adjusted',
        'adjustment_notes' => 'Adjustment notes',
        'yes' => 'Yes',
        'no' => 'No',
        'actions' => [
            'add' => 'Add',
            'void' => 'Void',
            'retime' => 'Retime',
            'confirm' => 'Confirm',
        ],
    ],

];
