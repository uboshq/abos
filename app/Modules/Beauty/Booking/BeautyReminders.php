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
final class BeautyReminders implements ReminderSource, \App\Core\Engines\Booking\Contracts\SendsItsOwnReminders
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
        $this->ensureReplyTemplate();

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
            $branch = (string) self::branchName((int) $a->branch_id);
            $out[] = ['id' => (int) $a->id, 'phone' => $phone,
                'body' => __('beauty::desk.reminder_sms', ['when' => $when->translatedFormat('d M, h:i A'), 'branch' => $branch])];
        }

        return $out;
    }

    /**
     * Plan rows 17/73 - with `beauty.two_way` on, a ready WhatsApp road and an approved "booking reminder" template (whose
     * text asks "reply 1 to confirm, 2 to cancel"), the reminder goes by WhatsApp; anything else = SMS as before (no 1 / 2 line:
     * an SMS reply never reaches us).
     *
     * @param  array{id: int, phone: string, body: string}  $row
     */
    public function sendItself(array $row): bool
    {
        $settings = app(SettingsService::class);
        $cloud = app(\App\Core\Services\WhatsAppCloud::class);
        if (! (bool) $settings->get('beauty.two_way', false) || ! $cloud->ready()) {
            return false;
        }

        $template = \App\Models\PartyMessageTemplate::query()->where('channel', \App\Models\PartyMessageTemplate::WHATSAPP)
            ->where('document_type', \App\Models\PartyMessage::BOOKING_REMINDER)->where('is_active', true)->orderBy('sort')->orderBy('id')->get()
            ->first(fn (\App\Models\PartyMessageTemplate $t) => $cloud->canSend($t));
        $a = Appointment::query()->find($row['id']);
        if ($template === null || $a === null) {
            return false;
        }

        $tz = (string) (BranchProfile::query()->where('branch_id', $a->branch_id)->value('timezone') ?: 'Asia/Dhaka');
        $when = CarbonImmutable::parse((string) $a->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz);
        $branch = (string) self::branchName((int) $a->branch_id);
        $name = (string) DB::table('customers')->where('company_id', CompanyContext::id())->where('id', $a->customer_id)->value('name_en');

        try {
            $sent = $cloud->send(self::international($row['phone']), $template, app()->getLocale(), [
                'party' => $name !== '' ? $name : $row['phone'], 'date' => $when->translatedFormat('d M, h:i A'), 'company' => $branch,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return $sent['ok'];
    }

    /** Bangladesh local mobile 01XXXXXXXXX -> 8801XXXXXXXXX; already international digits stay */
    public static function international(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return match (true) {
            strlen($digits) === 11 && str_starts_with($digits, '01') => '88'.$digits,
            strlen($digits) === 10 && str_starts_with($digits, '1') => '880'.$digits,
            default => $digits,
        };
    }

    /**
     * Plan rows 17/73 - once two-way is on, the company gets a starter "booking reminder" WhatsApp text with the 1 / 2 line
     * (not if it has one, even switched off). The owner sends it to Meta for approval on the texts page; until approved, SMS.
     */
    private function ensureReplyTemplate(): void
    {
        if (! (bool) app(SettingsService::class)->get('beauty.two_way', false)) {
            return;
        }
        $exists = \App\Models\PartyMessageTemplate::query()->where('channel', \App\Models\PartyMessageTemplate::WHATSAPP)
            ->where('document_type', \App\Models\PartyMessage::BOOKING_REMINDER)->exists();
        if (! $exists) {
            \App\Models\PartyMessageTemplate::query()->create([
                'company_id' => CompanyContext::id(), 'channel' => \App\Models\PartyMessageTemplate::WHATSAPP,
                'document_type' => \App\Models\PartyMessage::BOOKING_REMINDER, 'name' => (string) __('beauty::booking.two_way.template_name'),
                'body_bn' => (string) __('beauty::booking.two_way.template', [], 'bn'), 'body_en' => (string) __('beauty::booking.two_way.template', [], 'en'),
                'is_active' => true, 'sort' => 10,
            ]);
        }
    }

    public function markReminded(int $id, CarbonImmutable $at): bool
    {
        return 1 === Appointment::query()->whereKey($id)->whereNull('reminded_at')->update(['reminded_at' => $at->toDateTimeString()]);
    }

    /**
     * ⓘ শাখার নাম ভাষা দেখে — `branches`-এ `name` বলে কোনো কলাম নেই, আছে name_en/name_bn (ডেমোতে booking:remind এতেই থেমেছিল, abos-64 19 ডিসেম্বর)।
     */
    private static function branchName(int $branchId): string
    {
        $row = DB::table('branches')->where('company_id', CompanyContext::id())->where('id', $branchId)->first(['name_en', 'name_bn']);

        return $row === null ? '' : (string) (app()->getLocale() === 'bn' && filled($row->name_bn) ? $row->name_bn : $row->name_en);
    }
}
