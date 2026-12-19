<?php

declare(strict_types=1);

/*
 * ⭐ এক কোম্পানি + এক শাখা — যা তখন নেই (মালিক, ২০ ডিসেম্বর ২০২৬; [[App\Core\Support\Tenancy]])।
 *
 * ⓘ একটাই তালিকা — মেনু ([[MenuBuilder]]), দরজা (৪০৪, [[RefuseSwitchedOffScreens::refuses()]]) আর খোঁজা একই উত্তর পড়ে।
 *   দ্বিতীয় শাখা খুললেই সব নিজে ফেরে — কিছু মোছা হয় না।
 * ⓘ `routes` — রুটের নাম (Str::is ধাঁচ); `reports` — রুট => যে রিপোর্টগুলো (slug) শাখা নিয়েই।
 * ⓘ `opens_with_room` — নতুন শাখা খোলার দরজা; প্ল্যানে আরো শাখার জায়গা থাকলে খোলা থাকে (নাহলে দ্বিতীয় শাখা খোলাই যেত না)।
 * ⓘ `columns` — তালিকা আর রিপোর্টের যে কলামগুলো কেবল শাখার নাম বলে।
 */
return [
    'routes' => [
        // শাখার তালিকা আর ব্যবস্থাপনা
        'system_admin.branch.*',
        'system_admin.company.branch.store',
        'system_admin.module.branches',
        'system_admin.module.branches.*',
        'system_admin.branch-module',
        'system_admin.branch-module.*',
        // শাখা থেকে শাখায় মাল পাঠানো
        'inventory.transfer.*',
    ],

    'opens_with_room' => [
        'system_admin.branch.create',
        'system_admin.branch.store',
        'system_admin.company.branch.store',
    ],

    'reports' => [
        // শাখা পাশাপাশি, শাখার মধ্যে দেনা-পাওনা
        'accounts.report.show' => ['branches', 'branch-dues'],
        'sales.report.show' => ['branch-sales'],
        'credit_control.report.show' => ['exposure-by-branch'],
    ],

    'columns' => ['branch', 'branch_name', 'branch_id'],
];
