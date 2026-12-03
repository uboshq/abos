<?php

declare(strict_types=1);

// POS pack engine — line field checks ([[PackEngine::refusals()]])
return [
    'missing' => '":field" for ":product" is missing — the bill cannot be taken without it.',
    'bad_number' => 'Write ":field" for ":product" as a number (for example 10 or 7 × 3.25).',
    'bad_choice' => 'Pick ":field" for ":product" from the list: :choices.',
    'bad_date' => '":field" for ":product" is not a valid date — write day-month-year.',
    'bad_text' => '":field" for ":product" is too long.',
];
