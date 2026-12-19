<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Core\Services\SettingsService;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ প্রতি বিলের পয়েন্টের নিয়ম — অফার ছাড়াই (মালিক, ১৫ ডিসেম্বর ২০২৬, পয়েন্ট-মেম্বারশিপের নমুনা "ওকে")।
 *
 * ── ⓘ পয়েন্ট কিসের উপর ─────────────────────────────────────────────
 * ভ্যাট বাদে, সব ছাড়ের পরে, গ্রাহক যতটা দিলেন। ⛔ পয়েন্টে কাটা অংশে নতুন পয়েন্ট নেই — পয়েন্ট
 * থেকে পয়েন্ট জমত।
 *
 * ── ⛔ বেশি ছাড়ে পয়েন্ট নেই ───────────────────────────────────────
 * মালিক: *"বেশি ডিসকাউন্ট দিলে প্রফিট কমে, তাকে আবার পয়েন্ট দিলে আবার সমস্যা"*। হাতে দেওয়া
 * এক্সট্রা ছাড় সেটিংয়ের %-এর বেশি হলে ওই বিলে পয়েন্ট শূন্য। ⓘ অফারের ছাড় এই হিসাবে নেই —
 * অফার মালিক নিজে বানান।
 */
final class BillPointRule
{
    private const SCALE = 4;

    public function __construct(private readonly SettingsService $settings) {}

    public function on(): bool
    {
        return (bool) $this->settings->get('promotion.points_auto', false);
    }

    /**
     * ⭐ এই বিলে কত পয়েন্ট — পূর্ণ সংখ্যা, নিচের দিকে।
     *
     * @param  string  $net  ভ্যাট বাদে, সব ছাড় আর পয়েন্টে কাটা অংশ বাদে
     * @param  string  $gross  ছাড়ের আগে, ভ্যাট বাদে
     * @param  string  $extraDiscount  হাতে দেওয়া ছাড় (অফার আর পয়েন্ট বাদে)
     */
    public function pointsFor(string $net, string $gross, string $extraDiscount, ?int $customerId = null): string
    {
        if (! $this->on() || $this->overDiscountCap($gross, $extraDiscount)) {
            return '0';
        }

        $per = (string) $this->settings->get('promotion.points_per_amount', 100);

        if (! is_numeric($per) || bccomp($per, '0', self::SCALE) <= 0 || bccomp($net, '0', self::SCALE) <= 0) {
            return '0';
        }

        $points = bcdiv($net, $per, 0);

        // ⭐ ক্যাম্পেইনের গুণ (যেমন উৎসবে ২x) — তারিখের ভেতরে থাকলে; ১ বা খালি = কিছুই নয় ([[PointsProgram::campaignMultiplier()]])
        $points = bcmul($points, app(PointsProgram::class)->campaignMultiplier(), 0);

        // ⭐ সদস্যপদের স্তরের গুণ (সিলভার ১.৫x, গোল্ড ২x …) — পূর্ণ সংখ্যা, নিচের দিকে ([[MemberTiers::multiplierFor()]])
        if ($customerId !== null) {
            $points = bcmul($points, app(MemberTiers::class)->multiplierFor($customerId), 0);
        }

        return $points;
    }

    /** ⓘ এক্সট্রা ছাড় সীমা ছাড়াল কি না — কাউন্টারে লাল লেখার জন্যও */
    public function overDiscountCap(string $gross, string $extraDiscount): bool
    {
        $cap = (string) $this->settings->get('promotion.points_no_earn_above_discount', 10);

        if (! is_numeric($cap) || bccomp($cap, '0', self::SCALE) <= 0 || bccomp($gross, '0', self::SCALE) <= 0) {
            return false;
        }

        /* ⓘ সীমা ছুঁলে চলে, ছাড়ালে থামে — ১০% সীমায় ঠিক ১০% ছাড়ে পয়েন্ট আছে */
        return bccomp(bcmul($extraDiscount, '100', self::SCALE), bcmul($gross, $cap, self::SCALE), self::SCALE) > 0;
    }

    /**
     * ⛔ পয়েন্ট খরচের সীমা — কমপক্ষে কত পয়েন্ট, আর বিলের সর্বোচ্চ কত % পয়েন্টে।
     *
     * @param  string  $worth  খরচের টাকার মূল্য
     * @param  string  $bill  পয়েন্টের আগে বিলের টাকা
     */
    public function checkSpend(string $points, string $worth, string $bill): void
    {
        $min = (string) $this->settings->get('promotion.points_min_redeem', 0);

        if (is_numeric($min) && bccomp($points, $min, self::SCALE) < 0) {
            throw ValidationException::withMessages(['points' => __('promotion::loyalty.below_min', ['min' => $min])]);
        }

        $max = (string) $this->settings->get('promotion.points_max_bill_percent', 100);

        if (is_numeric($max) && bccomp($max, '0', self::SCALE) > 0 && bccomp($max, '100', self::SCALE) < 0
            && bccomp(bcmul($worth, '100', self::SCALE), bcmul($bill, $max, self::SCALE), self::SCALE) > 0) {
            throw ValidationException::withMessages(['points' => __('promotion::loyalty.over_bill_percent', ['percent' => $max])]);
        }
    }
}
