<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Booking;

use App\Core\Engines\Schedule\Contracts\WorkingTimeSource;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\Professional;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\BranchClosure;
use App\Modules\Beauty\Models\Shift;

/**
 * ⭐ বিউটির টেবিলে সময়সূচি ইঞ্জিনের দরজা ([[WorkingTimeSource]])।
 *
 * ⓘ শাখার সময় `bw_branch_profiles.opens` = {"0":[["10:00","20:00"]], … "6":[…]} (০ = রবিবার), শাখার টাইমজোনে; ছুটির দিনে খালি।
 * ⓘ "special" = [{label, from, to, slots}] — রমজান/ঈদ; পরিসরের ভেতরে সপ্তাহের সময়ের বদলে এটা।
 * ⓘ শিফটের বিরতি `breaks` = [["13:00","14:00"], …] — জুম্মার বিরতিও এখানে।
 * ⏳ HR-এর অনুমোদিত ছুটি বাদ দেওয়া — রোস্টারের ভাগে (Service Mgt) এই দরজাতেই যোগ হবে।
 */
final class BeautyWorkingTime implements WorkingTimeSource
{
    public function branchOpen(int $branchId, CarbonImmutable $day): array
    {
        $profile = BranchProfile::query()->where('branch_id', $branchId)->first(['opens', 'timezone']);

        if ($profile === null) {
            return [];
        }

        $tz = (string) ($profile->timezone ?: 'Asia/Dhaka');
        $local = CarbonImmutable::parse($day->toDateString(), $tz);

        if (BranchClosure::query()->where('branch_id', $branchId)->whereDate('date', $local->toDateString())->exists()) {
            return [];
        }

        $opens = json_decode((string) $profile->opens, true) ?: [];

        // ⭐ রমজান/ঈদের আলাদা সময় (B1 শাখার প্রোফাইল, abos-64): তারিখের পরিসরে পড়লে সেটার সময়-খণ্ড, সপ্তাহের দিন নয়
        $date = $local->toDateString();
        foreach ((array) ($opens['special'] ?? []) as $special) {
            if (is_array($special) && (string) ($special['from'] ?? '') <= $date && $date <= (string) ($special['to'] ?? '')) {
                return self::windows((array) ($special['slots'] ?? []), $local);
            }
        }

        return self::windows($opens[(string) $local->dayOfWeek] ?? [], $local);
    }

    public function professionalWindows(int $professionalId, int $branchId, CarbonImmutable $day): array
    {
        $tz = (string) (BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
        $local = CarbonImmutable::parse($day->toDateString(), $tz);

        // ⭐ HR-এর ছুটি (Service Mgt): অনুমোদিত ছুটির দিনে কোনো কাজের সময় নেই — শিফট থাকলেও। কর্মীর HR কর্মচারী না থাকলে বাদ নেই।
        if (self::onLeave($professionalId, $local->toDateString())) {
            return [];
        }

        $out = [];
        $shifts = Shift::query()->where('professional_id', $professionalId)->where('branch_id', $branchId)
            ->whereDate('date', $local->toDateString())->get(['start', 'end', 'breaks']);

        foreach ($shifts as $s) {
            $work = self::windows([[substr((string) $s->start, 0, 5), substr((string) $s->end, 0, 5)]], $local);
            $breaks = self::windows(json_decode((string) $s->breaks, true) ?: [], $local);
            array_push($out, ...self::subtract($work, $breaks));
        }

        // ⭐ ব্যক্তিগত ব্লক (ডাক্তার, প্রশিক্ষণ) — সেই দিনের সাথে মেলে এমন সব ব্লক কেটে বাদ
        if ($out !== []) {
            $blocks = \App\Modules\Beauty\Models\ProfessionalBlock::query()->where('professional_id', $professionalId)
                ->where('starts_at', '<', $local->endOfDay()->utc()->toDateTimeString())
                ->where('ends_at', '>', $local->startOfDay()->utc()->toDateTimeString())
                ->get(['starts_at', 'ends_at'])
                ->map(fn ($b) => [CarbonImmutable::parse((string) $b->getRawOriginal('starts_at'), 'UTC'), CarbonImmutable::parse((string) $b->getRawOriginal('ends_at'), 'UTC')])
                ->all();
            $out = self::subtract($out, $blocks);
        }

        return $out;
    }

    /**
     * @param  list<array{0:string,1:string}>  $ranges
     * @return list<array{0:CarbonImmutable,1:CarbonImmutable}>
     */
    private static function windows(array $ranges, CarbonImmutable $local): array
    {
        $out = [];
        foreach ($ranges as $r) {
            [$h1, $m1] = array_map('intval', explode(':', (string) $r[0]));
            [$h2, $m2] = array_map('intval', explode(':', (string) $r[1]));
            $out[] = [$local->setTime($h1, $m1)->utc(), $local->setTime($h2, $m2)->utc()];
        }

        return $out;
    }

    /**
     * @param  list<array{0:CarbonImmutable,1:CarbonImmutable}>  $work
     * @param  list<array{0:CarbonImmutable,1:CarbonImmutable}>  $cut
     * @return list<array{0:CarbonImmutable,1:CarbonImmutable}>
     */
    private static function subtract(array $work, array $cut): array
    {
        foreach ($cut as [$c0, $c1]) {
            $next = [];
            foreach ($work as [$w0, $w1]) {
                if ($c1 <= $w0 || $c0 >= $w1) {
                    $next[] = [$w0, $w1];
                    continue;
                }
                if ($w0 < $c0) {
                    $next[] = [$w0, $c0];
                }
                if ($c1 < $w1) {
                    $next[] = [$c1, $w1];
                }
            }
            $work = $next;
        }

        return $work;
    }

    /** কর্মীর HR কর্মচারীর সেই দিনটা অনুমোদিত ছুটির ভেতরে কি না (hr_leave_applications, শুরু আর শেষ দুই দিনই ধরে) */
    public static function onLeave(int $professionalId, string $date): bool
    {
        // ⓘ HR বন্ধ থাকলে তার ছুটির খাতা বুকিং আটকায় না ([[\App\Modules\Beauty\Support\OtherModules]])
        $employee = Professional::query()->whereKey($professionalId)->value('employee_id');
        if ($employee === null || ! \App\Modules\Beauty\Support\OtherModules::on('hr')) {
            return false;
        }

        return DB::table('hr_leave_applications')->where('company_id', CompanyContext::id())->where('employee_id', (int) $employee)->where('status', \App\Modules\Hr\Models\LeaveApplication::APPROVED)
            ->whereDate('from_date', '<=', $date)->whereDate('to_date', '>=', $date)->exists();
    }
}
