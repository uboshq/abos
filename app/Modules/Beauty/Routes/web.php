<?php

declare(strict_types=1);

/*
 * বিউটির রুট — ModuleServiceProvider নিবন্ধন করে, নামের উপসর্গ "beauty." নিজে বসে।
 * ⓘ ভাগের ফাইল: সামনের ডেস্ক (abos-64), ফ্র্যাঞ্চাইজ/কমিশন/রোস্টার (Service Mgt) — যার ফাইল সে-ই লেখে, এখানে কেবল জোড়া।
 * ⓘ বাকি পর্দা module.php-তে `planned` — রুট এলে `planned` উঠবে ([[ModuleMenuTest]])।
 */
foreach (['front-desk.php', 'franchise.php', 'customer.php', 'digital.php', 'calendar.php', 'masters.php', 'prepaid.php', 'retention.php', 'report.php', 'shop-floor.php', 'corporate.php', 'plans.php', 'pms.php'] as $part) {
    if (is_file(__DIR__.'/'.$part)) {
        require __DIR__.'/'.$part;
    }
}
