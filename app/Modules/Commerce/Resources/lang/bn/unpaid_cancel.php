<?php

declare(strict_types=1);

// Gap 30 — a paid-ahead web order whose money never came is cancelled after the hours the shop set
return [
    'field' => 'টাকা না এলে কত ঘণ্টা পরে বাতিল',
    'hint' => 'কেবল আগাম টাকার অর্ডারে। খালি রাখলে বন্ধ। বড়জোর :max ঘণ্টা। গেটওয়েতে টাকা দেওয়া চলছে, কিছু টাকা এসেছে, বা অর্ডার আটকানো থাকলে বাতিল হয় না।',
    'reason' => ':hours ঘণ্টায় টাকা আসেনি — নিজে বাতিল',
    'sms' => 'আপনার অর্ডার :no (:shop) বাতিল হয়েছে, কারণ সময়মতো টাকা আসেনি। চাইলে আবার অর্ডার করুন।',
];
