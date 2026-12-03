<?php

declare(strict_types=1);

use App\Modules\Pos\Models\BusinessKind;

$soon = fn (string $page): array => [
    'label' => 'pos::menu.'.$page,
    'icon' => 'list',
    'route' => 'pos.soon',
    'route_params' => ['page' => $page],
    'permission' => 'pos.view',
];

/*
 * ⭐ POS কাউন্টার ও শিল্প-প্যাক (মালিক, ৪ ডিসেম্বর ২০২৬: "আমরা একটা ফজ মডিউল করব … সব ফজ একই টাইপের হবে … ক্যাটাগরিটা আলাদা করে
 * ওপেন হবে"; পরিকল্পনা E:\ABOS\মালিকের-ফাইল\ABOS — POS কাউন্টার ও শিল্প-প্যাক · হালনাগাদ পরিকল্পনা)।
 *
 * একটা কাউন্টার ইঞ্জিন; প্রতিটা ব্যবসার চাহিদা "প্যাক" — ধরন আর তার ঘর সারিতে, কোম্পানি › শাখা › কাউন্টার স্তরে চালু।
 * ⓘ খাতা রাখে না: বিক্রি বিক্রয়ে, মাল মজুদে, টাকা হিসাবে — আজকের মতোই। এই ধাপ (১) কেবল প্যাক ইঞ্জিন; পর্দা আসবে নমুনায় মালিকের "ok"-এর পর।
 */
return [
    'code' => 'pos',

    'name' => [
        'en' => 'POS counter',
        'bn' => 'POS কাউন্টার',
    ],

    'version' => '0.1.0',

    'depends_on' => ['master_data', 'accounts', 'inventory', 'sales'],

    // ⓘ বিক্রয়ের ভাগে, রেস্টুরেন্টের (৬০) আগে — POS আর রেস্টুরেন্ট একই কাউন্টার ইঞ্জিন ভাগ করে
    'nav' => ['section' => 'business', 'order' => 58],

    // ⓘ সেটিং বদলের অনুমতি আসবে সেটিং-এর পর্দার সাথে — যে অনুমতি কোথাও যাচাই হয় না তা ঘোষণা নয়
    'permissions' => [
        'pos.view',
    ],

    // ⓘ আপাতত "শীঘ্রই আসছে" — পরিকল্পনার ধাপ অনুযায়ী; আসল পর্দা এলে সারিটা সেখানে যায়
    'menu' => [
        'transactions' => [$soon('counter'), $soon('shift')],
        'settings' => [$soon('kinds'), $soon('settings')],
    ],

    // ব্যবসার ধরনের নাম দুবার নয় (বীজের ১০৪টা আর কোম্পানির নিজের যোগ করা ধরন একসাথে)
    'duplicates' => [
        ['model' => BusinessKind::class, 'name' => ['name_en', 'name_bn']],
    ],
];
