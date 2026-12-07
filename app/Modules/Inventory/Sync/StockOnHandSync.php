<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sync;

use App\Core\Contracts\SyncsToDevices;
use App\Core\Engines\Sync\PushedChange;
use App\Core\Engines\Sync\SyncBatch;
use App\Core\Engines\Sync\SyncPosition;
use App\Core\Engines\Sync\SyncRecord;
use App\Core\Engines\Sync\SyncRejection;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Support\Carbon;

/**
 * হাতে থাকা মজুদ — সেলসম্যান যা দেখে অর্ডার নেন।
 *
 * ── ⚠️ এই সংখ্যাটা পুরনো, আর সেটা লুকানো যাবে না ────────────────────
 * অফলাইনে দেখানো মজুদ **সবসময়ই শেষ সিঙ্কের মুহূর্তের**। এর মধ্যে গুদাম
 * থেকে মাল বেরিয়ে যেতে পারে, অন্য সেলসম্যান বেচে দিতে পারেন।
 *
 * তাই রেকর্ডের সাথে `updatedAt` যায়, আর সেটা ফোনের ক্যাশে বসে থাকে
 * ([[ReferenceCache::updatedAt()]]) — **যাতে পর্দা "৩ ঘণ্টা আগের মজুদ"
 * লিখতে পারে**, আজকের সংখ্যা বলে চালিয়ে না দেয়।
 *
 * মালিককে এটা বলা হয়েছিল যখন তিনি পাঁচটা জিনিসের তালিকা দেন, আর
 * তিনি মজুদটাও রাখতে বলেছেন। সিদ্ধান্তটা তাঁর; আমাদের কাজ সংখ্যাটার
 * বয়স গোপন না করা।
 *
 * ── অর্ডার আটকানোর সিদ্ধান্ত ফোন নেয় না ────────────────────────────
 * এই সংখ্যা দেখে ফোন কোনো অর্ডার **আটকায় না**। মাল আছে কি না তার
 * শেষ কথা সার্ভারের, সিঙ্কের মুহূর্তে — ঠিক যেভাবে ওয়েব থেকে অর্ডার
 * নিশ্চিত করলে হয়। ফোনে আটকালে দুইটা আলাদা উত্তর তৈরি হত, আর পুরনো
 * সংখ্যার ভিত্তিতে একটা বৈধ অর্ডার হারিয়ে যেত।
 *
 * ── ওয়াটারমার্ক খতিয়ান থেকে, পণ্যের সারি থেকে নয় ───────────────────
 * মজুদ `products`-এ লেখা থাকে না; সেটা `stock_movements`-এর যোগফল।
 * তাই পণ্যের `updated_at` দেখলে সংখ্যাটা **নীরবে পুরনো** হয়ে যেত —
 * একই ফাঁদ [[CustomerDueSync]]-এর বকেয়ায়, আর একই সমাধান।
 */
final class StockOnHandSync implements SyncsToDevices
{
    public static function module(): string
    {
        return 'inventory';
    }

    public static function entityType(): string
    {
        return 'StockOnHand';
    }

    public static function requiredPermission(): string
    {
        return 'inventory.stock.view';
    }

    /** ফোন থেকে আসে না (`acceptsPush()` false) — লেখার চাবি নেই ([[SyncsToDevices::requiredPushPermission()]]) */
    public static function requiredPushPermission(): ?string
    {
        return null;
    }

    /**
     * @return list<SyncRecord>
     */
    public function pull(User $user, ?Carbon $since, int $limit, ?SyncPosition $after = null): SyncBatch
    {
        /*
         * পণ্য ধরে যোগফল, আর সেই সাথে শেষ নড়াচড়ার সময়।
         *
         * ── কেন [[StockService::statesForAll()]] ব্যবহার করা হয়নি ───
         * ওটা **সব** পণ্যের অবস্থা একসাথে গোনে, পাতা-ভাগ ছাড়া, আর
         * শেষ নড়াচড়ার সময় ফেরত দেয় না। ডেল্টা-সিঙ্কে দুইটাই লাগে,
         * তাই এখানে নিজের কোয়েরি — কিন্তু **অঙ্কটা হুবহু একই**
         * (floor − reserved − hold), যাতে ফোনের সংখ্যা আর পর্দার সংখ্যা
         * দুই রকম না হয়।
         *
         * ⚠️ `statesForAll()`-এর সংজ্ঞা বদলালে এটাও বদলাতে হবে। দুইটা
         * জায়গায় একই অঙ্ক — জেনেবুঝে, কারণ বিকল্পটা ছিল ওই পদ্ধতিটা
         * বদলানো, আর ওটা পাঁচটা পর্দা ব্যবহার করে।
         *
         * ── সংজ্ঞাটা বদলেছে, ৪ সেপ্টেম্বর ২০২৬ — আর এটা ইচ্ছাকৃতভাবে
         *    এখানে আসেনি ─────────────────────────────────────────────
         * Stock Placement দুইটা নতুন ঘর এনেছে (`unplaced`,
         * `unplaced_free`), আর `statesForAll()` এখন সেগুলোও ফেরত দেয়।
         * **এই কোয়েরিটা ওগুলো পাঠায় না, আর সেটা ঠিক আছে:**
         *
         * ⭐ ফোন `available = floor − reserved − hold` নিজে গোনে, আর
         * বসানো হয়নি এমন মাল `floor`-এ নেই — তাই **ফোনের সংখ্যা আপনা
         * থেকেই সঠিক**, আর মাঠের লোক এমন মাল বেচতে পারবেন না যা এখনো
         * কেউ বুঝে নেয়নি। ⓘ sync কোনো "মোট" পাঠায় না, পাঁচটা অবস্থা
         * পাঠায় — তাই কোথাও মাল উধাও দেখানোরও সুযোগ নেই।
         *
         * ⛔ ষষ্ঠ-সপ্তম কলাম পাঠানো মানে **ফোনের অ্যাপেও বদল**, আর ওটা
         * HP-র টিমের কাজ — তাদের সময়সূচি আমাদের হাতে নেই। *"মাঠের লোক
         * কি জানতে পারবেন গুদামে মাল বসার অপেক্ষায় আছে?"* — প্রশ্নটা
         * বৈধ, কিন্তু ওটা আলাদা কাজ, আর মালিকের সিদ্ধান্ত।
         */
        $rows = StockMovement::query()
            ->groupBy('product_id')
            ->selectRaw('
                product_id,
                COALESCE(SUM(floor_change), 0) as floor,
                COALESCE(SUM(reserved_change), 0) as reserved,
                COALESCE(SUM(hold_change), 0) as hold,
                COALESCE(SUM(free_change), 0) as free,
                COALESCE(SUM(free_reserved_change), 0) as free_reserved,
                MAX(created_at) as moved_at
            ')
            ->when($since !== null, fn ($q) => $q->havingRaw('MAX(created_at) > ?', [$since]))
            /*
             * ⭐ পরের পাতা — (শেষ নড়া, পণ্য) জোড়ার পর থেকে ([[SyncPosition]], গ১৮)। ⓘ দল-বাঁধা প্রশ্ন, তাই শর্তটা HAVING-এ,
             * [[SyncPosition::after()]]-এর একই যুক্তি — MAX(created_at) কখনো NULL নয় (দলে অন্তত একটা চলাচল থাকে)।
             */
            ->when($after !== null && $after->at !== null, fn ($q) => $q->havingRaw(
                '(MAX(created_at) > ? OR (MAX(created_at) = ? AND product_id > ?))',
                [$after->at, $after->at, $after->id],
            ))
            ->orderByRaw('MAX(created_at)')
            ->orderBy('product_id')
            ->limit($limit)
            // ⓘ যোগফলের সারি, মডেল নয় — toBase() কোম্পানির ছাঁকনি রেখেই (applyScopes) সাদা সারি দেয়, যাতে floor/moved_at সোজা পড়া যায়
            ->toBase()
            ->get();

        if ($rows->isEmpty()) {
            return SyncBatch::empty();
        }

        /*
         * পণ্যের বাইরের কী একবারে — সারি প্রতি একটা কোয়েরি নয়।
         *
         * ফোন কখনো ভেতরের ক্রমিক `id` দেখে না, তাই `public_id` লাগবেই;
         * লুপের ভেতরে খুঁজলে পাঁচশো সারিতে পাঁচশো কোয়েরি হত।
         */
        $publicIds = Product::query()
            ->whereIn('id', $rows->pluck('product_id')->all())
            ->pluck('public_id', 'id');

        $records = [];

        foreach ($rows as $row) {
            $publicId = $publicIds[(int) $row->product_id] ?? null;

            /*
             * পণ্যটা নরম-মোছা বা অন্য কোম্পানির — সারিটা বাদ।
             *
             * নীরবে বাদ দেওয়া এখানে ঠিক: চলাচলের সারি থেকে যায় (শুধু
             * যোগের খাতা), কিন্তু পণ্যটা আর এই কোম্পানির তালিকায় নেই।
             */
            if ($publicId === null) {
                continue;
            }

            $floor = (string) $row->floor;
            $available = bcsub(bcsub($floor, (string) $row->reserved, 4), (string) $row->hold, 4);

            $records[] = new SyncRecord(
                entityType: self::entityType(),
                entityId: (string) $publicId,
                payload: [
                    'productId' => (string) $publicId,

                    /*
                     * তিনটাই যায়, শুধু "available" নয়।
                     *
                     * সেলসম্যান যদি দেখেন তাকে ১০০ আছে অথচ বেচা যায়
                     * ৪০, তাঁর জানার অধিকার আছে বাকি ৬০ কোথায় —
                     * অর্ডারে ধরা, না আটকানো। শুধু একটা সংখ্যা পাঠালে
                     * তিনি ধরে নিতেন মাল নেই, আর দোকানে "স্টক নাই"
                     * বলে ফিরে আসতেন।
                     */
                    'floor' => $floor,
                    'reserved' => (string) $row->reserved,
                    'hold' => (string) $row->hold,
                    'available' => $available,
                    'freeAvailable' => bcsub((string) $row->free, (string) $row->free_reserved, 4),
                ],
                updatedAt: Carbon::parse((string) $row->moved_at),
            );
        }

        // ⚠️ "ভরা" আর শেষ অবস্থান **সারি** থেকে — মুছে ফেলা পণ্যের সারি উপরে বাদ পড়ে, রেকর্ড গুনলে পাতা কম দেখাত ([[SyncBatch]])
        $last = $rows->last();

        return SyncBatch::of($records, $rows->count(), $limit, SyncPosition::of((string) $last->moved_at, (int) $last->product_id));
    }

    public function acceptsPush(): bool
    {
        return false;
    }

    /**
     * মজুদ ফোন থেকে বদলানো যায় না।
     *
     * মজুদ কোনো নথি নয়, চলাচলের **যোগফল** — বদলাতে হলে একটা সমন্বয়
     * লাগে, আর সমন্বয় খতিয়ানে দাখিলা বসায় ([[StockAdjustmentService]])।
     * সেটা নেট ছাড়া করা যায় না, আর ২ সেপ্টেম্বর ২০২৬ থেকে বন্ধ মাসেও
     * নয় ([[StockService::move()]]-এর `assertOpen()`)।
     */
    public function apply(User $user, PushedChange $change): string
    {
        throw new SyncRejection(__('sync.not_allowed_offline', ['type' => self::entityType()]));
    }
}
