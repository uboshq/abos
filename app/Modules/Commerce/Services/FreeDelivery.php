<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\FreeDeliveryRule;
use App\Modules\Commerce\Models\Storefront;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ফ্রি ডেলিভারির নিয়ম (CO, 18 Dec 2026; Shopify/BigCommerce/Magento-র "এত টাকার উপরে ফ্রি ডেলিভারি")।
 *
 * ── ⛔ নিয়ম ─────────────────────────────────────────────────────
 * - ছাড় তাই সই (মালিক: যেকোনো ছাড়ে সই; কোম্পানির সুইচে চালু/বন্ধ): নিয়ম চালু বা অঙ্ক বদল = নতুন নিয়ম সইয়ে ([[submit()]]);
 *   সই না হওয়া পর্যন্ত খসড়া/অপেক্ষায়, অর্ডারে কিছু বদলায় না। ছক না বসানো কোম্পানিতে সরাসরি চালু (ফ্ল্যাশ সেলের মতো)।
 * - দোকানে একসাথে একটাই চালু নিয়ম — নতুনটা সই হলে আগেরটা শেষ ([[applySigned()]])।
 * - থামানো সই ছাড়াই ([[stop()]]) — ছাড় কমে, বাড়ে না।
 * - প্রতিটা অর্ডারে আলাদা সই নয় (নিয়মটাই সই হওয়া); অর্ডারে নিয়মের নম্বর আর ছাড়া চার্জ লেখা থাকে, অডিটে ওঠে
 *   ([[OnlineOrders::place()]])। কেবল দোকানের চেকআউটে, কেবল হোম ডেলিভারিতে, জোনের চার্জ থাকলে।
 */
final class FreeDelivery
{
    public const MODULE = 'commerce';

    public const ACTION = 'free_delivery';

    public const MAX_MIN = 10000000;

    public function __construct(private readonly ApprovalEngine $approvals) {}

    /** ⓘ এই দোকানের এখন চালু নিয়ম (সই হওয়া, শেষ নয়); একই অনুরোধে একবার পড়া */
    public function active(Storefront $shop): ?FreeDeliveryRule
    {
        $key = 'commerce_free_delivery_'.$shop->id;
        $attributes = request()->attributes;

        if (! $attributes->has($key)) {
            $attributes->set($key, FreeDeliveryRule::query()->where('storefront_id', $shop->id)->where('status', FreeDeliveryRule::APPROVED)
                ->latest('id')->first() ?? false);
        }

        $rule = $attributes->get($key);

        return $rule instanceof FreeDeliveryRule ? $rule : null;
    }

    /** ⭐ নতুন নিয়ম লিখে সইয়ে পাঠানো (খসড়া → অপেক্ষা, ছক না থাকলে সরাসরি চালু) */
    public function propose(Storefront $shop, string $minGoods): FreeDeliveryRule
    {
        if (bccomp($minGoods, '0', 4) <= 0 || bccomp($minGoods, (string) self::MAX_MIN, 4) > 0) {
            throw ValidationException::withMessages(['min_goods' => __('commerce::free_delivery.refuse.amount')]);
        }

        return DB::transaction(function () use ($shop, $minGoods): FreeDeliveryRule {
            // ⓘ একই দোকানে একসাথে একটাই অপেক্ষায় — দোকানের সারিতে তালা
            Storefront::query()->lockForUpdate()->findOrFail($shop->id);

            if (FreeDeliveryRule::query()->where('storefront_id', $shop->id)->whereIn('status', [FreeDeliveryRule::DRAFT, FreeDeliveryRule::PENDING])->exists()) {
                throw ValidationException::withMessages(['min_goods' => __('commerce::free_delivery.refuse.waiting')]);
            }

            $rule = FreeDeliveryRule::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'min_goods' => $minGoods,
                'status' => FreeDeliveryRule::DRAFT, 'created_by' => auth()->id()]);

            return $this->submit($rule);
        });
    }

    public function submit(FreeDeliveryRule $rule): FreeDeliveryRule
    {
        return DB::transaction(function () use ($rule): FreeDeliveryRule {
            $fresh = FreeDeliveryRule::query()->lockForUpdate()->findOrFail($rule->id);

            if ($fresh->status !== FreeDeliveryRule::DRAFT) {
                throw ValidationException::withMessages(['min_goods' => __('commerce::free_delivery.refuse.locked')]);
            }

            $amount = $this->value();

            if ($this->approvals->requires(self::MODULE, self::ACTION, $amount, class_basename(FreeDeliveryRule::class))) {
                $fresh->forceFill(['status' => FreeDeliveryRule::PENDING])->save();
                $approval = $this->approvals->request(document: $fresh, module: self::MODULE, action: self::ACTION, amount: $amount,
                    reason: (string) __('commerce::free_delivery.reason', ['code' => $fresh->code()]), userId: auth()->id());

                if ($approval !== null) {
                    $fresh->forceFill(['approval_id' => $approval->id])->save();

                    return $fresh;
                }
            }

            $this->turnOn($fresh);

            return $fresh;
        });
    }

    public function applySigned(Approval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $rule = FreeDeliveryRule::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)->whereKey($approval->approvable_id)
                ->lockForUpdate()->first();

            if ($rule === null || $rule->status !== FreeDeliveryRule::PENDING) {
                return;
            }

            if ($approval->status === Approval::REJECTED) {
                $rule->forceFill(['status' => FreeDeliveryRule::REJECTED])->save();

                return;
            }

            if ($approval->status === Approval::APPROVED) {
                $this->turnOn($rule);
                $approval->markUsed();
            }
        });
    }

    /** ⓘ থামানো — সই লাগে না (ছাড় বন্ধ হয়); অপেক্ষার নিয়মও থামানো যায় */
    public function stop(FreeDeliveryRule $rule): void
    {
        DB::transaction(function () use ($rule): void {
            $fresh = FreeDeliveryRule::query()->lockForUpdate()->findOrFail($rule->id);

            if (! in_array($fresh->status, [FreeDeliveryRule::DRAFT, FreeDeliveryRule::PENDING, FreeDeliveryRule::APPROVED], true)) {
                throw ValidationException::withMessages(['min_goods' => __('commerce::free_delivery.refuse.locked')]);
            }

            $fresh->forceFill(['status' => FreeDeliveryRule::ENDED, 'ended_at' => now()])->save();
            $fresh->auditAction('free_delivery_stopped', $fresh->code());
        });
    }

    /** ⛔ ডাকতে হবে লেনদেনের ভেতরে — দোকানের আগের চালু নিয়ম শেষ, এটা চালু */
    private function turnOn(FreeDeliveryRule $rule): void
    {
        FreeDeliveryRule::query()->withoutGlobalScopes()->where('company_id', $rule->company_id)->where('storefront_id', $rule->storefront_id)
            ->where('status', FreeDeliveryRule::APPROVED)->whereKeyNot($rule->id)
            ->update(['status' => FreeDeliveryRule::ENDED, 'ended_at' => now()]);

        $rule->forceFill(['status' => FreeDeliveryRule::APPROVED, 'approved_at' => now()])->save();
        $rule->auditAction('free_delivery_approved', $rule->code());
    }

    /** ⓘ সইয়ের অঙ্ক — এক অর্ডারে সবচেয়ে বেশি কত চার্জ ছাড় হতে পারে (চালু জোনের সর্বোচ্চ চার্জ) */
    private function value(): string
    {
        return (string) (DeliveryZone::query()->where('is_active', true)->max('charge') ?? '0');
    }
}
