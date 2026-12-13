<?php

declare(strict_types=1);

// ⭐ কার্ড ও MFS-এর settlement কাগজ (CST) — মালিকের বিকল্প খ, 13 Dec 2026 ([[CardSettlements]])
return [
    'doc' => 'settlement কাগজ',
    'approval' => 'কার্ড ও MFS-এর settlement (clearing থেকে ব্যাংকে)',
    'method' => 'পদ্ধতি',
    'lands_in' => 'টাকা যে খাতে নামবে',
    'bank_date' => 'ব্যাংকের তারিখ',
    'bank_reference' => 'ব্যাংকের রেফারেন্স',
    'gross' => 'মোট',
    'fee' => 'ব্যাংকের কাটা ফি',
    'net' => 'ব্যাংকে আসা নিট',
    'asked_by' => 'তুলেছেন',
    'col_receipt' => 'রসিদ',
    'col_date' => 'বিক্রির তারিখ',
    'col_reference' => 'স্লিপের কোড',
    'col_cashier' => 'ক্যাশিয়ার',
    'col_amount' => 'টাকা',
    'not_a_clearing_method' => 'এই পদ্ধতির টাকা clearing-এ বসে না — কেবল কার্ড বা MFS, যার খাত বলা আছে।',
    'lines' => 'এক কাগজে 1টা থেকে :maxটা রসিদ।',
    'bad_fee' => 'ফি শূন্য বা তার বেশি একটা সংখ্যা হতে হবে।',
    'fee_eats_all' => 'ফি মোট টাকার সমান বা বেশি — ব্যাংকে কিছুই আসছে না।',
    'receipt_not_waiting' => ':countটা রসিদ এই পদ্ধতির clearing-এ অপেক্ষায় নেই — অন্য কাগজে উঠেছে, বা অন্য পদ্ধতির।',
    'bank_date_before_sale' => 'ব্যাংকের তারিখ বিক্রির তারিখের আগে হতে পারে না।',
    'bank_date_in_future' => 'ব্যাংকের তারিখ আজকের পরে হতে পারে না।',
    'bad_date' => 'ব্যাংকের তারিখটা পড়া গেল না।',
    'approval_word' => ':no — :method, :nটা রসিদ, ব্যাংকে নিট :net',
    'narration' => ':no — কার্ড বা MFS-এর টাকা clearing থেকে ব্যাংকে',
];
