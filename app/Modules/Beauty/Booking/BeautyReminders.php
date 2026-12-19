<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Booking;

use App\Core\Engines\Booking\Contracts\ReminderSource;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটির বুকিংয়ের মনে-করানো — `beauty.remind_hours` (০ = বন্ধ) ঘণ্টা আগে, শুধু পাকা বুকিং, গ্রাহকের ফোন থাকলে।
 * ⓘ সময় SMS-এ শাখার টাইমজোনে; ডাটাবেসে UTC।
 */
final class BeautyReminders implements ReminderSource
{
    public function due(CarbonImmutable $now): array
    {
        if (! (bool) app(SettingsService::class)->get('beauty.enabled', false)) {
            return [];
        }

        $hours = (int) app(SettingsService::class)->get('beauty.remind_hours', 24);
        if ($hours <= 0) {
            return [];
        }

        $rows = Appointment::query()->where('state', 'confirmed')->whereNull('reminded_at')
            ->where('starts_at', '>', $now->toDateTimeString())->where('starts_at', '<=', $now->addHours($hours)->toDateTimeString())
            ->whereNotNull('customer_id')->orderBy('starts_at')->limit(500)
            ->get(['id', 'branch_id', 'customer_id', 'starts_at']);

        $out = [];
        foreach ($rows as $a) {
            $phone = (string) DB::table('customers')->where('company_id', CompanyContext::id())
                ->where('id', $a->customer_id)->value('phone');
            if ($phone === '') {
                continue;
            }
            $tz = (string) (BranchProfile::query()->where('branch_id', $a->branch_id)->value('timezone') ?: 'Asia/Dhaka');
            $when = CarbonImmutable::parse((string) $a->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz);
            $branch = (string) DB::table('branches')->where('company_id', CompanyContext::id())->where('id', $a->branch_id)->value('name');
            $out[] = ['id' => (int) $a->id, 'phone' => $phone,
                'body' => __('beauty::desk.reminder_sms', ['when' => $when->format('d M, h:i A'), 'branch' => $branch])];
        }

        return $out;
    }

    public function markReminded(int $id, CarbonImmutable $at): bool
    {
        return 1 === Appointment::query()->whereKey($id)->whereNull('reminded_at')->update(['reminded_at' => $at->toDateTimeString()]);
    }
}
