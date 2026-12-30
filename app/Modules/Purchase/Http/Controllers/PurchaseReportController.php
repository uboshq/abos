<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Http\Controllers;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\MasterData\Models\PartyType;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\View\View;

/**
 * ক্রয়ের তিনটা রিপোর্ট, হিসাবের পর্দার ভিউ দিয়েই।
 *
 * ভিউটা ReportDefinition ছাড়া আর কিছু জানে না, তাই নতুন ভিউ লেখার মানে
 * হত একই টেবিল আবার লেখা (সেকশন ১৯.৮)।
 */
class PurchaseReportController extends Controller implements HasMiddleware
{
    /**
     * slug → [রিপোর্টের কী, যে চাবি লাগে]।
     *
     * ── চাবিটা এখানে কেন, রুটে নয় ────────────────────────────
     * আগে রুটটা সব স্লাগের জন্য একটাই চাবি চাইত: `purchase.report`।
     * তাতে নিষ্পত্তির সারিটা মেনুতে চাইত `purchase.settlement.view`, আর
     * রুট চাইত `purchase.report` — যাঁর একটা আছে অন্যটা নেই, তিনি
     * রোজ নিজের পর্দায় সারিটা দেখতেন আর ক্লিক করলে ৪০৩ পেতেন।
     * ধরেছে `TheMenuAsksWhatTheRouteAsksTest`।
     *
     * এখানে রাখার কারণ, রিপোর্টগুলো একটাই রুট ভাগ করে —
     * রুটে বসানো মানে প্রতিটা রিপোর্টের জন্য আলাদা রুট।
     *
     * @var array<string, array{key: string, permission: string}>
     */
    private const SLUGS = [
        'pending-orders' => ['key' => 'purchase.pending_orders', 'permission' => 'purchase.report'],

        // ⭐ কাগজের খাতা — রিপোর্ট সেন্টার ধাপ ৬ ([[PurchaseRegisterReports]])
        'register' => ['key' => 'purchase.register', 'permission' => 'purchase.report'],

        // ⭐ পরিশোধের সূচি — রিপোর্ট সেন্টার ধাপ ৪ ([[PaymentDueReport]])
        'payment-due' => ['key' => 'purchase.payment_due', 'permission' => 'purchase.report'],

        // ⭐ ক্রয় বিশ্লেষণ — রিপোর্ট সেন্টার ধাপ ৩ ([[PurchaseAnalysisReports]])
        'analysis' => ['key' => 'purchase.analysis', 'permission' => 'purchase.report'],
        'price-analysis' => ['key' => 'purchase.price_analysis', 'permission' => 'purchase.report'],
        // ⭐ দর চাওয়া ও কোটেশন ([[QuotationCompareReport]])
        'quotation-compare' => ['key' => 'purchase.quotation_compare', 'permission' => 'purchase.report'],
        'quotation-awards' => ['key' => 'purchase.quotation_awards', 'permission' => 'purchase.report'],
        // ⭐ চুক্তি বনাম কেনা ([[ContractUseReport]])
        'contract-use' => ['key' => 'purchase.contract_use', 'permission' => 'purchase.report'],
        'uninvoiced' => ['key' => 'purchase.uninvoiced', 'permission' => 'purchase.report'],
        'by-supplier' => ['key' => 'purchase.by_supplier', 'permission' => 'purchase.report'],

        /*
         * ⭐ তিনটা নতুন — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ তালিকাটা **স্পষ্ট**, নিয়ম দিয়ে বানানো নয় ('-' → '_')।
         * ⚠️ প্রথমবার ওটাই ভুলে গিয়ে রিপোর্ট তিনটা রেজিস্টার করা
         * হয়েছিল আর মেনুর সারিও বসেছিল, কিন্তু ক্লিক করলে ৪০৪ —
         * ⓘ কারণ রুটটা এই তালিকাটাই দেখে, রেজিস্ট্রি নয়।
         *
         * ⭐ স্পষ্ট তালিকার লাভটা এখানেই: চাবিটা প্রতি রিপোর্টে
         * আলাদা করে বলা যায়, আর মেনু ও রুট একই কথা বলে।
         */
        'match-exceptions' => ['key' => 'purchase.match_exceptions', 'permission' => 'purchase.report'],
        'price-history' => ['key' => 'purchase.price_history', 'permission' => 'purchase.report'],
        'supplier-performance' => ['key' => 'purchase.supplier_performance', 'permission' => 'purchase.report'],

        /*
         * দুইটাই ক্রয়মূল্য ও মার্জিন খুলে দেখায়, তাই নিজের চাবি।
         */
        'settlement' => ['key' => 'purchase.settlement', 'permission' => 'purchase.settlement.view'],
        'return-on-capital' => ['key' => 'purchase.return_on_capital', 'permission' => 'purchase.settlement.view'],
    ];

    public function __construct(
        private readonly ReportEngine $reports,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        /*
         * রুটে সবার জন্য একটা চাবি নেই — প্রতিটা স্লাগ নিজেরটা
         * চায়, `show()`-এ। `auth` রুট-গোষ্ঠীতেই আছে।
         */
        return [];
    }

    public function show(Request $request, string $slug): View
    {
        abort_unless(isset(self::SLUGS[$slug]), 404);

        $this->authorize(self::SLUGS[$slug]['permission']);

        $key = self::SLUGS[$slug]['key'];
        $definition = $this->reports->get($key);

        $result = $this->reports->run(
            $key,
            /*
             * ⭐ ঘরগুলো ঘোষণা থেকেই — ২১ সেপ্টেম্বর ২০২৬।
             *
             * ⛔ আগে এখানে একটা হাতে লেখা তালিকা ছিল, আর আটটা রিপোর্ট
             * কন্ট্রোলারে আটটা তালিকা এক ছিল না। ⚠️ ছয়টা `party_type_id`
             * পাঠাত না, অথচ রিপোর্টগুলো ছাঁকনিটা ঘোষণা করত আর পর্দায় ঘরটা
             * আঁকা হত — ব্যবহারকারী বেছে দিতেন আর কিছুই বদলাত না।
             *
             * ⓘ যে ঘোষণা থেকে ঘরটা আঁকা হয়, এখন সেখান থেকেই পড়া হয়।
             */
            $request->only($definition->requestKeys()),
            page: max(1, (int) $request->query('page', 1)),
            // ⭐ "সব শাখা"-তে শাখা ধরে ভাগ + সর্বমোট — ভাগ হবে কি না ইঞ্জিন ঠিক করে ([[ReportEngine::branchPlan()]])
            byBranch: true,
        );

        return view('accounts::report.show', [
            'menu' => $this->menu->forUser($request->user()),
            'slug' => $slug,
            'report' => $definition,
            'result' => $result,
            'branches' => $definition->hasFilter('branch')
                ? Branch::query()->active()->orderBy('name_en')->get()
                : collect(),
            'accounts' => collect(),
            /*
             * পক্ষের ধরনের ছাঁকনি — কেবল যে রিপোর্ট চেয়েছে তার জন্য।
             *
             * ঘোষণা না করলে তালিকাটা খালি যায়, আর পর্দা ঘরটাই আঁকে না।
             * সব রিপোর্টে জোর করে বসালে মজুদের রিপোর্টেও "পক্ষের ধরন"
             * ড্রপডাউন বসত, যেখানে প্রশ্নটার কোনো মানে নেই।
             */
            'partyTypes' => $definition->hasFilter('party_type')
                ? PartyType::query()->active()->orderBy('code')->get()
                : collect(),
        ]);
    }
}
