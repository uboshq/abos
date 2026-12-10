<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Inventory\Models\Batch;
use Illuminate\Support\Facades\DB;

/**
 * একটা লটের সাথে কত ফ্রি এসেছিল — আর তাই কত ফ্রি দেওয়া যায়।
 *
 * ── ⭐ মালিকের নিয়ম, ২২ সেপ্টেম্বর ২০২৬ ─────────────────────────────
 * *"যে স্লট যেভাবে কেনা, সেইভাবে যাবে।"* ⓘ সরবরাহকারী যে অনুপাতে ফ্রি
 * দিয়েছেন, বিক্রিতেও সেই অনুপাত — **আর এক কার্টনও বেশি নয়।**
 *
 * ── ⓘ কেন অনুপাতটা পণ্যের নয়, লটের ─────────────────────────────────
 * একই পণ্য বহুবার কেনা হয়, আর প্রতিবার অনুপাত এক নাও হতে পারে:
 * জানুয়ারিতে ১০-এ ১, মার্চে ১২-এ ১, মে-তে কিছুই না।
 *
 * ⛔ পণ্যের গায়ে একটা সংখ্যা বসালে প্রশ্ন উঠত *"আজ কোনটা?"* — আর যে
 * উত্তরই বাছা হত, সেটা কোনো না কোনো দিন মিথ্যা হত। ⭐ লট ধরে হিসাব
 * করলে প্রশ্নটাই উবে যায়: **প্রতিটা কার্টন নিজের ইতিহাস নিজে বহন করে।**
 *
 * ── ⚠️ কোন ঘর দেখা হয়, আর কেন ─────────────────────────────────────
 * আসার সারিতে টাকার মাল বসে `unplaced_change`-এ আর ফ্রি মাল বসে
 * `unplaced_free_change`-এ — ক্রয়ের **তিনটা পথেই** (বিল · রসিদ ·
 * সরাসরি ক্রয়, শেষেরটা ভিতরে বিলের সেবাই ডাকে)।
 *
 * ⭐ গোনা হয় আসার উৎসগুলোর **নিট**, অপেক্ষার ঘর আর তাক মিলিয়ে (`unplaced + floor`, ফ্রিতে `unplaced_free + free`) —
 * Inventory অডিট ম৯, ৫ অক্টোবর ২০২৬।
 * ⛔ আগে কেবল ধনাত্মক অপেক্ষার সারি গোনা হত: বিল সম্পাদনায় আগের মাল উল্টে নতুন করে বসে, তাই আগেরটা আর নতুনটা দুটোই গোনা
 * হত — ১০০ + ১০ ফ্রি, সম্পাদনায় ফ্রি ৫: গোনা ২০০ আর ১৫ (৭.৫%), আসলে ৫%।
 * ⓘ বসানোর সারি (অপেক্ষা → তাক, একই উৎস-নামে) নিটে নিজেই শূন্য — তাই তাক মেলালেও একই মাল দুইবার গোনা হয় না। ক্রয় ফেরত
 * নিজের উৎস-নামে, এখানে পড়ে না — "কত এসেছিল" প্রশ্নের উত্তর সে বদলায় না।
 */
final class FreeRatio
{
    /**
     * ⓘ এই উৎসগুলো দিয়েই মাল **ঢোকে**। বিক্রয় বা বদলির সারি এখানে
     * গোনা হয় না — ওরা মাল সরায়, আনে না।
     *
     * ⭐ খোলা মজুদও (`opening`, সংশোধন `opening:corrected` লেজে নিটে মেলে) — মালিক, ৬ অক্টোবর ২০২৬: *"আদি কর্পোরেশন
     * (সুপার গ্রুপ)-এ ফ্রি দেওয়া যায় না — সর্বাধিক 0"*। ⛔ খোলা মজুদের কার্টে ফ্রি একই লটে বসে (17e93450), কিন্তু এখানে
     * উৎসটা ছিল না, তাই ১৯ কার্টন ফ্রি থাকা লটেও "যতটা ফ্রি এসেছিল" শূন্য গোনা হত আর কাউন্টার ফ্রি আটকাত।
     */
    /*
     * ⭐ লট-বাছাইও ([[StrandedStock]], `lot_assignment`) — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬, মজুদ ⓘ১৩
     * ([[LotsGivenLaterCountTheirFreeTest]])। ⛔ লট ধরার আগের মাল পরে লট পেলে তার কাগজ মাল আনে না, কেবল নাম বসায় — তবু এই
     * লটে মাল আর ফ্রি "আসে" ঐ সারি দিয়েই। বাদ পড়লে লটটার আসা শূন্য গোনা হত, আর কাউন্টার ফ্রি আটকাত। ⓘ লট-ছাড়া ঘরের বিয়োগের
     * সারিতে `batch_id` নেই, তাই লট ধরে গোনায় সে আসে না — দুইবার গোনার ভয় নেই।
     */
    private const ARRIVES_FROM = ['purchase_bill', 'purchase_receipt', \App\Modules\Inventory\Services\OpeningStockService::SOURCE_TYPE,
        StrandedStock::SOURCE_TYPE];

    /**
     * অনেক লটের অনুপাত একসাথে — কাউন্টারের লট-তালিকার জন্য, একটাই প্রশ্নে (মালিক, ৪ অক্টোবর ২০২৬:
     * লটের ঘরেই "২৪:১")। ⓘ নিয়মটা [[arrivedIn()]]-এর হুবহু, কেবল লট ধরে ভাগ করা।
     *
     * @param  list<int|string>  $batchIds
     * ⓘ চাবি লটের id (int) — PHP সংখ্যার মতো string চাবিকে এমনিতেই int বানায়, তাই আগের `array<string, …>` মিথ্যা বলত
     *   (phpstan level-1-এর ছাড়, DirectSaleOptions; ১০ ডিসেম্বর ২০২৬)
     *
     * @return array<int, array{paid: string, free: string}>
     */
    public function arrivedInMany(array $batchIds): array
    {
        if ($batchIds === []) {
            return [];
        }

        return DB::table('inv_stock_movements')
            ->where('company_id', CompanyContext::id())
            ->whereIn('batch_id', $batchIds)
            ->where(function ($q) {
                foreach (self::ARRIVES_FROM as $source) {
                    $q->orWhere('source_type', $source)
                        ->orWhere('source_type', 'like', $source.':%');
                }
            })
            ->groupBy('batch_id')
            ->selectRaw('batch_id')
            ->selectRaw('GREATEST(COALESCE(SUM(unplaced_change + floor_change), 0), 0) as paid')
            ->selectRaw('GREATEST(COALESCE(SUM(unplaced_free_change + free_change), 0), 0) as free')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->batch_id => [
                'paid' => (string) $row->paid,
                'free' => (string) $row->free,
            ]])
            ->all();
    }

    /**
     * কোম্পানির স্কিম — এই পণ্যটা **শেষবার যে কাগজে এসেছিল**, তাতে কত কেনা আর কত ফ্রি ("20 + 1")।
     *
     * ⭐ বিক্রয়ের কাউন্টারে পণ্য বাছলেই ফ্রি-র বাক্সে দেখায় (মালিক, ২৯ নভেম্বর ২০২৬: "বেশি দরকার তো সেলসে" —
     * ক্রয়ে চালান দেখে লেখা হয়, বিক্রিতে হাতে কাগজ থাকে না)। ⓘ লট-ধরা আর লট-ছাড়া দুই পণ্যেই চলে, কারণ লট নয়,
     * আসার কাগজ (উৎস) ধরে গোনা; নিয়ম [[arrivedIn()]]-এর হুবহু (কেনা = তাক + না-রাখা, ফ্রি = দুইয়ের ফ্রি অংশ)।
     * ⚠️ শেষবার ফ্রি না এলে free = 0 — পর্দা তখন কিছু দেখায় না, পুরনো কোনো স্কিম টেনে আনে না।
     *
     * @return array{paid: string, free: string}
     */
    public function lastArrival(int $productId): array
    {
        $arrival = function ($q) {
            foreach (self::ARRIVES_FROM as $source) {
                $q->orWhere('source_type', $source)
                    ->orWhere('source_type', 'like', $source.':%');
            }
        };

        $last = DB::table('inv_stock_movements')
            ->where('company_id', CompanyContext::id())
            ->where('product_id', $productId)
            ->where($arrival)
            ->whereRaw('(unplaced_change + floor_change) > 0')
            ->orderByDesc('id')
            ->first(['source_type', 'source_id']);

        if ($last === null) {
            return ['paid' => '0', 'free' => '0'];
        }

        $base = explode(':', (string) $last->source_type)[0];

        $row = DB::table('inv_stock_movements')
            ->where('company_id', CompanyContext::id())
            ->where('product_id', $productId)
            ->where('source_id', $last->source_id)
            ->where(fn ($q) => $q->where('source_type', $base)->orWhere('source_type', 'like', $base.':%'))
            ->selectRaw('GREATEST(COALESCE(SUM(unplaced_change + floor_change), 0), 0) as paid')
            ->selectRaw('GREATEST(COALESCE(SUM(unplaced_free_change + free_change), 0), 0) as free')
            ->first();

        return [
            'paid' => (string) ($row->paid ?? '0'),
            'free' => (string) ($row->free ?? '0'),
        ];
    }

    /**
     * এই লটে কত টাকার মাল আর কত ফ্রি এসেছিল।
     *
     * @return array{paid: string, free: string}
     */
    public function arrivedIn(Batch $batch): array
    {
        $row = DB::table('inv_stock_movements')
            ->where('company_id', CompanyContext::id())
            ->where('batch_id', $batch->id)

            /*
             * ⚠️ `:free` লেজটাও ধরতে হয়, তাই হুবহু মিল নয়।
             *
             * ⓘ ফ্রি মাল আসে নিজের উৎস-নামে (`purchase_bill:free`),
             * আর ওটা বাদ পড়লে প্রতিটা লটের ফ্রি শূন্য দেখাত — অর্থাৎ
             * গোটা নিয়মটাই নীরবে অকেজো থাকত।
             */
            ->where(function ($q) {
                foreach (self::ARRIVES_FROM as $source) {
                    $q->orWhere('source_type', $source)
                        ->orWhere('source_type', 'like', $source.':%');
                }
            })
            ->selectRaw('GREATEST(COALESCE(SUM(unplaced_change + floor_change), 0), 0) as paid')
            ->selectRaw('GREATEST(COALESCE(SUM(unplaced_free_change + free_change), 0), 0) as free')
            ->first();

        return [
            'paid' => (string) ($row->paid ?? '0'),
            'free' => (string) ($row->free ?? '0'),
        ];
    }

    /**
     * এই লট থেকে এতটা মাল গেলে সর্বোচ্চ কত ফ্রি দেওয়া যায়।
     *
     * ── ⭐ মালিকের তিনটা নিয়ম, তিনটাই এখানে ─────────────────────────
     * ① *"যে পণ্য কখনো ফ্রি আসেনি, তাতে ফ্রি দেওয়া যাবে না"* — লটে ফ্রি
     *   না এলে উত্তর শূন্য।
     * ② *"অনুপাতের বেশি নয়"* — এটাই সিলিং।
     * ③ *"ভাঙাতে ফ্রি না দেওয়াই ভালো"* — নিচের দিকে গোনা।
     *
     * ── ⚠️ কেন নিচের দিকে ──────────────────────────────────────────
     * প্রাপ্য ১.৫ কার্টন মানে দেড় কার্টন, আর **দেড় কার্টন ফ্রি দেওয়ার
     * কোনো বাস্তব রূপ নেই** — একটা কার্টন কেটে অর্ধেক দিলে সেটা আর ফ্রি
     * কার্টন থাকে না, খোলা মাল হয়ে যায়, আর মেয়াদ-ফেরত-গুদাম সব হিসাব
     * ঘেঁটে যায়।
     *
     * ⓘ মালিকের মূল নীতির সাথেও মেলে: *"কোনোভাবেই বেশি নয়।"*
     *
     * ── ⛔ আর এটা যা বলে **না** ────────────────────────────────────
     * ⚠️ এটা বলে *"নিয়মে কত পাওনা"*, *"ভাণ্ডারে আছে কি না"* নয়। ⓘ লটে
     * ফ্রি মাল ফুরিয়ে গেলে এই সংখ্যাটা তবু পাওনা দেখাবে — **দুইটা আলাদা
     * সীমা, আর যেটা ছোট সেটাই আসল।** ভাণ্ডারের দিকটা দেখে
     * [[Batch::freeBalance()]]।
     */
    public function allowedOn(Batch $batch, string $qty): string
    {
        $came = $this->arrivedIn($batch);

        if (bccomp($came['free'], '0', 4) <= 0 || bccomp($came['paid'], '0', 4) <= 0) {
            return '0';
        }

        if (bccomp($qty, '0', 4) <= 0) {
            return '0';
        }

        /*
         * ⓘ গুণ আগে, ভাগ পরে — উল্টো করলে অনুপাতটা আগে ভগ্নাংশ হয়ে
         * যেত আর গোল করতে গিয়ে সংখ্যাটা নড়ত। ⚠️ চার ঘর নিয়ে কাজ,
         * তারপর একবারই নিচের দিকে।
         */
        $earned = bcdiv(bcmul($qty, $came['free'], 8), $came['paid'], 8);

        return $this->downTo($earned);
    }

    /**
     * ⭐ আর কতটা নিলে **পরের** ফ্রি-টা পাওয়া যায় — মালিকের নির্দেশ,
     * ২৫ সেপ্টেম্বর ২০২৬।
     *
     * ── ⓘ তাঁর কথা ─────────────────────────────────────────────────
     * *"২৪ ctn e 1 ctn hole kew zodi 20 purches kore take warning
     * masses dibe but atkabe na"*।
     *
     * ── ⚠️ কেন সংখ্যাটা, শুধু "ফ্রি নেই" নয় ────────────────────────
     * ⛔ *"২৪ লাগে"* বললে বিক্রেতাকে নিজে বিয়োগ করতে হত, আর তিনি
     * গ্রাহকের সামনে দাঁড়িয়ে ওটা করেন না। ⭐ *"আর ৪ নিলে ১ ফ্রি"* —
     * এই সংখ্যাটা দিয়ে তিনি তখনই গ্রাহককে রাজি করাতে পারেন।
     *
     * ── ⓘ হিসাবটা এখানে, পর্দায় নয় ────────────────────────────────
     * ⚠️ অনুপাতের নিয়ম এই শ্রেণিতে। ⛔ পর্দায় আবার লিখলে একদিন দুইটা
     * আলাদা উত্তর দিত — আর পর্দারটা ভুল হলে কেউ টের পেত না, কারণ
     * সংখ্যাটা কেবল একটা পরামর্শ।
     *
     * @return string  আর কতটা লাগবে; অনুপাত না থাকলে `'0'`
     */
    public function shortOfNextFree(Batch $batch, string $qty): string
    {
        $came = $this->arrivedIn($batch);

        if (bccomp($came['free'], '0', 4) <= 0 || bccomp($came['paid'], '0', 4) <= 0) {
            return '0';
        }

        $earned = $this->allowedOn($batch, $qty);

        /*
         * পরের ফ্রি-টা যে পরিমাণে আসে: (পাওয়া + ১) × দাম-দেওয়া ÷ ফ্রি।
         *
         * ⓘ উপরের দিকে গোনা হয়, কারণ প্রশ্নটা *"কত হলে পাওয়া যাবে"* —
         * ⚠️ নিচে নামালে সংখ্যাটা এক কম বলত, আর বিক্রেতা ঐ পরিমাণে
         * নিয়ে দেখতেন ফ্রি আসেনি।
         */
        $need = $this->upTo(bcdiv(
            bcmul(bcadd($earned, '1', 4), $came['paid'], 8),
            $came['free'],
            8,
        ));

        $short = bcsub($need, $qty, 4);

        if (bccomp($short, '0', 4) <= 0) {
            return '0';
        }

        /*
         * ⚠️ পিছনের শূন্যগুলো কাটা — ⓘ পরিমাণ ভগ্নাংশেও হতে পারে
         * (আধা কেজি), তাই সোজা পূর্ণসংখ্যা করা যায় না। ⛔ কিন্তু
         * `'4.0000'` পর্দায় গেলে ছাপা হত *"আর ৪.০০০০ নিলে"*, আর
         * পাশের [[allowedOn()]] ফেরায় `'4'` — দুইটা যমজ পদ্ধতি দুই
         * আকারে ফেরালে পরের জন কোনটা কী তা মনে রাখতে বাধ্য হত।
         */
        return str_contains($short, '.')
            ? rtrim(rtrim($short, '0'), '.')
            : $short;
    }

    /**
     * উপরের দিকে গোনা — [[downTo()]]-র যমজ, একই কারণে হাতে লেখা।
     *
     * ⚠️ ফেরে **পূর্ণসংখ্যার লেখা** (`'4'`), দশমিকসহ নয় (`'4.0000'`) —
     * ⓘ `downTo()` যা ফেরায় হুবহু সেই আকার।
     *
     * ⛔ প্রথম লেখায় `bcadd(..., 4)` ছিল, আর সে `'4.0000'` ফেরাত।
     * অঙ্কটা ঠিকই ছিল, কিন্তু পর্দায় ছাপা হত *"আর ৪.০০০০ নিলে আরেকটা
     * ফ্রি"* — আর দুইটা যমজ পদ্ধতি দুই আকারে ফেরালে পরের জন কোনটা কী
     * তা মনে রাখতে বাধ্য হত।
     */
    private function upTo(string $value): string
    {
        $whole = $this->downTo($value);

        return bccomp($value, $whole, 8) === 0 ? $whole : $this->downTo(bcadd($whole, '1', 0));
    }

    /**
     * নিচের দিকে গোনা — bcmath-এ নিজের হাতে, কারণ সে গোল করে না কাটে।
     *
     * ⚠️ `floor()` ব্যবহার করা যেত না: ওটা float, আর টাকার মতো
     * পরিমাণেও float-এর গোলমাল একই — ০.৯৯৯৯৯৯৯ কে ১ ভেবে বসত।
     */
    private function downTo(string $value): string
    {
        $at = strpos($value, '.');

        return $at === false ? $value : substr($value, 0, $at);
    }
}
