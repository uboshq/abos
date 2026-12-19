<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Customers;

use App\Core\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ অতিথির চিহ্ন — জন্মদিন, প্রথমবার, VIP (পরিকল্পনা ৪৪; ১৯ ডিসেম্বর ২০২৬) — আজকের তালিকা আর গ্রাহকের পাতায়, যাতে রিসেপশন
 *   দরজাতেই জানে কাকে কী বলবে।
 *
 * - জন্মদিন: আজ থেকে সাত দিনের মধ্যে (২৯ ফেব্রুয়ারি অ-অধিবর্ষে ২৮-এ; [[YearlyDay]]-এর একই নিয়ম)।
 * - প্রথমবার: আগে কোনো শেষ-হওয়া বুকিং নেই।
 * - চিহ্ন: CRM-এ দেওয়া চালু চিহ্নগুলো (যেমন "VIP") — CRM না থাকলে কিছুই না। চিহ্নের নাম মালিক নিজে বানান।
 * ⛔ এক খোঁজে সবার — সারি-প্রতি খোঁজ নয়; প্রতিটা প্রশ্ন কোম্পানি ধরে।
 */
final class GuestFlags
{
    public const BIRTHDAY_DAYS = 7;

    /**
     * @param  list<int>  $customerIds
     * @return array<int, array{birthday: ?string, first: bool, marks: list<array{name: string, tone: ?string}>}>
     */
    public function for(array $customerIds, CarbonImmutable $today): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds))));
        if ($ids === []) {
            return [];
        }
        $company = (int) CompanyContext::id();

        $births = DB::table('customers')->where('company_id', $company)->whereIn('id', $ids)->whereNotNull('birth_date')->pluck('birth_date', 'id');
        $seen = DB::table('bw_appointments')->where('company_id', $company)->whereIn('customer_id', $ids)->where('state', 'completed')
            ->where('starts_at', '<', $today->startOfDay()->utc()->toDateTimeString())->distinct()->pluck('customer_id')->map(fn ($id) => (int) $id)->all();
        $marks = [];
        if (Schema::hasTable('crm_customer_marks') && \App\Modules\Beauty\Support\OtherModules::on('crm')) {
            foreach (DB::table('crm_customer_marks as cm')->join('crm_marks as m', 'm.id', '=', 'cm.mark_id')
                ->where('cm.company_id', $company)->where('m.company_id', $company)->where('m.is_active', true)->whereIn('cm.customer_id', $ids)
                ->orderBy('m.code')->get(['cm.customer_id', 'm.name_en', 'm.name_bn', 'm.tone']) as $r) {
                $marks[(int) $r->customer_id][] = ['name' => (string) (app()->getLocale() === 'bn' && filled($r->name_bn) ? $r->name_bn : $r->name_en), 'tone' => $r->tone];
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [
                'birthday' => isset($births[$id]) ? $this->soon(CarbonImmutable::parse((string) $births[$id]), $today) : null,
                'first' => ! in_array($id, $seen, true),
                'marks' => $marks[$id] ?? [],
            ];
        }

        return $out;
    }

    /** এ বছরের জন্মদিন আজ থেকে সাত দিনের মধ্যে হলে সেই দিন (Y-m-d), নইলে null */
    private function soon(CarbonImmutable $born, CarbonImmutable $today): ?string
    {
        foreach ([$today->year, $today->year + 1] as $year) {
            $day = (int) $born->day;
            if ((int) $born->month === 2 && $day === 29 && ! CarbonImmutable::create($year, 1, 1)->isLeapYear()) {
                $day = 28;
            }
            $on = CarbonImmutable::create($year, (int) $born->month, $day)->startOfDay();
            $gap = (int) $today->startOfDay()->diffInDays($on, false);
            if ($gap >= 0 && $gap <= self::BIRTHDAY_DAYS) {
                return $on->toDateString();
            }
        }

        return null;
    }
}
