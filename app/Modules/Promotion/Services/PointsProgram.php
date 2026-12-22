<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\SmsOutbox;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\LoyaltyEntry;
use App\Modules\Promotion\Support\LoyaltyKind;
use Illuminate\Support\Carbon;

/**
 * ⭐ রিওয়ার্ড পয়েন্টের প্রোগ্রাম — বিলের হারের বাইরের নিয়মগুলো এক জায়গায় (CO/মালিক, ২০ ডিসেম্বর ২০২৬; Smile.io, Square
 * Loyalty, Lightspeed-এর মতো): বাদ ক্যাটাগরি, ক্যাম্পেইনের গুণ, যোগদান/রেফারেল/জন্মদিনের বোনাস, ফেরতে পয়েন্ট কাটা, আর
 * মেয়াদ ফুরোনোর আগে SMS।
 *
 * ⓘ খাতা একটাই — [[LoyaltyLedger]]; এখানে কেবল "কখন কত"। ⛔ সব সেটিং শুরুতে বন্ধ/শূন্য, আর প্রোগ্রাম (`promotion.points_auto`)
 * বন্ধ থাকলে কিছুই নয়। ⛔ ক্রেতাকে নিজে থেকে SMS কেবল মালিক দিন বসালে (`promotion.points_expiry_warn_days` > ০)।
 */
final class PointsProgram
{
    public const RETURN_SOURCE = 'promotion:return';

    public const JOIN_SOURCE = 'promotion:join';

    public const REFERRAL_SOURCE = 'promotion:referral';

    public const BIRTHDAY_SOURCE = 'promotion:birthday';

    public const WARN_SOURCE = 'promotion.points_expiry';

    private const SCALE = 4;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly LoyaltyLedger $ledger,
    ) {}

    public function on(): bool
    {
        return (bool) $this->settings->get('promotion.points_auto', false);
    }

    /** @return list<int> */
    public function excludedCategories(): array
    {
        $raw = $this->settings->get('promotion.points_excluded_categories');
        $list = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($list) ? array_values(array_unique(array_filter(array_map('intval', $list), fn (int $id): bool => $id > 0))) : [];
    }

    /** ⭐ আজ ক্যাম্পেইন চললে তার গুণ, নইলে "1" — দুই তারিখই দেওয়া থাকলে কেবল তার ভেতরে; খালি তারিখ = খোলা */
    public function campaignMultiplier(?Carbon $at = null): string
    {
        $times = (string) $this->settings->get('promotion.points_campaign_multiplier', 1);

        if (! is_numeric($times) || bccomp($times, '1', self::SCALE) <= 0) {
            return '1';
        }

        $day = ($at ?? Carbon::now())->toDateString();
        $from = trim((string) $this->settings->get('promotion.points_campaign_from', ''));
        $to = trim((string) $this->settings->get('promotion.points_campaign_to', ''));

        if (($from === '' && $to === '') || ($from !== '' && $day < $from) || ($to !== '' && $day > $to)) {
            return '1';
        }

        return $times;
    }

    /**
     * ⭐ প্রথম বিলের বোনাস — ক্রেতার যোগদানের পয়েন্ট, আর যিনি এনেছেন (রেফারার) তাঁর পয়েন্ট। ⛔ একবারই: চাবি (ক্রেতা, উৎস, ক্রেতার id)।
     * ⓘ "প্রথম" মানে খাতায় এটাই তাঁর প্রথম অর্জন — প্রোগ্রাম চালুর আগের পুরনো ক্রেতাও প্রথম পয়েন্টে একবার স্বাগতম পান।
     */
    public function firstBillBonuses(int $customerId, string $sourceType, int $sourceId): void
    {
        if (! $this->on()) {
            return;
        }

        // ⓘ অন্য কোনো বিলে আগে পয়েন্ট পেয়ে থাকলে এটা প্রথম বিল নয় (একই বিলে অফারের পয়েন্ট আলাদা সারি — সেটা গোনা নয়)
        $earlier = LoyaltyEntry::query()->where('company_id', CompanyContext::id())->where('customer_id', $customerId)
            ->where('kind', LoyaltyKind::EARN->value)
            ->where(fn ($q) => $q->where('source_type', '!=', $sourceType)->orWhere('source_id', '!=', $sourceId))
            ->exists();

        if ($earlier) {
            return;
        }

        $join = $this->whole('promotion.points_join_bonus');
        if ($join !== '0') {
            $this->ledger->bonus($customerId, $join, self::JOIN_SOURCE, $customerId, __('promotion::points.note.join'));
        }

        $refer = $this->whole('promotion.points_referral_bonus');
        $by = Customer::query()->where('company_id', CompanyContext::id())->whereKey($customerId)->value('referred_by_id');
        if ($refer !== '0' && $by !== null && (int) $by !== $customerId) {
            $this->ledger->bonus((int) $by, $refer, self::REFERRAL_SOURCE, $customerId, __('promotion::points.note.referral'));
        }
    }

    /**
     * ⭐ বিল ফেরত — ফেরতের ভাগে বিলের অর্জিত পয়েন্ট কাটা (অফারের আর বিলের, যা বাতিল হয়নি)। ⓘ পূর্ণ সংখ্যা, নিচের দিকে —
     * একাধিক আংশিক ফেরতে মোট কাটা কখনো অর্জনের বেশি নয়। ⓘ প্রোগ্রাম বন্ধ থাকলেও কাটে: যা দেওয়া হয়েছিল তার হিসাব।
     */
    public function takeBackForReturn(int $customerId, string $fraction, string $billSourceType, int $billId, int $returnId): string
    {
        if (! is_numeric($fraction) || bccomp($fraction, '0', 6) <= 0) {
            return '0';
        }

        if (bccomp($fraction, '1', 6) > 0) {
            $fraction = '1';
        }

        $earned = LoyaltyEntry::query()->where('company_id', CompanyContext::id())->where('customer_id', $customerId)
            ->where('kind', LoyaltyKind::EARN->value)->where('source_type', $billSourceType)->where('source_id', $billId)
            ->whereDoesntHave('reversal')->get(['points'])
            ->reduce(fn (string $c, LoyaltyEntry $e): string => bcadd($c, (string) $e->points, self::SCALE), '0');

        $back = bcmul($earned, $fraction, 0);

        if (bccomp($back, '0', self::SCALE) <= 0) {
            return '0';
        }

        $this->ledger->takeBack($customerId, $back, self::RETURN_SOURCE, $returnId, __('promotion::points.note.return'));

        return $back;
    }

    /**
     * ⭐ রাতের কাজ — মেয়াদ ফুরানো পয়েন্ট বন্ধ, আজ জন্মদিন যাঁদের তাঁদের বোনাস, আর মেয়াদ ফুরোনোর আগে SMS।
     *
     * @return array{expired: int, birthday: int, warned: int}
     */
    public function nightly(?Carbon $at = null): array
    {
        $at ??= Carbon::now();

        return [
            'expired' => $this->ledger->expireDue($at),
            'birthday' => $this->on() ? $this->birthdayBonuses($at) : 0,
            'warned' => $this->on() ? $this->warnExpiring($at) : 0,
        ];
    }

    /** ⓘ ২৯ ফেব্রুয়ারির জন্মদিন অধিবর্ষ ছাড়া ২৮ ফেব্রুয়ারিতে; এক বছরে একবারই (উৎসের id = বছর) */
    public function birthdayBonuses(Carbon $at): int
    {
        $points = $this->whole('promotion.points_birthday_bonus');

        if ($points === '0') {
            return 0;
        }

        $days = [$at->format('m-d')];
        if ($at->format('m-d') === '02-28' && ! $at->isLeapYear()) {
            $days[] = '02-29';
        }

        $given = 0;
        $walkIn = (int) $this->settings->get('sales.walkin_customer_id', 0);

        Customer::query()->where('company_id', CompanyContext::id())->where('is_active', true)->whereNotNull('birth_date')
            ->when($walkIn > 0, fn ($q) => $q->whereKeyNot($walkIn))
            ->orderBy('id')->get(['id', 'birth_date'])
            ->each(function (Customer $c) use ($days, $points, $at, &$given): void {
                if ($c->birth_date !== null && in_array($c->birth_date->format('m-d'), $days, true)) {
                    // ⓘ bonus() hands back the year's entry when it was already given — count only the ones written now
                    $entry = $this->ledger->bonus((int) $c->id, $points, self::BIRTHDAY_SOURCE, (int) $at->year, __('promotion::points.note.birthday'));
                    $entry?->wasRecentlyCreated === true && $given++;
                }
            });

        return $given;
    }

    /**
     * ⭐ মেয়াদ ফুরোনোর আগাম SMS — যাঁদের পয়েন্টের শেষ দিন আজ + N দিন। ⛔ N = ০ মানে বন্ধ (শুরুতে বন্ধ)।
     * ⓘ দিনে একবারই — ঐ ক্রেতার ঐ দিনের SMS আগে বসে থাকলে আবার নয়। ফোন না থাকলে বাদ।
     */
    public function warnExpiring(Carbon $at): int
    {
        $days = (int) $this->settings->get('promotion.points_expiry_warn_days', 0);

        if ($days <= 0) {
            return 0;
        }

        $last = $at->copy()->addDays($days)->toDateString();
        $sent = 0;

        $customers = LoyaltyEntry::query()->where('company_id', CompanyContext::id())->where('points', '>', 0)
            ->whereDate('expires_on', $last)->whereDoesntHave('expiry')->distinct()->orderBy('customer_id')->pluck('customer_id');

        foreach ($customers as $customerId) {
            $points = $this->ledger->expiringOn((int) $customerId, $last);
            if (bccomp($points, '0', self::SCALE) <= 0) {
                continue;
            }

            $phone = trim((string) Customer::query()->where('company_id', CompanyContext::id())->whereKey($customerId)->value('phone'));
            $already = SmsOutbox::query()->where('company_id', CompanyContext::id())->where('source', self::WARN_SOURCE)
                ->where('source_id', (int) $customerId)->whereDate('created_at', $at->toDateString())->exists();

            if ($phone === '' || $already) {
                continue;
            }

            app(SmsOutboxService::class)->queue($phone, __('promotion::points.sms.expiring', [
                'points' => rtrim(rtrim($points, '0'), '.'),
                'date' => Carbon::parse($last)->format('d/m/Y'),
            ]), self::WARN_SOURCE, (int) $customerId);
            $sent++;
        }

        return $sent;
    }

    /** ⓘ বোনাসের ঘর — পূর্ণ সংখ্যা, ঋণাত্মক বা ভুল লেখা = "0" */
    private function whole(string $key): string
    {
        $value = (string) $this->settings->get($key, 0);

        return ctype_digit($value) && (int) $value > 0 ? (string) (int) $value : '0';
    }
}
