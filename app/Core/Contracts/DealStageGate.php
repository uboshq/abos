<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ ডিলের ধাপের শর্ত আর ধাপ বদলের খাতা (CRM দ্বিতীয় ফাঁক ১, ২০ ডিসেম্বর ২০২৬ — SF Path / Zoho Blueprint / HubSpot-এর ধাপের জরুরি ঘর)।
 *
 * ⚠️ সুযোগ বিক্রয়ের জিনিস, আর বিক্রয় CRM-কে চেনে না — তাই মাঝে এই চুক্তি, [[CreditHolds]]-এর ছাঁচে।
 * CRM বাস্তবায়ন দেয় (`module.php`-র `bindings`); CRM বন্ধ থাকলে কোরের [[NoDealStageGate]] — কোনো শর্ত নেই, খাতা নেই।
 */
interface DealStageGate
{
    /**
     * এই ধাপে যেতে যে ঘরগুলো ফাঁকা — ঘর => বার্তা; সব ঠিক থাকলে খালি।
     *
     * @param  array<string, mixed>  $values  সুযোগের লেখা হতে যাওয়া মান (title, customer_id, lead_id, salesperson_user_id, expected_close_date, competitor, remarks, lost_reason, lines)
     * @return array<string, string>
     */
    public function refusals(int $stageId, array $values): array;

    /** ধাপ বদল হল (নতুন সুযোগে $fromStageId = null) — লেনদেনের ভিতরে ডাকা হয়। */
    public function moved(int $opportunityId, ?int $fromStageId, int $toStageId, int $userId): void;
}
