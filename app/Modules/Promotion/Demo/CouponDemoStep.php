<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Engines\Approval\HeldForApproval;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Services\CouponDesk;
use App\Modules\Promotion\Services\PromotionApprovalChain;
use App\Modules\Promotion\Services\PromotionLifecycle;
use App\Modules\Promotion\Services\PromotionRules;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A coupon offer with its codes (CO, 20 Dec 2026: "fill the empty lists"): 10 percent off a bill of 2000 or more, drafted
 * ([[PromotionLifecycle::draft()]] + [[PromotionRules::addStep()]]), ten codes printed ([[CouponDesk::issue()]]), then sent for
 * signature ([[PromotionApprovalChain::submit()]]). ⓘ like retail:demo's offers, the signature and switching it on stay with
 * the owner - the demo does not sign its own offer. The codes are not sent to anyone.
 * Run again, it finds the offer by name and adds nothing.
 */
final class CouponDemoStep implements DemoStep
{
    private const NAME = 'Demo: welcome coupon, 10 percent off';

    private const CODES = 10;

    public function run(DemoRun $run): void
    {
        try {
            DB::transaction(function () use ($run): void {
                $offer = Promotion::query()->where('name_en', self::NAME)->first() ?? $this->drafted();
                if (! PromotionCoupon::query()->where('promotion_id', $offer->id)->exists()) {
                    $run->count('coupons', app(CouponDesk::class)->issue($offer, self::CODES)->count());
                }
                if ($offer->status === PromotionStatus::DRAFT) {
                    app(PromotionApprovalChain::class)->submit($offer);
                    $run->count('coupon offers sent for signature');
                }
            });
        } catch (HeldForApproval|ValidationException $e) {
            $run->note('coupons: stopped - '.$e->getMessage());
        }
    }

    private function drafted(): Promotion
    {
        $offer = app(PromotionLifecycle::class)->draft([
            'type' => PromotionType::COUPON->value, 'name_en' => self::NAME, 'name_bn' => 'ডেমো: স্বাগত কুপন, 10 শতাংশ ছাড়',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addMonths(2)->toDateString(),
        ]);
        app(PromotionRules::class)->addStep($offer, ['condition_kind' => 'value', 'value_from' => '2000', 'benefit_kind' => 'percent', 'amount' => '10']);

        return $offer;
    }
}
