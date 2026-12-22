<?php

declare(strict_types=1);

/**
 * ⭐ প্রোডাকশন স্যুট — ফ্যাক্টরির উৎপাদন (মালিক, ২২ ডিসেম্বর ২০২৬; পরিকল্পনা: মালিকের-ফাইল/পরিকল্পনা-প্রোডাকশন-স্যুট-২২-ডিসেম্বর)।
 *
 * ধাপ ১: BOM আর উৎপাদন আদেশ — পরিকল্পিত → ছাড়া → কাঁচামাল দেওয়া → তৈরি মাল গ্রহণ → বন্ধ; চলতি কাজ (১১২২) আর
 * উৎপাদন খরচের পার্থক্য (৫১৫৫)। ⓘ মেনু আর পর্দা পরের ধাপে — তার আগে মডিউল মেনুতে কিছু দেখায় না।
 */
return [
    'code' => 'production',

    'name' => [
        'en' => 'Production',
        'bn' => 'উৎপাদন',
    ],

    'version' => '0.1.0',

    'nav' => ['section' => 'business', 'order' => 72],

    'depends_on' => ['master_data', 'accounts', 'inventory'],

    // ⓘ চাবিগুলো পর্দার সাথে আসবে (ধাপ ২) — যে চাবি কোথাও যাচাই হয় না সেটা ঘোষণা করা নয় ([[EveryRightWeHandOutStopsSomethingTest]])
    'permissions' => [],

    'menu' => [],

    'moves_money' => [],

    'doc_types' => [
        'PRD' => 'production::doc.order',
    ],
];
