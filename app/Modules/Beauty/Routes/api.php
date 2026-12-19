<?php

declare(strict_types=1);

/*
 * বিউটির ফোন/API রুট — ভাগের ফাইল জোড়া (web.php-র ছাঁচ): যার ফাইল সে-ই লেখে, এখানে কেবল জোড়া।
 * ⓘ CRM: api-customer.php (গ্রাহক-পাতা)। Digital-এর API v1 নিজের ভাগের ফাইলে (যেমন api-digital.php) এলে এই তালিকায় যোগ।
 */
foreach (['api-customer.php', 'api-digital.php', 'api-pms.php'] as $part) {
    if (is_file(__DIR__.'/'.$part)) {
        require __DIR__.'/'.$part;
    }
}
