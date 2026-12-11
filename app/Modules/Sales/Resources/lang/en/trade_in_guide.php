<?php

declare(strict_types=1);

// Price guide for old phones (12 December 2026, NEXUS rule)
return [
    'bad_model' => 'The model was not found, or it is not a new phone kept by IMEI.',
    'bad_grade' => 'The grade was not found (A, B, C or D).',
    'bad_price' => 'Write the price as a plain number above zero (for example 15000 or 15000.50).',
    'empty' => 'The file has no rows.',
    'too_many' => 'Up to :max rows at a time. Split the file.',
    'twice' => 'This model and grade is also on row :line.',
    'bad_row' => 'Row :line (:code, :grade): :why',
];
