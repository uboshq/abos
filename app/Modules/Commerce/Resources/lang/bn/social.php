<?php

declare(strict_types=1);

// ⭐ D6গ — Facebook/Instagram/TikTok ([[SocialEvents]])
return [
    'title' => 'Facebook, Instagram আর TikTok',
    'note' => 'পণ্যের তালিকা ওরা নেয় উপরের ফিডের ঠিকানা থেকে। এখানে পিক্সেল আইডি আর সার্ভারের চাবি দিলে প্রতিটা ওয়েব অর্ডারের খবর সার্ভার থেকে ওদের কাছে যায় — কোন বিজ্ঞাপন অর্ডার আনল ওরা জানে। ক্রেতার ফোন যায় কেবল গোপন-ছাপ (hash) করে; নাম বা ঠিকানা যায় না।',
    'kind' => [
        'meta' => 'Meta (Facebook + Instagram)',
        'tiktok' => 'TikTok',
    ],
    'pixel_id' => 'পিক্সেল আইডি',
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
