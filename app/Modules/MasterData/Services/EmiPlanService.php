<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Services;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ EMI প্ল্যান বসানো ও বদলানো — যাচাই এক জায়গায় (১২ ডিসেম্বর ২০২৬; পর্দা পরে, নমুনা ও মালিকের OK-র পরে)।
 *
 * ⛔ কেবল ব্যাংক-ধরনের পদ্ধতি, যার খাত সত্যিই ব্যাংকের: কার্ডের টাকা ব্যাংকে নামে; নগদ, বিকাশ বা চেকে EMI হয় না।
 * ⛔ মেয়াদ [[EmiPlan::MONTHS]]-এর একটা; হার ০ থেকে ১০০-এর মধ্যে (০% = ব্যাংক নিজে চার্জ নেয় না, এমনও হয়); ন্যূনতম অঙ্ক ঋণাত্মক নয়।
 * ⛔ একই পদ্ধতি × মেয়াদ দুবার নয় — কাউন্টারে কোন হার খাটবে, সেটা যেন একটাই উত্তর পায়।
 */
final class EmiPlanService
{
    /** @param  array<string, mixed>  $data */
    public function save(array $data, ?EmiPlan $plan = null): EmiPlan
    {
        $method = PaymentMethod::query()->with('account')->find((int) ($data['payment_method_id'] ?? 0));

        if ($method === null || ! self::takesEmi($method)) {
            throw ValidationException::withMessages(['payment_method_id' => __('master_data::emi.method_not_card')]);
        }

        $months = (int) ($data['months'] ?? 0);

        if (! in_array($months, EmiPlan::MONTHS, true)) {
            throw ValidationException::withMessages(['months' => __('master_data::emi.months_not_offered', ['list' => implode(', ', EmiPlan::MONTHS)])]);
        }

        $rate = trim((string) ($data['merchant_rate'] ?? ''));

        if (! is_numeric($rate) || bccomp(Money::of($rate), '0', 4) < 0 || bccomp(Money::of($rate), '100', 4) > 0) {
            throw ValidationException::withMessages(['merchant_rate' => __('master_data::emi.rate_out_of_range')]);
        }

        $min = trim((string) ($data['min_amount'] ?? ''));

        if ($min !== '' && (! is_numeric($min) || bccomp(Money::of($min), '0', 4) < 0)) {
            throw ValidationException::withMessages(['min_amount' => __('master_data::emi.min_negative')]);
        }

        $twin = EmiPlan::query()->where('payment_method_id', $method->id)->where('months', $months)
            ->when($plan !== null, fn ($q) => $q->whereKeyNot($plan->id))->exists();

        if ($twin) {
            throw ValidationException::withMessages(['months' => __('master_data::emi.plan_exists', ['months' => $months])]);
        }

        $values = [
            'payment_method_id' => $method->id,
            'months' => $months,
            'merchant_rate' => Money::of($rate),
            'min_amount' => $min === '' ? null : Money::of($min),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];

        if ($plan !== null) {
            $plan->update($values);

            return $plan;
        }

        return EmiPlan::query()->create($values + [
            'company_id' => CompanyContext::id(),
            'created_by' => auth()->id(),
        ]);
    }

    /** ⓘ কার্ড মেশিনের পদ্ধতি — ধরন ব্যাংক আর খাত ব্যাংকের (খাত না থাকলে টাকা কোথায় নামবে কেউ জানে না) */
    public static function takesEmi(PaymentMethod $method): bool
    {
        return $method->kind === 'bank' && $method->account !== null && $method->account->isBank();
    }
}
