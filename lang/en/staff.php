<?php

return [
    'limit_reached' => 'Your plan allows at most :limit active staff members. Upgrade your plan for more.',
    'staff' => 'Staff member',
    'staff_plural' => 'Staff',
    'sections' => [
        'working_hours' => 'Working hours',
        'time_offs' => 'Time off',
    ],
    'fields' => [
        'name' => 'Name',
        'is_active' => 'Active',
        'sort' => 'Order',
        'weekday' => 'Day',
        'starts_at' => 'Start',
        'ends_at' => 'End',
        'ranges' => 'Working hours',
        'off_from' => 'From',
        'off_until' => 'Until',
        'reason' => 'Note',
    ],
    'actions' => [
        'add_range' => 'Add hours',
    ],
    'validation' => [
        'end_after_start' => 'The end time must be after the start time.',
    ],
    'weekdays' => [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
    ],
];
