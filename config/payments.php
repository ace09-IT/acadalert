<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tuition installment periods
    |--------------------------------------------------------------------------
    |
    | These are PAYMENT milestones only. They deliberately do not touch the
    | academic calendar (Prelim / Midterm / Finals), which remains the source
    | of truth for grades and attendance.
    |
    */
    'installment_periods' => ['Prelim', 'Midterm', 'Semi-Final', 'Finals'],

    /*
    |--------------------------------------------------------------------------
    | Default amount weights
    |--------------------------------------------------------------------------
    |
    | A payment schedule row may override these weights per school year and
    | semester. The migration/backfill uses the schedule when present.
    |
    */
    'installment_weights' => [25, 25, 25, 25],

    /*
    |--------------------------------------------------------------------------
    | Legacy due-date spacing
    |--------------------------------------------------------------------------
    |
    | When a legacy payment has no explicit installment schedule, the first
    | open installment is anchored to the parent payment's due date and the
    | other installments are spaced by this many days. This preserves the
    | existing due-date / days-overdue evidence exactly.
    |
    */
    'due_interval_days' => 30,
];