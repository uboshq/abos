<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ বাইরের পথ থেকে লিড খোলা — CRM-এর পার্টনার পোর্টাল (তৃতীয় ফাঁক ২০) Sales-এর মডেলে হাত না দিয়ে।
 *
 * ⓘ বিক্রয় চালু থাকলে Sales-এর LeadService (ইঞ্জিন একটাই, বণ্টনের নিয়মও সেখানেই); বন্ধ থাকলে [[NoLeadIntake]]: লিড নেই।
 * ⓘ কোম্পানির রেকর্ড-নিয়ম এখানে খাটে না — বাইরের লিড, ওয়েব-ফর্মের মতো ([[RecordRules]])।
 */
interface LeadIntake
{
    /**
     * এই কোম্পানিতে (CompanyContext) নতুন লিড; ফেরত লিডের id, বিক্রয় বন্ধ থাকলে null।
     *
     * @param  array{name: string, contact_person?: ?string, phone?: ?string, email?: ?string, expected_value?: ?string, notes?: ?string}  $data
     */
    public function open(array $data, int $branchId, int $authorUserId): ?int;

    /** একই ফোনের (কেবল অঙ্ক মিলিয়ে) খোলা লিড — সব শাখা ধরে, কেননা একজন ক্রেতা দুই পার্টনারের হতে পারে না; নেই তো null */
    public function openLeadWithPhone(string $digits): ?int;
}
