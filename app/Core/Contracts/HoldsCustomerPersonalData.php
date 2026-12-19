<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ গ্রাহকের তথ্যের অনুরোধে মডিউলের ভাগ — "কী রাখি" ফাইলে আর "মুছে দিন"-এ (পরিকল্পনা ৪৩; ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ অনুরোধের খাতা CRM-এর ([[PersonalData]]), কিন্তু অ্যালার্জি, রঙের ফর্মুলা বা ছবি অন্য মডিউলের। কোর কোনো মডিউলের নাম
 *   জানে না, তাই প্রতিটা মডিউল `module.php` → `personal_data` তালিকায় নিজের ধারক ঘোষণা করে ([[ContributesToAProfile]]-এর ছাঁচ)।
 * ⛔ কেবল দেওয়া কোম্পানির সারি; মোছা ডাকার লেনদেনের ভেতরে চলে, তাই ভাঙলে CRM-এর মোছাও ফেরে।
 * ⛔ খাতার সংখ্যা (বিল, ভাউচার, আগাম-দায়) মোছা নয় — আইনে রাখতে হয়; কেবল মানুষটার কথা, ছবি, নোট।
 */
interface HoldsCustomerPersonalData
{
    /** ফাইলে এই ভাগের নাম, যেমন `beauty` */
    public function section(): string;

    /**
     * @return array<string, list<array<string, mixed>>> নাম => সারি
     */
    public function export(int $companyId, int $customerId): array;

    /**
     * @return array<string, int> নাম => কয়টা সারিতে মুছল
     */
    public function erase(int $companyId, int $customerId): array;
}
