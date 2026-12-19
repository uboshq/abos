<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ ফোন নম্বর থেকে গ্রাহক — গোটা কোম্পানিতে একটাই প্রোফাইল খোঁজা বা তৈরি (বিউটির নিয়ম: এক কোম্পানিতে একজন গ্রাহক)।
 *
 * ⓘ বাস্তবায়ন CRM-এর (Beauty bindings-এ বাঁধা); রিসেপশন, অনলাইন বুকিং, ওয়াক-ইন আর API — সবাই এটা ডাকে।
 * ⛔ বিক্রয়/ডিপোর "প্রতি শাখায় আলাদা গ্রাহক" পথ এটা ছোঁয় না।
 */
interface CustomerByPhone
{
    /** ফোন এক রূপে এনে কোম্পানিতে খোঁজে; না পেলে নাম দিয়ে তৈরি করে (home_branch = এই শাখা)। গ্রাহকের id। */
    public function forPhone(int $companyId, string $phone, ?string $name, int $branchId): int;
}
