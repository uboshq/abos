<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\DealerScope;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\ViewedBranch;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Sales\Models\DeliveryChallan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * এই লটটা কাদের কাছে গেছে — রিকলের উত্তর।
 *
 * ── কেন এটা Sales-এ, Inventory-তে নয় ─────────────────────────────────
 * প্রথমে Inventory-তে লিখেছিলাম, কারণ প্রশ্নটা লট নিয়ে। কিন্তু উত্তরটা
 * **গ্রাহকের তালিকা**, আর গ্রাহক ও চালান দুইটাই Sales-এর জিনিস।
 * Inventory থেকে ওগুলোর নাম নিলে সীমানার পাহারা ধরত: module.php-তে
 * Inventory ঘোষণা করেছে সে master_data আর accounts-এর উপর দাঁড়ায়,
 * Sales-এর উপর নয়। উল্টো দিকে Sales আগে থেকেই Inventory-র উপর দাঁড়ায়,
 * তাই এখান থেকে দুই মডিউলের টেবিলই ছোঁয়া যায়।
 *
 * ── কেন চলাচল থেকে, বিক্রয়ের লাইন থেকে নয় ────────────────────────────
 * লট কোথায় গেছে সেটা লেখা আছে চলাচলের সারিতে — যেখানে FEFO সিদ্ধান্তটা
 * নিয়েছিল। লাইন থেকে গুনতে গেলে আজকের FEFO আবার চলত, আর উত্তরটা হত
 * "আজ হলে কোন লট যেত", অথচ প্রশ্ন "সেদিন কোন লট গিয়েছিল"।
 */
final class BatchTrace
{
    /**
     * লটটা কোন কোন চালানে গেছে, আর কার কাছে।
     *
     * @return Collection<int, \stdClass>  DB::table() rows
     */
    public function recipients(Batch $batch): Collection
    {
        return DB::table('inv_stock_movements as m')
            /*
             * টেবিলের নামটা মডেল থেকে, হাতে লেখা নয়।
             *
             * প্রথমে `sal_delivery_challans` লিখেছিলাম — যুক্তিসঙ্গত
             * অনুমান, কিন্তু ভুল; আসল নাম `sal_challans`। মডেলটাই
             * একমাত্র জায়গা যেখানে নামটা সত্যি।
             */
            /*
             * তিনটা উৎস, একটাই প্রশ্ন।
             *
             * বিক্রির মাল যায় `sales_challan` নামে, কিন্তু ফ্রি পরিমাণ
             * যায় `:free` আর উপহার `:gift` নামে। শুধু প্রথমটা ধরলে
             * যাঁরা ফ্রি বা উপহার পেয়েছেন তাঁরা তালিকার বাইরে থাকতেন —
             * আর তালিকাটা দেখে মনে হত সবাই ধরা পড়েছে। রিকলে ওটাই
             * সবচেয়ে বিপজ্জনক ভুল: একটা সম্পূর্ণ দেখতে অসম্পূর্ণ তালিকা।
             */
            ->join((new DeliveryChallan)->getTable().' as c', function ($join) {
                $join->on('c.id', '=', 'm.source_id')
                    ->whereIn('m.source_type', [
                        DeliveryChallan::STOCK_SOURCE,
                        DeliveryChallan::STOCK_SOURCE.':free',
                        DeliveryChallan::STOCK_SOURCE.':gift',
                    ]);
            })
            ->leftJoin('customers as cu', 'cu.id', '=', 'c.customer_id')
            ->where('m.company_id', CompanyContext::id())
            ->where('m.batch_id', $batch->id)

            // কেবল বেরিয়ে যাওয়া সারি, ফেরার সারি নয় — বিক্রির মাল
            // তাক থেকে যায়, ফ্রি ও উপহার নিজের ভাণ্ডার থেকে
            ->where(function ($q) {
                $q->where('m.floor_change', '<', 0)
                    ->orWhere('m.free_change', '<', 0);
            })

            /*
             * বাতিল হওয়া চালান বাদ।
             *
             * ── প্রথমে শুধু ঋণাত্মক সারি বাদ দিয়েছিলাম, আর সেটা যথেষ্ট
             *    ছিল না ─────────────────────────────────────────────
             * বাতিলে ABOS একটা উল্টো সারি লেখে (`:cancel`, ধনাত্মক),
             * মূল সারিটা মুছে দেয় না — খাতা মোছা হয় না, এটাই নিয়ম।
             * ফলে ঋণাত্মক সারিটা থেকেই যায়, আর তালিকায় এমন একজন
             * গ্রাহক থাকতেন যাঁর কাছে মালটা কখনো পৌঁছায়ইনি। রিকলে
             * তাঁকে ফোন করা হত, আর সত্যিকারের ক্রেতাদের তালিকাটাই
             * অবিশ্বাস্য হয়ে যেত।
             */
            ->where('c.status', '<>', DocumentStatus::CANCELLED)

            /*
             * ⛔ শাখার দেয়াল — চালানের শাখা ধরে, Sales অডিট ১০ অক্টোবর ২০২৬। ⚠️ আগে লট বাছলেই সব শাখার
             * চালান আর গ্রাহকের নাম-ফোন আসত — অন্য শাখার দোকানের তালিকা, যা এই মানুষের দেখার কথা নয়।
             */
            ->tap(fn ($q) => ViewedBranch::narrow($q, 'c.branch_id'))

            /*
             * ⛔ ডিলারের দেয়াল — দেয়ালের ভিতরের বিক্রয়কর্মী কেবল নিজের বাঁধা ডিলারের চালান দেখেন, ওয়েবের বাকি তালিকার মতো
             * (fe-র বিক্রয় ফাঁক ১৯, ২০ অক্টোবর ২০২৬; [[DealerScope::restrict()]]; [[TheLotRecallStaysBehindTheDealerWallTest]])।
             * ⚠️ আগে লট বাছলেই অন্য বিক্রয়কর্মীর দোকানের নাম আর ফোন আসত। ⓘ মালিক, ম্যানেজার, কাউন্টার — দেয়ালের বাইরে, সবাইকে দেখেন।
             */
            ->tap(fn ($q) => app(DealerScope::class)->restrict($q, 'c.customer_id'))
            ->orderByDesc('c.trx_date')
            ->orderByDesc('c.id')
            ->select([
                'c.id as challan_id',
                'c.document_no',
                'c.trx_date',
                'cu.name_en as customer_en',
                'cu.name_bn as customer_bn',
                'cu.id as customer_id',
                'cu.phone as customer_phone',
                /*
                 * ⛔ তাক থেকে যা গেল আর ফ্রি-ভাণ্ডার থেকে যা গেল, দুইটাই — Sales লাইন-ধরা নিরীক্ষা, ১৩ অক্টোবর ২০২৬। ⚠️ আগে কেবল
                 * তাক গোনা হত, তাই ফ্রি আর উপহারের সারি তালিকায় থাকত পরিমাণ ০ নিয়ে — রিকলে "কত মাল ফেরাতে হবে" ভুল।
                 */
                DB::raw('(CASE WHEN m.floor_change < 0 THEN -m.floor_change ELSE 0 END)'
                    .' + (CASE WHEN m.free_change < 0 THEN -m.free_change ELSE 0 END) as qty'),
            ])
            ->get();
    }

    /**
     * এখনো তাকে কতটা আছে — রিকলে যেটুকু আটকানো যাবে।
     *
     * গ্রাহকের কাছে চলে যাওয়া মাল ফেরত আনা যায় না, কিন্তু তাকেরটা
     * এখনই আটকানো যায়। দুইটা সংখ্যা আলাদা করে দেখানো হয়, কারণ দুইটার
     * করণীয় আলাদা: একটায় ফোন, অন্যটায় হাত।
     */
    public function onHand(Batch $batch): string
    {
        return $batch->balance();
    }
}
