<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| ফোনের অ্যাপের সংস্করণ — GET /api/v1/app/version
|--------------------------------------------------------------------------
|
| ⓘ চুক্তি: docs/Contract — মোবাইল সিঙ্ক প্রোটোকল.md §৬।
|
| ⛔ কোডে কোনো ডিফল্ট নেই, ইচ্ছা করে। একটা আন্দাজি URL বা versionCode
| মাঠের প্রতিটা ফোনকে ভুল ফাইলে পাঠাত, কিংবা দেয়াল তুলে দিত। কিছু না
| বসানো থাকলে দরজাটা 503 দেয়, আর চুক্তির নিয়ম ক অনুযায়ী ফোন তখন কিছুই
| করে না — নোটিশও নয়, দেয়ালও নয়।
|
| ⓘ মান বসে প্রতিটা সার্ভারের .env-এ, রিলিজের সময়
| (docs/মোবাইল অ্যাপ রিলিজ করার নিয়ম.md)।
*/

return [
    'android' => [
        'version_code' => env('ANDROID_VERSION_CODE'),
        'version_name' => env('ANDROID_VERSION_NAME'),
        'url' => env('ANDROID_APK_URL'),
        'apk_sha256' => env('ANDROID_APK_SHA256'),
        'size_bytes' => env('ANDROID_APK_SIZE_BYTES'),
        'minimum_code' => env('ANDROID_MINIMUM_CODE'),
        // ⭐ ফোনের আঙুলের ছাপ (Android passkey): APK-র সইয়ের সনদের SHA-256, base64url (= padding ছাড়া), কমা দিয়ে একাধিক।
        //    passkey-র clientDataJSON-এ origin আসে `android:apk-key-hash:<এই মান>`; ফাঁকা হলে ফোনের কোনো চাবি মেলে না।
        //    ⓘ একই ছাপ public/.well-known/assetlinks.json-এ (হেক্স রূপে) — দুটো একসাথে বদলায়।
        //    ⓘ মানটা গোপন নয় (যেকোনো APK থেকে পড়া যায়): live-এর APK 0.4.65-এর সনদ "CN=ABOS Mobile, OU=ABOS, O=ADI",
        //    SHA-256 25:2D:D4:…:16:13:1A, ৯ ডিসেম্বর ২০২৬ পড়া (কেবল পড়া)। সই-চাবি বদলালে দুই জায়গাতেই বদলাতে হবে।
        'apk_key_hashes' => env('ANDROID_APK_KEY_HASHES', 'JS3U93ExL8Py6ec3SNK3Loxxzo7tq2sqPMrANPwWExo'),
        'note' => [
            'bn' => env('ANDROID_NOTE_BN'),
            'en' => env('ANDROID_NOTE_EN'),
        ],
    ],

    /*
    | ⭐ Managio অ্যাপ — একই কোডের দ্বিতীয় রূপ (applicationId com.ubosbd.managio; মালিক, ২০ ডিসেম্বর ২০২৬; fe/app-all)।
    | ⓘ ফোন `X-App-Flavor: managio` (বা `?flavor=managio`) পাঠায়; তখন এই মানগুলো পড়া হয়, ABOS-এর নয় — দুই অ্যাপের ফাইল,
    |   versionCode আর সর্বনিম্ন বিল্ড আলাদা। ⛔ এখানেও কোনো ডিফল্ট নেই; না বসানো থাকলে Managio-র দরজা 503, ABOS-এরটা আগের মতো।
    | ⓘ সই-চাবি একই (abos-release.jks), তাই আঙুলের ছাপের মান (`apk_key_hashes`) দুই অ্যাপে এক — ABOS-এর সারি থেকেই পড়া হয়।
    */
    'android_managio' => [
        'version_code' => env('MANAGIO_ANDROID_VERSION_CODE'),
        'version_name' => env('MANAGIO_ANDROID_VERSION_NAME'),
        'url' => env('MANAGIO_ANDROID_APK_URL'),
        'apk_sha256' => env('MANAGIO_ANDROID_APK_SHA256'),
        'size_bytes' => env('MANAGIO_ANDROID_APK_SIZE_BYTES'),
        'minimum_code' => env('MANAGIO_ANDROID_MINIMUM_CODE'),
        'note' => [
            'bn' => env('MANAGIO_ANDROID_NOTE_BN'),
            'en' => env('MANAGIO_ANDROID_NOTE_EN'),
        ],
    ],
];
