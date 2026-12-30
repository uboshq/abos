<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Modules\Production\Models\ProductionFloorRun;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ মেঝের পর্দা — লাইনের কর্মীর চাপ: শুরু/থামা, স্ক্যান করে কাঁচামাল (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ১, ২৩ ডিসেম্বর ২০২৬)।
 *
 * ⓘ অঙ্ক আর খাতা আগের মতোই [[ProductionOrders]]-এ: থামা = logTime, স্ক্যান = issue, তৈরি মাল = receive, নষ্ট = scrap।
 *   এখানে কেবল মেঝের নিয়ম — এক আদেশে এক জায়গায় একটাই চলমান ঘড়ি, বাইরের কারিগর বা বন্ধ জায়গায় ঘড়ি নয়,
 *   আর স্ক্যান করা মাল এই আদেশের BOM-এর কাঁচামাল হতে হবে।
 */
final class ShopFloor
{
    /** ⓘ এক দফায় সবচেয়ে বেশি ১২ ঘণ্টা — রাতভর ভুলে চলা ঘড়ি আপনাআপনি খরচে বসে না, কর্মী মিনিট ঠিক করে থামান */
    public const LONGEST_MINUTES = 720;

    public function __construct(private readonly ProductionOrders $orders) {}

    /** @return Collection<int, ProductionOrder> এই জায়গার খোলা আদেশ — BOM-এ এই জায়গার ধাপ আছে, বা BOM-এ কোনো ধাপই নেই */
    public function ordersAt(WorkCenter $center): Collection
    {
        $running = ProductionFloorRun::query()->running()->where('work_center_id', $center->id)->pluck('order_id')->all();

        return ProductionOrder::query()
            ->with(['product.unit', 'bom'])
            ->where(function ($q) use ($center, $running): void {
                $q->where(function ($open) use ($center): void {
                    $open->whereIn('status', [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS])
                        ->where(function ($at) use ($center): void {
                            $at->whereHas('bom.steps', fn ($s) => $s->where('work_center_id', $center->id))
                                ->orWhereDoesntHave('bom.steps');
                        });
                })->orWhereIn('id', $running === [] ? [0] : $running);
            })
            ->orderBy('planned_on')->orderBy('id')
            ->get();
    }

    public function start(ProductionOrder $order, WorkCenter $center): ProductionFloorRun
    {
        if ($center->isOutside()) {
            throw ValidationException::withMessages(['work_center_id' => __('production::message.outside_not_timed')]);
        }

        if (! $center->is_active) {
            throw ValidationException::withMessages(['work_center_id' => __('production::message.center_off')]);
        }

        return DB::transaction(function () use ($order, $center): ProductionFloorRun {
            // ⛔ দুই ট্যাবলেটে একসাথে "শুরু" — আদেশের সারি আটকে আবার দেখা, নইলে দুই ঘড়ি একই সময় দুইবার গুনত
            $order = ProductionOrder::acrossBranches()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($order->status, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS], true)) {
                throw ValidationException::withMessages(['status' => __('production::message.wrong_status', [
                    'status' => __('production::field.status_'.$order->status),
                ])]);
            }

            if (ProductionFloorRun::query()->running()->where('order_id', $order->id)->where('work_center_id', $center->id)->exists()) {
                throw ValidationException::withMessages(['status' => __('production::message.floor_already_running')]);
            }

            return ProductionFloorRun::query()->create(['order_id' => $order->id, 'work_center_id' => $center->id,
                'started_at' => now(), 'started_by' => auth()->id()]);
        });
    }

    /**
     * থামা — মাঝের মিনিট (বা কর্মীর ঠিক করা মিনিট) আদেশের সময়ে, শুরুর দিনের তারিখে।
     */
    public function stop(ProductionFloorRun $run, ?string $minutes = null): ProductionFloorRun
    {
        return DB::transaction(function () use ($run, $minutes): ProductionFloorRun {
            $run = ProductionFloorRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if (! $run->isRunning()) {
                throw ValidationException::withMessages(['run' => __('production::message.floor_already_stopped')]);
            }

            $elapsed = bcdiv((string) max(1, $run->started_at->diffInSeconds(now(), true)), '60', 2);
            $used = $minutes ?? $elapsed;

            if (bccomp($used, '0', 2) <= 0) {
                $used = '0.01';
            }

            if (bccomp($used, (string) self::LONGEST_MINUTES, 2) > 0) {
                throw ValidationException::withMessages(['minutes' => __('production::message.floor_too_long', ['hours' => self::LONGEST_MINUTES / 60])]);
            }

            $order = ProductionOrder::acrossBranches()->findOrFail($run->order_id);
            $this->orders->logTime($order, (int) $run->work_center_id, $used, null, $run->started_at->toDateString());
            $time = $order->times()->latest('id')->firstOrFail();

            $run->forceFill(['stopped_at' => now(), 'stopped_by' => auth()->id(), 'minutes' => $used, 'time_id' => $time->id])->save();

            return $run->fresh();
        });
    }

    /**
     * স্ক্যান — বারকোড বা পণ্যের কোড; এই আদেশের BOM-এর কাঁচামাল না হলে ফেরত। ফাঁকা পরিমাণ = যা বাকি তা-ই।
     *
     * @return array{product: mixed, qty: string}
     */
    public function scanIssue(ProductionOrder $order, string $code, ?string $qty = null): array
    {
        $code = trim($code);
        $row = collect($this->orders->materialRows($order))->first(function (array $r) use ($code): bool {
            $p = $r['product'];

            return $code !== '' && (strcasecmp((string) $p->barcode, $code) === 0 || strcasecmp((string) $p->code, $code) === 0);
        });

        // ⭐ বিকল্প কাঁচামালের কোড — বাকিটা তার নিজের এককে (বাকি × অনুপাত)
        if ($row === null) {
            $row = collect($this->orders->materialRows($order))
                ->filter(fn (array $r): bool => $r['substitute'] !== null && $code !== ''
                    && (strcasecmp((string) $r['substitute']->barcode, $code) === 0 || strcasecmp((string) $r['substitute']->code, $code) === 0))
                ->map(fn (array $r): array => ['product' => $r['substitute'], 'left' => bcmul($r['left'], $r['ratio'], 4)])
                ->first();
        }

        if ($row === null) {
            throw ValidationException::withMessages(['code' => __('production::message.scan_not_in_bom', ['code' => $code])]);
        }

        $give = $qty ?? $row['left'];

        if (bccomp($give, '0', 4) <= 0) {
            throw ValidationException::withMessages(['code' => __('production::message.scan_nothing_left', ['product' => $row['product']->name()])]);
        }

        $this->orders->issue($order, [(int) $row['product']->id => $give]);

        return ['product' => $row['product'], 'qty' => $give];
    }
}
