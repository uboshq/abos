<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\PackConversion;
use App\Modules\Inventory\Services\StockCountService;
use App\Modules\Inventory\Services\StockFacts;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Support\ProductListFilters;
use App\Modules\MasterData\Models\ReasonCode;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * মজুদের পর্দা — চারটা অবস্থা এক জায়গায়।
 *
 * এই একটা টেবিলই ব্যবহারকারীর আসল প্রশ্নের উত্তর: "কী কত আছে, আর তার
 * কতটা বেচা যাবে"। চারটা আলাদা পাতায় ভাগ করলে তিনটা খুলে মনে মনে বিয়োগ
 * করতে হত, আর সেটাই ভুলের জায়গা।
 */
class StockController extends Controller implements HasMiddleware
{
    use GrandTotals;
    use SortsLists;

    /**
     * ⭐ মজুদের সাতটা ঘর — চলাচলের টেবিলের কলাম ধরে, এক জায়গায়।
     *
     * ── ⛔ কেন একটা const, মন্তব্য নয় ──────────────────────────────────
     * এই নামগুলো দুইবার দরকার হয়: তালিকার `selectSub`-এ (পর্দায় দেখানোর
     * জন্য) আর "কিছু আছে কি" শর্তে ([[self::anyBoxIsNotEmpty()]])।
     * ⚠️ আগে শর্তটা নিজের মতো চারটা নাম লিখত আর `selectSub` সাতটা দেখাত।
     * ⓘ ফল: `reserved`, `free_reserved` বা `unplaced_free`-তে মাল থাকা
     * পণ্য শর্তের চোখে **শূন্য** — আর এখন যেহেতু শূন্য সারি লুকায়,
     * ঐ পণ্যটা তালিকা থেকেই হারিয়ে যেত। ⛔ ঠিক পুরনো অভিযোগটাই:
     * *"স্টক দেখাচ্ছে না"*।
     *
     * ⭐ *"দুইটা তালিকা মিলিয়ে রাখো"* লেখা একটা মন্তব্য যথেষ্ট নয় —
     * ওরা একদিন আলাদা হয়ে যায়, আর কিছুই লাল হয় না। তাই একটাই তালিকা।
     *
     * ⓘ `reserved` আর `free_reserved`-ও গোনা হয় (মালিকের সিদ্ধান্তের
     * সোজা মানে, ২৮ সেপ্টেম্বর): ধরা মালও গুদামের মাল।
     */
    public const BOXES = [
        'floor_change',
        'reserved_change',
        'hold_change',
        'free_change',
        'free_reserved_change',
        'unplaced_change',
        'unplaced_free_change',
    ];

    public function __construct(
        private readonly StockService $stock,
        private readonly MenuBuilder $menu,

        /*
         * ⓘ সমন্বয় এখন গণনার কাগজ দিয়ে যায় — তাতে সই চাওয়ার
         * একটা জায়গা তৈরি হয়, আর কে কেন করল তার একটা কাগজও।
         */
        private readonly StockCountService $counts,

        // পরিমাণ প্যাকে ভেঙে দেখানোর সিঁড়িটা এখান থেকে আসে
        private readonly PackConversion $packs,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:inventory.stock.view', only: ['index']),
            /*
             * ইস্যুর পর্দাটাও এখানে — আগে কোনো তালিকাতেই ছিল না।
             *
             * ফল: রুটে `can:` বসত না, তাই **যে কেউ লগইন করলেই** গুদাম
             * থেকে মাল বের করে দিতে পারতেন, আর সেটা সোজা খতিয়ানে বসত
             * (উপহার, মালিকের উত্তোলন, আপ্যায়ন)। মেনুর সারিটা ঠিকই
             * `inventory.stock.adjust` চাইত, তাই চাবি না থাকলে সারিটা
             * দেখাত না — কিন্তু ঠিকানাটা টাইপ করলেই পর্দা খুলে যেত।
             *
             * মেনু যা চায়, রুটও এখন তা-ই চায়। EveryRouteIsGuardedTest
             * এখন প্রতিটা রুট ধরে দেখে, তাই পরের পর্দাটা যোগ করার সময়
             * ভুলে গেলে টেস্ট ভাঙবে।
             */
            new Middleware('can:inventory.stock.adjust', only: [
                'adjust', 'storeAdjustment', 'issue', 'storeIssue',
            ]),
            new Middleware('can:inventory.stock.hold', only: ['storeHold', 'storeRelease']),
        ];
    }

    public function index(Request $request): View
    {
        $warehouse = $this->chosenWarehouse($request);
        // ⭐ ড্যাশবোর্ডের ঘর থেকে: সীমার নিচে, শূন্য, ঋণাত্মক (C-01, ৩০ ডিসেম্বর ২০২৬) — তখন শূন্য মালের পণ্যও তালিকায় থাকে
        $asked = $request->query('level');
        $level = is_string($asked) && in_array($asked, ['reorder', 'out', 'negative'], true) ? $asked : '';
        $stock = $level === '' ? $this->chosenStockFilter($request) : 'all';

        /*
         * চারটা অবস্থা কোয়েরির ভেতরেই, সারি প্রতি একটা করে নয়।
         *
         * প্রতিটা সারির জন্য statesFor() ডাকলে পঞ্চাশ পণ্যে পঞ্চাশটা কোয়েরি
         * হত। সরবরাহকারীর প্রদেয়েও একই ভুল একবার করা হয়েছিল।
         *
         * প্রথমে এখানে একটা আলাদা GROUP BY কোয়েরি ছিল, কিন্তু তাতে দুইটা
         * সমস্যা ছিল। এক, পাতায় পঞ্চাশটা পণ্য দেখালেও যোগফল আসত সব পণ্যের —
         * দশ হাজার পণ্যের গুদামে ওটা প্রতিবার দশ হাজার সারি টানত। দুই,
         * সংখ্যাগুলো কোয়েরির বাইরে থাকায় ওগুলো দিয়ে সাজানো যেত না, অথচ
         * "কোনটা ফুরিয়ে আসছে" প্রশ্নটাই এই পর্দার সবচেয়ে কাজের প্রশ্ন।
         *
         * সাব-সিলেক্ট করায় দুইটাই মেটে: যোগফল আসে শুধু দেখানো সারিগুলোর,
         * আর ORDER BY-তে ওগুলো ব্যবহার করা যায়। ইনডেক্সটা ঠিক এই কাজের
         * জন্যই — (company_id, product_id, warehouse_id)।
         */
        $query = Product::query()->soldInViewedBranch()
            ->search($request->query('q'))
            /*
             * ⛔ নিষ্ক্রিয় পণ্যও আসে — যদি তার গায়ে মাল থাকে।
             *
             * ── ⚠️ মালিক যা দেখেছেন, ২১ সেপ্টেম্বর ২০২৬ ─────────────
             * *"দুটো বিল, এটাও ইনভেন্টরিতে যাচ্ছে না"*। ⓘ কিন্তু গেছে:
             * PBL-0001 ৫৭৬ ইউনিট মেঝেতে বসিয়েছে, চালানে ২৪ গেছে, পড়ে
             * আছে ৫৫২। ⛔ পণ্যটা (`Cosmos 40gm`) নিষ্ক্রিয়, আর এখানে
             * শুধু `active()` থাকায় সারিটাই আসত না।
             *
             * ⭐ অর্থাৎ **গুদামে মাল, পর্দায় কিছু নেই** — আর টাকা ইতিমধ্যে
             * খরচ হয়ে গেছে। ⓘ ঠিক এই ভুলটার কথা
             * [[StockReports::stockSummary]]-তেও লেখা আছে: *"এভাবেই মাল
             * উধাও দেখায়"*। সেখানে সারাই হয়েছিল, এই পর্দায় হয়নি।
             *
             * ⚠️ নিষ্ক্রিয় করা মানে *"আর কিনব না"*, **কখনোই** *"যা আছে
             * তা ভুলে যাও"*। ⓘ তাই নিয়মটা এখন: সক্রিয়, **অথবা** এখনো
             * কিছু ধরে আছে। শূন্য হয়ে যাওয়া নিষ্ক্রিয় পণ্য আগের মতোই
             * তালিকার বাইরে — সেগুলো নিয়ে কারও কিছু করার নেই।
             */
            ->tap(fn (EloquentBuilder $q) => $this->applyStockFilter($q, $stock, $warehouse))
            ->tap(fn (EloquentBuilder $q) => app(StockFacts::class)->atLevel($q, $level))
            ->with('unit')
            ->select('inv_products.*')
            ->selectSub($this->sumOf('floor_change', $warehouse), 'floor_total')
            ->selectSub($this->sumOf('reserved_change', $warehouse), 'reserved_total')
            ->selectSub($this->sumOf('hold_change', $warehouse), 'hold_total')
            // ⓘ বিক্রয়যোগ্য একটাই সূত্রে — মেয়াদ পেরোনো লট বাদ ([[StockService::availableSql()]], মজুদ M27)
            ->selectSub($this->sumOf(StockService::availableSql(), $warehouse), 'available_total')
            // ⭐ কারও জন্য ধরা — "মজুদ ১০ · ধরা ২" (মালিক, MRG, ২০ ডিসেম্বর ২০২৬); আটকানোর ভেতরেরই একটা অংশ, আলাদা করে দেখানো
            ->selectSub($this->sumOf("CASE WHEN source_type = '".StockService::CUSTOMER_HOLD."' THEN hold_change ELSE 0 END", $warehouse), 'kept_total')

            /*
             * ⭐ ফ্রি মাল আলাদা — ১৮ সেপ্টেম্বর ২০২৬, মালিকের নির্দেশে।
             *
             * ── ⛔ অভিযোগটা ন্যায্য ছিল ──────────────────────────────
             * *"ইনভেন্টরিতে স্টক আলাদা ম্যানেজ হওয়ার কথা ছিল, কিন্তু
             * হচ্ছে না।"*
             *
             * ⓘ আর সবচেয়ে শেখার মতো ব্যাপারটা হলো — **হিসাবটা আগে
             * থেকেই আলাদা ছিল**। চলাচলের টেবিলে `free_change` ও
             * `free_reserved_change` কলাম দুইটা প্রথম দিন থেকে আছে,
             * [[StockService::statesForAll()]] ওগুলো গুনেও রাখত।
             *
             * ⛔ কেবল **এই পর্দাটা কোনোদিন জিজ্ঞেসই করেনি**। তাই ফ্রি
             * মাল গুদামে ঢুকত, খাতায় বসত, আর তালিকায় অদৃশ্য থাকত —
             * কোনো ত্রুটি ছাড়াই, কারণ কিছুই ভাঙেনি।
             *
             * ⚠️ ঠিক এই কারণেই ফ্রি-টা `floor`-এর সাথে যোগ করে দেখানো
             * হয় না: *"তাকে ১৬০"* আর *"তার ৪০টা ফ্রি"* দুইটা আলাদা
             * প্রশ্ন, আর একসাথে করলে লাভের হিসাব ভুল হত।
             */
            ->selectSub($this->sumOf('free_change', $warehouse), 'free_total')
            ->selectSub($this->sumOf('free_reserved_change', $warehouse), 'free_reserved_total')

            /*
             * ⭐ এসেছে কিন্তু বসেনি — ১৮ সেপ্টেম্বর ২০২৬।
             *
             * ── ⛔ এটা না থাকায় তালিকাটা মিথ্যা বলত ──────────────────
             * ক্রয় থেকে আসা মাল প্রথমে `unplaced` খোপে বসে, `floor`-এ
             * নয় ([[PurchaseBillService::bringInDirectLines]])। ⓘ কারণটা
             * সৎ: লরি থেকে নামা মাল আর তাকে তোলা মাল এক জিনিস নয়।
             *
             * ⚠️ কিন্তু এই পর্দা কেবল `floor` গুনত। ⛔ ফল: আজ পঞ্চাশ
             * কার্টন এল, আর মজুদের তালিকা **শূন্য** দেখাল — যতক্ষণ না
             * কেউ Stock Placement পর্দায় গিয়ে বসিয়ে আসেন। ⓘ মালিকের
             * *"স্টক দেখাচ্ছে না"* অভিযোগের একটা বড় অংশ এটাই।
             *
             * ⭐ এখন সংখ্যাটা দেখা যায়, আর দেখেই বোঝা যায় কাজটা বাকি।
             */
            ->selectSub($this->sumOf('unplaced_change', $warehouse), 'unplaced_total')
            ->selectSub($this->sumOf('unplaced_free_change', $warehouse), 'unplaced_free_total');

        /*
         * ⭐ দাম দুইটা কলামে — মালিকের নির্দেশ, ২৮ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ চাবি না থাকলে কোয়েরিতেই যোগ করা হয় না। ⓘ কেবল পর্দায় না
         * দেখালে সংখ্যাটা তবু ভিউ-তথ্যে থেকে যেত, আর একটা JSON রপ্তানি
         * বা ভবিষ্যতের কোনো পাতা ওটা নীরবে বের করে দিত।
         *
         * ⓘ চাবিটা নতুন নয় — `inventory.cost.view` আগে থেকেই আছে আর
         * `Product::purchase_price` ও `StockMovement::unit_cost` ওটাতেই
         * বাঁধা ([[module.php]]-র `sensitive_fields`)।
         *
         * ⚠️ স্তরগুলো কোম্পানির, গুদামের নয় — দাম গুদাম বদলালে বদলায় না
         * (মাইগ্রেশনের টীকা)। তাই এখানে গুদামের ছাঁকনি বসে না, আর
         * বসালে ভুল হত।
         */
        if ($this->maySeeCost($request)) {
            $query
                ->selectSub($this->layerSum('qty_remaining * unit_cost'), 'layer_value_total')
                ->selectSub($this->layerSum('qty_remaining'), 'layer_qty_total');
        }

        /*
         * ⭐ পণ্যের ছাঁকনি স্টকের তালিকাতেও — ব্র্যান্ড, ক্যাটাগরি, সাব-ক্যাটাগরি, রং, প্রস্তুতকারক, UOM, ধরন, ঠিক করা বাকি, ভ্যাট
         *   (মালিক, ২১ ডিসেম্বর ২০২৬; [[ProductListFilters]])। তালিকার নিজের ভাগ (স্টক, দাম, গুদাম) আগের মতো, তাই ওগুলো বাদ।
         */
        $productBase = fn () => Product::query()->soldInViewedBranch()->search($request->query('q'))
            ->tap(fn (EloquentBuilder $q) => $this->applyStockFilter($q, $stock, $warehouse))
            ->tap(fn (EloquentBuilder $q) => app(StockFacts::class)->atLevel($q, $level));
        $productSet = ProductListFilters::set($productBase, false, ['sale', 'cost', 'stock', 'warehouse', 'added', 'status', 'inactive']);
        $productSet->apply($query, $request);

        $sort = $this->applySort($query, $request, $this->sorts());

        /*
         * ⭐ সর্বমোট — ছাঁকা তালিকার সব পাতা মিলে (মালিক, ১ অক্টোবর ২০২৬; [[GrandTotals]])।
         * ⓘ মূল্য কেবল দাম দেখার চাবিতে — স্তরের ঘর দুইটা তখনই কোয়েরিতে থাকে।
         */
        $grand = $this->grandTotals($query, [
            'floor' => 't.floor_total',
            'reserved' => 't.reserved_total',
            'hold' => 't.hold_total',
            'available' => 't.available_total',
            'free' => 't.free_total',
            'free_available' => 't.free_total - t.free_reserved_total',
            'unplaced' => 't.unplaced_total',
            'unplaced_free' => 't.unplaced_free_total',
            // ⭐ বিক্রয় মূল্যে মজুদ — মজুদের মূল্যের একই পরিমাণ × পণ্যের বিক্রয়মূল্য (মালিক, ২০ ডিসেম্বর ২০২৬)
            'sale_value' => 'TRUNCATE((t.floor_total + t.unplaced_total) * COALESCE(t.sale_price, 0), 4)',
            // ⛔ মূল্যে কেবল কেনা মাল — ফ্রি মালের খরচ শূন্য, তার স্তরই নেই (গ১৯, Inventory অডিট, ৪ অক্টোবর ২০২৬)
        ] + ($this->maySeeCost($request) ? ['stock_value' => 'CASE WHEN t.layer_qty_total > 0 THEN TRUNCATE((t.floor_total + t.unplaced_total) * TRUNCATE(t.layer_value_total / t.layer_qty_total, 4), 4) ELSE 0 END'] : [])

        /*
         * ⭐ চালান হয়েছে, বিল হয়নি — তাক থেকে বেরিয়েছে, অথচ খরচ এখনো স্তরে আর মজুদের খাতে (বিলের দিনে বেরোয়)। পুরো-ERP অডিট,
         * মজুদ ⚠️৪; মালিকের "সব খোলা ভুল", ১০ অক্টোবর ২০২৬ ([[TheStockScreenSaysWhatLeftButIsNotBilledTest]])।
         * ⛔ আগে পর্দার মূল্য কেবল তাকের মাল গুনত, তাই খাতার মজুদ খাতের চেয়ে কম দেখাত — আর কেউ মেলাতে পারত না।
         * ⓘ (স্তরের পরিমাণ − তাক − বসেনি) × গড় দাম; মূল্য আর এই ঘর মিলে স্তরের মোট = খাতা। ⚠️ কেবল গোটা কোম্পানির দৃশ্যে:
         * স্তর কোম্পানির, তাক ছাঁকা — গুদাম বা এক শাখা বাছলে পার্থক্যে অন্য গুদামের মালও ঢুকত। নতুন খাত নয়, কেবল পড়া।
         */
        + ($this->maySeeCost($request) && $warehouse === null && Warehouse::idsInViewedBranch() === null
            ? ['not_billed_value' => 'CASE WHEN t.layer_qty_total > t.floor_total + t.unplaced_total THEN TRUNCATE((t.layer_qty_total - t.floor_total - t.unplaced_total) * TRUNCATE(t.layer_value_total / t.layer_qty_total, 4), 4) ELSE 0 END']
            : []));

        $products = $query->paginate(PerPage::of())->withQueryString();

        return view('inventory::stock.index', [
            'menu' => $this->menu->forUser($request->user()),
            'products' => $products,
            'grand' => $grand,

            /*
             * ⭐ প্রতিটা পণ্যের প্যাকের সিঁড়ি — পরিমাণ ভেঙে দেখানোর জন্য
             * (২০ সেপ্টেম্বর ২০২৬, মালিকের কথায়)।
             *
             * ⚠️ একবারেই সব পণ্যের, সারি ধরে নয় — পঞ্চাশ সারির পাতায়
             * পণ্যপ্রতি একটা কোয়েরি মানে পঞ্চাশটা কোয়েরি, আর ঠিক ওই
             * ভুলটাই একবার আদায়ের পর্দাকে ধীর করে দিয়েছিল।
             */
            'ladders' => $this->packs->laddersFor($products->getCollection(), packsOnly: true),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'warehouse' => $warehouse,
            'productFilters' => Panel::of($productSet, $productBase, $request),
            'productFilterKeys' => $productSet->keys(),
            'sort' => $sort,
            'sortOptions' => $this->sortLabels(),
            'q' => $request->query('q'),
            'stock' => $stock,

            /*
             * ⓘ দুইটা আলাদা প্রশ্ন, আর গুলিয়ে ফেললে পাহারাটাই ফাঁকা হয়ে
             * যেত: `maySeeCost` হলো **অনুমতি**, আর `showCost` হলো
             * ব্যবহারকারী এই মুহূর্তে দেখতে চান কি না।
             *
             * ⚠️ `showCost` কখনো অনুমতিকে ছাড়িয়ে যেতে পারে না — তাই
             * দুইটার `&&`, আর URL-এ `?cost=show` লিখে কেউ চাবি ছাড়া দাম
             * দেখতে পারেন না।
             */
            'maySeeCost' => $this->maySeeCost($request),
            'showCost' => $this->maySeeCost($request) && $request->query('cost') !== 'hide',
        ]);
    }

    /**
     * এক পণ্যের এক ধরনের চলাচলের যোগফল — সাব-সিলেক্ট হিসেবে।
     */
    /**
     * যে পণ্যগুলো এখনো কিছু ধরে আছে — নিষ্ক্রিয় হলেও।
     *
     * ⓘ চারটা ঘরই গোনা হয়: মেঝে, আটকানো, বসার অপেক্ষায়, আর ফ্রি।
     * ⚠️ কেবল `floor` দেখলে যে মাল সদ্য এসেছে অথচ কেউ গুদামে বসায়নি
     * (`unplaced`) সে আবার অদৃশ্য হত — একই ভুলের আরেক দরজা।
     *
     * ⓘ গুদামের ছাঁকনি এখানেও লাগে: নেত্রকোনার মাল দেখতে চাইলে
     * ময়মনসিংহের মজুদ এই পণ্যটাকে তালিকায় টেনে আনার কথা নয়।
     */
    /**
     * ⭐ শূন্য মজুদের পণ্য তালিকায় আসে না — মালিকের নির্দেশ, ২৮ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ কী ঘটত ─────────────────────────────────────────────────────
     * নিয়মটা ছিল *"সক্রিয়, **অথবা** এখনো কিছু ধরে আছে"*। ⓘ তাতে
     * নিষ্ক্রিয়-কিন্তু-মালসহ পণ্য ঠিকই আসত (ওটার জন্যই লেখা হয়েছিল),
     * ⚠️ কিন্তু **সক্রিয়-অথচ-শূন্য** পণ্যও আসত — আর একটা ডিপোর
     * তালিকায় ওগুলোই বেশি। ⛔ ফল: যে সারিগুলো নিয়ে আজ কারও কিছু করার
     * নেই, সেগুলোর ভিড়ে যেগুলো ফুরিয়ে আসছে তা চোখে পড়ত না।
     *
     * ── ⓘ তিনটা অবস্থা, একটা ছাঁকনি ───────────────────────────────────
     *   `holding` (ডিফল্ট) — সাতটা ঘরের একটাতেও কিছু আছে
     *   `zero`             — সাতটাই শূন্য, আর পণ্যটা সক্রিয়
     *   `all`              — আগের নিয়মটাই, হুবহু
     *
     * ⭐ `zero`-তে `active()` **রাখা হয়েছে**, আর সেটা ইচ্ছাকৃত: শূন্য
     * হয়ে যাওয়া নিষ্ক্রিয় পণ্য আগেও তালিকার বাইরে ছিল, কারণ ওগুলো নিয়ে
     * কারও কিছু করার নেই। ⚠️ ঐ পুরনো সিদ্ধান্তটা এই কাজে বদলানো হয়নি।
     */
    private function applyStockFilter(EloquentBuilder $query, string $stock, ?Warehouse $warehouse): void
    {
        $holding = $this->stillHoldingSomething($warehouse);

        match ($stock) {
            'zero' => $query
                ->active()
                ->whereNotIn('inv_products.id', $holding),

            'all' => $query->where(fn (EloquentBuilder $q) => $q
                ->active()
                ->orWhereIn('inv_products.id', $holding)),

            default => $query->whereIn('inv_products.id', $holding),
        };
    }

    /**
     * ⓘ অজানা মান ডিফল্টে পড়ে — URL-এ হাতে লেখা `?stock=abcd` যেন
     * নীরবে **সব** সারি না দেখায়।
     */
    private function chosenStockFilter(Request $request): string
    {
        $stock = PhoneInput::text($request, 'stock', 'holding');

        return in_array($stock, ['holding', 'zero', 'all'], true) ? $stock : 'holding';
    }

    private function stillHoldingSomething(?Warehouse $warehouse): Builder
    {
        return DB::table('inv_stock_movements')
            ->select('product_id')
            ->where('company_id', CompanyContext::id())
            ->when($warehouse, fn (Builder $q, Warehouse $w) => $q->where('warehouse_id', $w->id))
            ->tap($this->inViewedBranch(...))
            ->groupBy('product_id')
            ->havingRaw($this->anyBoxIsNotEmpty());
    }

    /**
     * "সাতটা ঘরের একটাতেও কিছু আছে" — SQL-এ, [[self::BOXES]] ধরে।
     *
     * ⓘ নামগুলো হাতে লেখা হয় না, কারণ এই তালিকাটা উপরের `selectSub`
     * গুলোর সাথে মিলতেই হবে। ⛔ আগে শর্তটা চারটা ঘর লিখত (মেঝে,
     * আটকানো, বসার অপেক্ষা, ফ্রি) আর `selectSub` সাতটা দেখাত — অর্থাৎ
     * পর্দায় সংখ্যা থাকা একটা পণ্য শর্তের চোখে শূন্য হতে পারত।
     */
    private function anyBoxIsNotEmpty(): string
    {
        return collect(self::BOXES)
            ->map(fn (string $c) => "COALESCE(SUM({$c}), 0) <> 0")
            ->implode(' OR ');
    }

    /**
     * খরচের স্তর থেকে একটা যোগফল — এই পণ্যের, এখনো পড়ে থাকা মালের।
     *
     * ⛔ `->sum()` নয়, `selectRaw` — Eloquent-এর যোগফল decimal কলামকে
     * ভাসমান সংখ্যা বানায়, আর টাকার ঘরে সেটা ঘরের নিয়মে নিষিদ্ধ।
     * ⓘ সাব-সিলেক্ট হওয়ায় পঞ্চাশ সারির পাতায় পঞ্চাশটা কোয়েরিও হয় না।
     */
    private function layerSum(string $expression): Builder
    {
        return DB::table('inv_cost_layers')
            ->selectRaw("COALESCE(SUM({$expression}), 0)")
            ->whereColumn('product_id', 'inv_products.id')
            ->where('company_id', CompanyContext::id())
            ->where('qty_remaining', '>', 0);
    }

    /** দাম দেখার চাবি আছে কি না — এক জায়গায়, কারণ তিন জায়গায় লাগে। */
    private function maySeeCost(Request $request): bool
    {
        return (bool) $request->user()?->can('inventory.cost.view');
    }

    private function sumOf(string $column, ?Warehouse $warehouse): Builder
    {
        return DB::table('inv_stock_movements')
            ->selectRaw("COALESCE(SUM({$column}), 0)")
            ->whereColumn('product_id', 'inv_products.id')
            ->where('company_id', CompanyContext::id())
            ->when($warehouse, fn (Builder $q, Warehouse $w) => $q->where('warehouse_id', $w->id))
            ->tap($this->inViewedBranch(...));
    }

    /**
     * ⭐ এক শাখা বাছা থাকলে কেবল সেই শাখার গুদামের মাল — মালিকের নির্দেশ, ১ অক্টোবর ২০২৬:
     * *"প্রতিটা শাখা পুরোপুরি আলাদা"*। ⓘ কাঁচা কোয়েরি, তাই গুদামের দেয়াল নিজে চলে না।
     */
    private function inViewedBranch(Builder $query): void
    {
        $ids = Warehouse::idsInViewedBranch();

        if ($ids !== null) {
            $query->whereIn('warehouse_id', $ids);
        }
    }

    /**
     * সাজানোর উপায়গুলো।
     *
     * ডিফল্ট "বিক্রয়যোগ্য কম আগে" — তালিকা খুলেই যেগুলো ফুরিয়ে আসছে
     * সেগুলো উপরে থাকে। নামে সাজালে প্রথম পাতায় কী থাকবে তা নির্ভর করত
     * বর্ণমালার উপর, আর যে পণ্যটা আজ শেষ হয়ে যাবে সেটা তিন নম্বর পাতায়
     * পড়ে থাকত।
     *
     * @return array<string, callable>
     */
    private function sorts(): array
    {
        // সাব-সিলেক্টের নাম দিয়েই সাজানো — ব্যবহারকারীর পাঠানো কোনো লেখা
        // এখানে পৌঁছায় না, শুধু এই ঘোষিত ছয়টা চাবির একটা
        $available = 'available_total';

        return [
            'available' => fn ($q) => $q->orderByRaw("{$available} asc")->orderBy('inv_products.name_en'),
            'available_desc' => fn ($q) => $q->orderByRaw("{$available} desc"),
            'floor_desc' => fn ($q) => $q->orderByRaw('floor_total desc'),
            'hold_desc' => fn ($q) => $q->orderByRaw('hold_total desc'),

            /*
             * ⭐ *"কোন পণ্যে সবচেয়ে বেশি ফ্রি পড়ে আছে"* — ১৮ সেপ্টেম্বর।
             *
             * ⓘ কলামটা দেখানোই যথেষ্ট নয়: ত্রিশ পাতার তালিকায় চোখে
             * খুঁজে বের করা যায় না। ⚠️ আর সাজানোর নামগুলো সাব-সিলেক্টের
             * নাম — ব্যবহারকারীর পাঠানো কোনো লেখা এখানে পৌঁছায় না।
             */
            'free_desc' => fn ($q) => $q->orderByRaw('free_total desc'),
            'name' => fn ($q) => $q->orderBy('inv_products.name_en'),
            'code' => fn ($q) => $q->orderBy('inv_products.code'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sortLabels(): array
    {
        return [
            'available' => __('inventory::sort.available_low'),
            'available_desc' => __('inventory::sort.available_high'),
            'floor_desc' => __('inventory::sort.floor_high'),
            'hold_desc' => __('inventory::sort.hold_high'),
            'free_desc' => __('inventory::sort.free_high'),
            'name' => __('inventory::sort.name'),
            'code' => __('inventory::sort.code'),
        ];
    }

    /** গণনা ও সমন্বয়ের পর্দা। */
    public function adjust(Request $request): View
    {
        return view('inventory::stock.adjust', [
            'menu' => $this->menu->forUser($request->user()),
            'products' => Product::query()->soldInViewedBranch()->active()->orderBy('name_en')->get(),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'reasons' => ReasonCode::query()
                ->inContext(ReasonCode::STOCK_ADJUSTMENT)
                ->active()->orderBy('code')->get(),
            'holdReasons' => ReasonCode::query()
                ->inContext(ReasonCode::HOLD)
                ->active()->orderBy('code')->get(),
            'stock' => $this->stock,
        ]);
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $data = $this->validatedMovement($request, ReasonCode::STOCK_ADJUSTMENT, 'counted');

        // ⭐ কোন ভাণ্ডার — দামি মাল, না ফ্রি (মজুদ ⚠️৬ক); না বললে দামি, আগের মতো
        $request->validate(['pool' => ['nullable', Rule::in(['paid', 'free'])]]);
        $free = $request->input('pool') === 'free';

        /*
         * ⭐ সমন্বয় এখন একটা গণনার কাগজ হয়ে যায় — ১৮ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ কেন লাগল ────────────────────────────────
         * মালিক বললেন সব জায়গায় অনুমোদন বসাতে। ⚠️ কিন্তু সমন্বয়
         * কোনো **কাগজ বানাত না** — সারিটা তৈরি হয় কাজটা হয়ে যাওয়ার
         * **পরে**, আর সই বসে এমন কাগজে যেটা আগে থেকে আছে।
         *
         * ── ⭐ সমাধান ─────────────────────────────────
         * প্রতিটা সমন্বয় এখন একটা **এক-সারির গণনা** হয়ে যায়:
         * কাগজটা তৈরি হয়, তারপর মেনে নেওয়া হয় — আর মেনে নেওয়ার
         * মুহূর্তেই সই চাওয়া হয়।
         *
         * ⓘ দুইটা লাভ একসাথে: অনুমোদনের জায়গা তৈরি হলো, আর
         * রাইট-অফের একটা নম্বরওয়ালা কাগজ রয়ে গেল — আগে কেবল
         * একটা স্টক সারি ছিল, যা দেখে কে কেন করল বলা যেত না।
         *
         * ⚠️ ছক না বসানো থাকলে আগের মতোই সাথে সাথে হয় — কেবল
         * একটা কাগজ বেশি তৈরি হয়।
         */
        $count = $this->counts->record([
            'kind' => $free ? StockCount::KIND_FREE : StockCount::KIND_COUNT,
            'warehouse_id' => $data['warehouse']->id,
            'count_date' => $request->input('trx_date'),
            'narration' => $request->input('narration'),
        ], [[
            'product_id' => $data['product']->id,
            'counted_qty' => PhoneInput::posted($request, 'counted'),

            /*
             * ⓘ লটের ঘরটা সারির সাথে যায়, কাগজের সাথে নয়।
             *
             * ⚠️ এখানে সারি একটাই, কিন্তু কাগজটা বহু-সারির — আর লট
             * পণ্যের জিনিস, কাগজের নয়।
             */
            'batch_no' => $request->input('batch_no'),
            'expiry_date' => $request->input('expiry_date'),
            // ⭐ পর্দার দর কাগজে যায় — অডিট ম১; ⛔ আগে যাচাই হয়েও পথে ফেলে দেওয়া হত। ⓘ ফ্রি মালের দাম নেই
            'unit_cost' => $free ? null : $request->input('unit_cost'),
        ]]);

        /*
         * ⛔ মেনে নেওয়া কেবল মেনে নেওয়ার চাবিতে — Inventory অডিট গ৬, ৪ অক্টোবর ২০২৬।
         * ⚠️ আগে এই পর্দা কেবল সমন্বয়ের চাবি দেখে নিজেই মেনে নিত, তাই গণনার আলাদা চাবিটা ("গুদামের লোক গোনেন,
         * মেনে নেন না") এখান দিয়ে এড়ানো যেত — গোনা ০ লিখলেই পুরো মজুদ ঘাটতি হয়ে খাতায়। ⓘ চাবি না থাকলে কাগজটা
         * খসড়া থাকে, আর যিনি পারেন তিনি গণনার পাতা থেকে মেনে নেন ([[StockCountPolicy::approve()]])।
         */
        if (! $request->user()->can('approve', $count)) {
            return back()->with('saved', __('inventory::message.adjust_waiting_for_approver', ['document' => $count->document_no]));
        }

        $this->counts->approve($count, $data['reason']);

        $difference = (string) ($count->lines->first()?->difference ?? '0');

        // মিলে গেলে কোনো সারি বসে না — আর সেটা ব্যবহারকারীকে বলা হয়,
        // নাহলে তিনি ভাবতেন সেভ হয়নি
        return back()->with('saved', bccomp($difference, '0', 4) === 0
            ? __('inventory::message.adjust_matched')
            : __('inventory::message.adjusted', [
                // ⛔ পরিমাণ, টাকা নয় — Money::format দুই ঘরে গোল করত, ১.২৫৫ কেজি দেখাত ১.২৬ (পুরো-ERP অডিট, ৬ অক্টোবর
                // ২০২৬, মজুদ ⓘ১৪; [[TheAdjustedMessageSaysTheQuantityTest]])
                'difference' => Money::quantity($difference),
            ]));
    }

    /**
     * বিক্রি ছাড়া মাল বের করে দেওয়ার পর্দা।
     *
     * সমন্বয়ের পর্দা থেকে আলাদা, কারণ প্রশ্নটাই আলাদা: ওখানে "গুনে কত
     * পেলাম", এখানে "কতটা দিয়ে দিলাম"। কারণটা বেছে নিলেই টাকাটা ঠিক
     * খাতে যায় — আপ্যায়ন খরচে, উপহার উপহারে, মালিকের ব্যবহার উত্তোলনে।
     */
    public function issue(Request $request): View
    {
        return view('inventory::stock.issue', [
            'menu' => $this->menu->forUser($request->user()),
            'products' => Product::query()->soldInViewedBranch()->active()->orderBy('name_en')->get(),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'reasons' => ReasonCode::query()
                ->inContext(ReasonCode::STOCK_ISSUE)
                ->active()->with('account')->orderBy('code')->get(),
            'stock' => $this->stock,
        ]);
    }

    public function storeIssue(Request $request): RedirectResponse
    {
        $data = $this->validatedMovement($request, ReasonCode::STOCK_ISSUE, 'qty');

        /*
         * ⭐ বের করা এখন একটা কাগজ, সইয়ের ধারায় — Inventory অডিট গ৫, ৪ অক্টোবর ২০২৬ ([[StockCountService::issue()]])।
         * ⓘ ছক চালু থাকলে কাগজটা সইয়ের অপেক্ষায়, শেষ সইয়ে নিজেই খাতায়; ছক বন্ধে আগের মতো এখনই।
         */
        [$paper, $held] = $this->counts->issue(
            product: $data['product'],
            warehouse: $data['warehouse'],
            qty: PhoneInput::posted($request, 'qty'),
            reason: $data['reason'],
            date: $request->input('trx_date'),
            narration: $request->input('narration'),
        );

        if ($held) {
            return back()->with('saved', __('inventory::message.issue_waiting_for_signature', ['document' => $paper->document_no]));
        }

        return back()->with('saved', __('inventory::message.issued', [
            'qty' => rtrim(rtrim(PhoneInput::posted($request, 'qty'), '0'), '.'),
            'reason' => $data['reason']->name(),
            'account' => $data['reason']->account?->label()
                ?? __('inventory::message.issue_no_account'),
        ]));
    }

    public function storeHold(Request $request): RedirectResponse
    {
        $data = $this->validatedMovement($request, ReasonCode::HOLD, 'qty');

        $this->stock->hold(
            product: $data['product'],
            warehouse: $data['warehouse'],
            qty: PhoneInput::posted($request, 'qty'),
            reason: $data['reason'],
            date: $request->input('trx_date'),
            narration: $request->input('narration'),
        );

        return back()->with('saved', __('inventory::message.held'));
    }

    /**
     * সাধারণ "ছাড়ো" — কেবল যা এই পর্দার আটকানো, আর যা ফিরে বিক্রয়যোগ্য হওয়ার মতো।
     *
     * ── ⛔ কী ভাঙা ছিল — অডিট গ১, ৪ অক্টোবর ২০২৬ ─────────────────────────
     * বোতামটা দেখত কেবল গুদামে মোট কত আটকানো; কেন আটকানো, দেখত না। পথে থাকা স্থানান্তরের মাল (`HOLD-TRN`)
     * বা পরিদর্শনে বাতিল মাল (`HOLD-REJ`) এখান দিয়ে ছেড়ে কাউন্টারে বেচা যেত।
     *
     * ── ⭐ এখন ─────────────────────────────────────────────────────────────
     * ⛔ `returns_to_stock = false` কারণ (বাতিল, নষ্ট) আর পথের কারণ এখানে চলে না — ওদের নিজের কাগজ আছে
     * (বিনাশ, ফেরত, স্থানান্তর পৌঁছানো বা বাতিল)। ⓘ সীমা কারণ আর লট ধরে ([[StockService::release()]])।
     */
    public function storeRelease(Request $request): RedirectResponse
    {
        $data = $this->validatedMovement($request, ReasonCode::HOLD, 'qty');

        if (! $data['reason']->returns_to_stock || $data['reason']->code === 'HOLD-TRN') {
            throw ValidationException::withMessages([
                'reason_code_id' => __('inventory::validation.release_not_from_here', ['reason' => $data['reason']->name()]),
            ]);
        }

        // ⓘ লট বললে সেই লটের আটকানো — লট-ধরা কোয়ারেন্টাইন পুনঃকাজে ছাড়ার জন্য; না বললে লট-ছাড়া আটকানো
        $request->validate([
            'batch_id' => ['nullable', 'integer',
                Rule::exists('inv_batches', 'id')->where('company_id', CompanyContext::id())],
        ]);

        $batch = $request->filled('batch_id') ? Batch::query()->findOrFail($request->integer('batch_id')) : null;

        if ($batch !== null && (int) $batch->product_id !== (int) $data['product']->id) {
            throw ValidationException::withMessages([
                'batch_id' => __('inventory::validation.release_lot_not_this_product', ['lot' => $batch->batch_no]),
            ]);
        }

        $this->stock->release(
            product: $data['product'],
            warehouse: $data['warehouse'],
            qty: PhoneInput::posted($request, 'qty'),
            reason: $data['reason'],
            date: $request->input('trx_date'),
            batch: $batch,
        );

        return back()->with('saved', __('inventory::message.released'));
    }

    /**
     * @return array{product: Product, warehouse: Warehouse, reason: ReasonCode}
     */
    private function validatedMovement(Request $request, string $context, string $qtyField): array
    {
        /*
         * exists নিয়মে company_id — গ্লোবাল স্কোপ ভ্যালিডেটরের কাঁচা
         * কোয়েরিতে কাজ করে না, তাই ওটা ছাড়া অন্য কোম্পানির পণ্যের id
         * পাঠিয়ে দেওয়া যেত।
         */
        $companyId = CompanyContext::id();

        $request->validate([
            'product_id' => ['required', 'integer',
                Rule::exists('inv_products', 'id')->where('company_id', $companyId)],
            'warehouse_id' => ['required', 'integer',
                Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'reason_code_id' => ['required', 'integer',
                Rule::exists('mdm_reason_codes', 'id')->where('company_id', $companyId)],
            $qtyField => ['required', 'numeric'],
            'trx_date' => ['nullable', 'date', 'before_or_equal:today'],
            'narration' => ['nullable', 'string', 'max:500'],

            /*
             * দর — কেবল গণনায় বেশি পাওয়া গেলে, আর তখন বাধ্যতামূলক।
             *
             * এখানে required করা যায় না, কারণ পাওয়া গেছে বেশি না কম
             * সেটা জানা যায় গোনার পর — তাক আর খাতার পার্থক্য দেখে।
             * পাহারাটা তাই সার্ভিসে, যেখানে পার্থক্যটা জানা।
             */
            'unit_cost' => ['nullable', 'numeric', 'min:0'],

            /*
             * লট — এখানেও ঐচ্ছিক, আর ঠিক দরের কারণেই।
             *
             * ⓘ লট লাগবে কি না তা জানা যায় গোনার পর — বেশি পাওয়া
             * গেলে লাগে, কম পাওয়া গেলে লাগে না। ⛔ পর্দায় `required`
             * বসালে ঘাটতির সময়েও একটা লট নম্বর চাওয়া হত, আর মানুষ
             * যা মনে আসে তাই লিখতেন।
             */
            'batch_no' => ['nullable', 'string', 'max:60'],
            'expiry_date' => ['nullable', 'date'],
        ]);

        $reason = ReasonCode::query()->findOrFail($request->integer('reason_code_id'));

        if ($reason->context !== $context) {
            abort(422, __('inventory::validation.wrong_reason_context'));
        }

        return [
            'product' => Product::query()->findOrFail($request->integer('product_id')),
            'warehouse' => Warehouse::query()->findOrFail($request->integer('warehouse_id')),
            'reason' => $reason,
        ];
    }

    private function chosenWarehouse(Request $request): ?Warehouse
    {
        $id = $request->integer('warehouse_id');

        // ০ বা অচেনা id মানে "সব গুদাম" — ভাঙা নয়
        return $id > 0 ? Warehouse::query()->find($id) : null;
    }
}
