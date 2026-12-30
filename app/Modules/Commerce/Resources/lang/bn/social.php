<?php

declare(strict_types=1);

// ⭐ D6গ — Facebook/Instagram/TikTok ([[SocialEvents]])
return [
    'title' => 'Facebook, Instagram আর TikTok',
    'look_only' => 'এই ঘরগুলো বদলাতে দোকান চালানোর অধিকার লাগে; আপনি কেবল দেখতে পারেন।',
    'note' => 'পণ্যের তালিকা ওরা নেয় উপরের ফিডের ঠিকানা থেকে। এখানে পিক্সেল আইডি আর সার্ভারের চাবি দিলে প্রতিটা ওয়েব অর্ডারের খবর সার্ভার থেকে ওদের কাছে যায় — কোন বিজ্ঞাপন অর্ডার আনল ওরা জানে। ক্রেতার ফোন যায় কেবল গোপন-ছাপ (hash) করে; নাম বা ঠিকানা যায় না।',
    'kind' => [
        'meta' => 'Meta (Facebook + Instagram)',
        'tiktok' => 'TikTok',
        // Gap 85
        'ga4' => 'Google Analytics 4',
    ],
    'pixel_id' => 'পিক্সেল আইডি',
    // Gap 85: GA4, server to server, only after the buyer says yes to ad measurement
    'ga4_id' => 'মেজারমেন্ট আইডি (G-...)',
    'ga4_secret' => 'মেজারমেন্ট প্রোটোকলের গোপন চাবি (API secret)',
    'token' => 'সার্ভারের চাবি (Access token)',
    'token_kept' => 'ফাঁকা রাখলে আগের চাবিই থাকে।',
    'test_code' => 'পরীক্ষার কোড (ঐচ্ছিক)',
    'active' => 'চালু',
    'save' => 'রাখুন',
    'saved' => 'সংযোগ রাখা হলো।',
    'last_sent' => 'শেষ পাঠানো',
    'source' => [
        'facebook' => 'Facebook থেকে',
        'instagram' => 'Instagram থেকে',
        'tiktok' => 'TikTok থেকে',
        'google' => 'Google থেকে',
        'other' => 'অন্য লিংক থেকে',
    ],
];
