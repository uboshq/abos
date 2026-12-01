<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\DeliveryEvent;
use App\Modules\Sales\Models\GatePass;
use App\Modules\Sales\Models\Shipment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * গেট পাস — রওনার মুহূর্তে নিজে জন্মায়, তারপর কেবল দেখা, ছাপা আর (কারণসহ) বাতিল।
 *
 * ── ⓘ মালিকের নিয়ম (২৮ সেপ্টেম্বর ২০২৬, রাত) ───────────────────────────
 * গেট পাস রওনায়, ডেলিভারির পরে নয়; বিল ডেলিভারি নিশ্চিতের পরে (ওটা অন্য কাজ)।
 *
 * ── ⭐ কোথা থেকে ডাকা হয় ───────────────────────────────────────────────
 * একটাই জায়গা: ধাপ "রওনা" লেখার মুহূর্ত ([[DeliveryStageService::write()]]) — ট্রিপ বেরোলে
 * আর হাতে "রওনা" বসালে, দুইটাই ঐ পথে যায়। তাই কোনো রওনা গেট পাস ছাড়া বেরোয় না।
 *
 * ── ⛔ দুইবার নয় ──────────────────────────────────────────────────────
 * এক রওনা-ঘটনা, এক গেট পাস: আগে থাকলে সেটাই ফেরে, আর ডাটাবেসও অনন্য রাখে।
 * বাতিল বা খসড়া চালানে গেট পাস হয় না — মাল গুদাম থেকে নামেইনি, বা ফিরে এসেছে।
 */
final class GatePassService
{
    public function __construct(private readonly NumberSeriesEngine $numbers) {}

    public function issueFor(DeliveryChallan $challan, DeliveryEvent $event): ?GatePass
    {
        if ($challan->status !== DocumentStatus::CONFIRMED) {
            return null;
        }

        $existing = GatePass::query()->where('delivery_event_id', $event->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        // ⓘ গেটে যা দেখা হয় — ট্রিপে থাকলে ট্রিপের গাড়ি ও চালক, নাহলে চালানের নিজের
        $trip = $event->shipment_id !== null ? Shipment::query()->find($event->shipment_id) : null;

        return GatePass::query()->create([
            'company_id' => $challan->company_id,
            'branch_id' => $challan->branch_id,
            // ⭐ চালানের বিক্রির নম্বরই (মালিক, ২৯ সেপ্টেম্বর ২০২৬); একই চালানের দ্বিতীয় রওনা /2
            'document_no' => $challan->sale_no !== null
                ? app(SaleNumber::class)->forPaper(GatePass::class, (string) $challan->sale_no)
                : $this->numbers->next('GP'),
            'sale_no' => $challan->sale_no,
            'delivery_challan_id' => $challan->id,
            'delivery_event_id' => $event->id,
            'shipment_id' => $trip?->id,
            // ⓘ বহরের গাড়ি হলে মাস্টারের নম্বরপ্লেট ([[DeliveryChallan::vehiclePlate()]])
            'vehicle_no' => $trip?->vehicle_no ?: ($challan->vehiclePlate() ?: null),
            'driver_name' => $trip?->driver_name ?: $challan->driver_name,
            'driver_phone' => $challan->driver_phone,
            'issued_by' => \App\Core\Support\Actor::userId(),
            'issued_at' => $event->occurred_at ?? now(),
            'status' => GatePass::ISSUED,
        ]);
    }

    /**
     * ⛔ বাতিল — কারণ ছাড়া নয়, আর দুইবার নয়। ⓘ কারণ আর কে বাতিল করলেন, দুইটাই নিরীক্ষায়।
     *
     * ⛔ মাল দোকানে পৌঁছে গেলে হাতে বাতিল নয় (১৮ অক্টোবরের নিরীক্ষা, ⚠️ বিক্রি; বাগ-সারাংশ খ-৪, ২ ডিসেম্বর ২০২৬):
     * চালান "পৌঁছেছে" বা "আংশিক পৌঁছেছে" হলে কাগজে "মাল যায়নি" লেখা মিথ্যা হত।
     * ⓘ রওনার ধাপে (গেটে গাড়ি বদল) বাতিল চলে — পাস তৈরিই হয় রওনায়, তাই সংশোধনের এটাই একমাত্র সময়; বিল আর মাল
     *    বের হওয়া পাসের উপর নির্ভর করে না, দাঁড়িয়ে থাকে। মাল ফিরলে ট্রিপ নিজেই পাস বাতিল করে ([[cancelBecauseTheGoodsCameBack()]])।
     */
    public function cancel(GatePass $pass, string $reason): GatePass
    {
        return $this->cancelPass($pass, $reason, goodsCameBack: false);
    }

    /** ট্রিপ থেকে — চালান গুদামের ধাপে ফিরেছে, মাল গেট পেরোয়নি ([[ShipmentService]]) */
    public function cancelBecauseTheGoodsCameBack(GatePass $pass, string $reason): GatePass
    {
        return $this->cancelPass($pass, $reason, goodsCameBack: true);
    }

    private function cancelPass(GatePass $pass, string $reason, bool $goodsCameBack): GatePass
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('sales::gate_pass.reason_required')]);
        }

        return DB::transaction(function () use ($pass, $reason, $goodsCameBack) {
            $pass = GatePass::acrossBranches()->lockForUpdate()->findOrFail($pass->id);

            if ($pass->isCancelled()) {
                throw ValidationException::withMessages([
                    'status' => __('sales::gate_pass.already_cancelled', ['no' => $pass->document_no]),
                ]);
            }

            if (! $goodsCameBack) {
                $stage = \App\Modules\Sales\Models\DeliveryState::query()
                    ->where('delivery_challan_id', $pass->delivery_challan_id)->value('stage');

                if ($stage !== null && in_array($stage, DeliveryStage::NEEDS_RECEIVER, true)) {
                    throw ValidationException::withMessages([
                        'status' => __('sales::gate_pass.goods_already_left', ['no' => $pass->document_no]),
                    ]);
                }
            }

            $pass->update([
                'status' => GatePass::CANCELLED,
                'cancel_reason' => mb_substr($reason, 0, 500),
                'cancelled_by' => \App\Core\Support\Actor::userId(),
                'cancelled_at' => now(),
            ]);

            return $pass;
        });
    }
}
