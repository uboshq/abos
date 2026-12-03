<?php

declare(strict_types=1);

// ⭐ POS-এর প্যাক ইঞ্জিন — বিলের সারির ঘরের যাচাই ([[PackEngine::refusals()]])
return [
    'missing' => '":product"-এর ":field" দেওয়া হয়নি — এটা না দিলে বিল নেওয়া যাবে না।',
    'bad_number' => '":product"-এর ":field" সংখ্যায় লিখুন (যেমন 10 বা 7 × 3.25)।',
    'bad_choice' => '":product"-এর ":field" তালিকা থেকে বাছুন: :choices।',
    'bad_date' => '":product"-এর ":field" তারিখ ঠিক নেই — দিন-মাস-বছর লিখুন।',
    'bad_text' => '":product"-এর ":field" অনেক লম্বা।',
];
