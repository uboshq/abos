<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\LeadIntake;
use App\Models\User;
use App\Modules\Sales\Models\Lead;

/**
 * ⭐ বাইরের পথের লিড — Sales-এর একই LeadService দিয়ে ([[LeadIntake]], CRM তৃতীয় ফাঁক ২০)।
 *
 * ⓘ `system: true` — শাখা দেওয়া থাকে, কর্মীর নাগালের প্রশ্ন নেই, রেকর্ড-নিয়মও নয় (ওয়েব-ফর্মের মতো)।
 * ⓘ উৎস `referral` — পার্টনার এনেছেন; কোন পার্টনার, তা রেজিস্ট্রেশনের সারিতে লেখা থাকে (lead_id)।
 */
final class SalesLeadIntake implements LeadIntake
{
    public function __construct(private readonly LeadService $leads) {}

    public function open(array $data, int $branchId, int $authorUserId): ?int
    {
        $author = User::query()->findOrFail($authorUserId);

        $lead = $this->leads->create(array_filter([
            'name' => $data['name'],
            'contact_person' => $data['contact_person'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'expected_value' => $data['expected_value'] ?? null,
            'notes' => $data['notes'] ?? null,
            'source' => 'referral',
            /* ⓘ মালিক নাম ধরে — পার্টনারের দেখভালকারী; বণ্টনের নিয়ম এই লিড অন্য হাতে দেয় না */
            'owner_user_id' => $authorUserId,
            'branch_id' => $branchId,
        ], fn ($v) => $v !== null && $v !== ''), $author, system: true);

        return (int) $lead->id;
    }

    public function openLeadWithPhone(string $digits): ?int
    {
        if (strlen($digits) < 6) {
            return null;
        }

        $hit = Lead::query()->withoutGlobalScope('user-branch')
            ->whereNotIn('status', [Lead::LOST, Lead::CONVERTED])
            ->where('phone', 'like', '%'.substr($digits, -4).'%')
            ->limit(500)
            ->get(['id', 'phone'])
            ->first(fn (Lead $l) => $this->same((string) $l->phone, $digits));

        return $hit !== null ? (int) $hit->id : null;
    }

    /** শেষের ১০ অঙ্ক মেলানো — +৮৮০ আর ০ দিয়ে লেখা একই নম্বর */
    private function same(string $phone, string $digits): bool
    {
        $a = preg_replace('/\D/', '', $phone) ?? '';

        return $a !== '' && substr($a, -10) === substr($digits, -10);
    }
}
