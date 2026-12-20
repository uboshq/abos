<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Http\Controllers;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\CounterMode;
use App\Core\Support\Money;
use App\Core\Support\RoleLabel;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\NumberSeries;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Services\MoneyAccountRule;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\PackConversion;
use App\Modules\Inventory\Services\ProductImageService;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PaymentTerm;
use App\Modules\MasterData\Services\MethodFitsAccount;
use App\Modules\Purchase\Http\Requests\DirectPurchaseRules;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Purchase\Services\LastPaidRate;
use App\Modules\Purchase\Services\PurchaseLots;
use App\Modules\Purchase\Services\PurchaseSerials;
use App\Modules\Purchase\Services\SupplierPieceFile;
use App\Modules\Purchase\Services\UnloadingSplit;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Services\LabourCost;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * সরাসরি ক্রয় চালান — এক পর্দায় পুরো ঘটনা।
 *
 * বিক্রয়ের DirectSaleController-এর আয়না, শুধু দিকটা উল্টো: ওখানে মাল
 * বেরোয় আর টাকা আসে, এখানে মাল ঢোকে আর টাকা যায়। গড়নটা এক রাখা
 * হয়েছে ইচ্ছাকৃতভাবে — যিনি বিক্রয়ের পর্দা চালাতে জানেন তিনি এটাও
 * জানেন, নতুন করে শিখতে হয় না।
 */
class DirectPurchaseController extends Controller implements HasMiddleware
{
    /**
     * পুরো তালিকা পর্দায় পাঠানোর সীমা।
     *
     * এর বেশি পণ্য হলে ব্রাউজারে ধরানোর চেষ্টাই ভুল — তখন খোঁজাটা
     * সার্ভারে যাওয়াই ঠিক। সীমাটা বিক্রয়ের পর্দার মতোই।
     */
    private const INLINE_CATALOGUE_LIMIT = 2000;

    /**
     * এক অনুরোধে একবারই তোলা পণ্যের তালিকা।
     *
     * @var Collection<int, Product>|null
     */
    private ?EloquentCollection $products = null;

    public function __construct(
        private readonly DirectPurchaseService $purchases,
        private readonly SettingsService $settings,
        private readonly MenuBuilder $menu,
        private readonly LastPaidRate $lastPaid,
        private readonly PurchaseLots $lots,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:purchase.bill.create')];
    }

    public function create(Request $request): View
    {
        return view('purchase::direct.index', $this->screen($request, $this->warehouse($request)));
    }

    /**
     * ⭐ রিটেইল ক্রয় কাউন্টার — মালিকের ok করা নমুনার পর্দা ২ (১২ ডিসেম্বর ২০২৬, "ওকে, শুরু করো কাজ")।
     *
     * ⓘ নিজের পাকা-করার কোড নেই: জমা যায় এই কন্ট্রোলারেরই [[store()]]-এ, সারাংশ [[DirectPurchaseOverviewController]]-এ —
     * সই, দাম বসানো ([[SalesPriceSetter]]), IMEI ([[PurchaseSerials]]) সবই সরাসরি ক্রয়ের একই পথে। পর্দার তথ্যও একই ([[screen()]])।
     */
    public function counter(Request $request): View
    {
        $photos = Attachment::query()->where('source_module', ProductImageService::MODULE)->where('source_entity', ProductImageService::ENTITY)
            ->where('mime_type', 'like', 'image/%')->current()
            ->selectRaw('source_entity_id, count(*) as n')->groupBy('source_entity_id')->pluck('n', 'source_entity_id');

        // ⚠️ array_merge, `+` নয়: সরাসরি ক্রয়ের পর্দার `packs` (একক-তালিকা, সুইচ বন্ধে খালি) কাউন্টারের কার্টন-বারকোডকে ঢেকে দিত
        return view('purchase::counter.index', array_merge($this->screen($request, $this->warehouse($request)), [
            // ⓘ স্ক্যানের জন্য বারকোড আর "নম্বর ধরা পণ্য কি না" — সরাসরি ক্রয়ের তালিকায় এ দুটো নেই
            // ⭐ 12 Dec 2026 (নমুনা পর্দা 2): মডেল আর রং (`of`/`label`/`swatch`), আর ছবির সংখ্যা — ছবি নিজে আসে চাপলে
            'extras' => Product::query()->get(['id', 'barcode', 'track_serial', 'serial_kind', 'variant_of_id', 'variant_label', 'variant_swatch'])
                ->mapWithKeys(fn (Product $p): array => [(string) $p->id => [
                    'barcode' => (string) ($p->barcode ?? ''), 'track' => (bool) $p->track_serial,
                    // ⭐ নম্বরের ধরন — সিরিয়াল-পণ্যে পপআপ একটাই কলাম, IMEI-২ আর শেষ অঙ্কের যাচাই নেই (মালিক ১৭ ডিসেম্বর ২০২৬)
                    'kind' => $p->usesSerialOnly() ? 'serial' : 'imei',
                    'of' => $p->variant_of_id, 'label' => $p->variant_label, 'swatch' => $p->variant_swatch,
                    'photos' => (int) ($photos[$p->id] ?? 0),
                ]]),
            // ⭐ কার্টনের বারকোড (GTIN-14 / ITF-14) = পণ্যের প্যাক ([[ProductUnit]]): কোন পণ্য, কোন একক, কয় পিস
            'packs' => ProductUnit::query()->whereNotNull('barcode')->where('barcode', '!=', '')->where('is_active', true)
                ->get(['product_id', 'unit_id', 'factor', 'barcode'])
                ->mapWithKeys(fn (ProductUnit $u): array => [(string) $u->barcode => [
                    'product_id' => (int) $u->product_id, 'unit_id' => (int) $u->unit_id, 'factor' => (string) $u->factor,
                ]]),
            'priceNeedsSignature' => app(ApprovalEngine::class)->requires('purchase', 'bill', null, 'PurchaseBill'),
        ]));
    }

    /**
     * ⭐ পাতা খোলার পরে বানানো বা বদলানো পণ্য — কাউন্টারের তালিকায় জুড়তে (মালিক, ২১ ডিসেম্বর ২০২৬: "আরেক ট্যাবে প্রোডাক্ট অ্যাড
     *   করলাম … এই ট্যাবে সার্চ দিলাম তখন এটা আসতেছে না")। পর্দা ট্যাবে ফিরলে ডাকে ([[purchaseCounter]] `freshen`)।
     * ⓘ তালিকার সারি আর `extras` হুবহু [[counter()]]-এর একই নিয়মে; `since` = পর্দার শেষ খোঁজের সময় (সেকেন্ড), এক মিনিট ছাড়সহ।
     */
    public function counterFresh(Request $request): JsonResponse
    {
        $since = Carbon::createFromTimestamp(max(0, (int) $request->query('since', 0)))->subMinute();
        $warehouse = $this->warehouse($request);
        // ⓘ সরাসরি প্রশ্ন — শুরুর তালিকার ২,০০০-এর সীমার বাইরের নতুন পণ্যও আসে
        $fresh = Product::query()->soldInViewedBranch()->active()->with(['unit', 'tax'])
            ->where('updated_at', '>=', $since)->orderBy('name_en')->limit(500)->get();

        $cartons = UnloadingSplit::cartonFactors($fresh);
        $catalogue = $fresh->map(fn (Product $p) => $this->purchases->stockPanel($p, $warehouse) + [
            'track_batch' => (bool) $p->track_batch,
            'carton' => $cartons[(int) $p->id] ?? '1',
            'unload_rate' => $p->unload_rate === null ? null : (string) $p->unload_rate,
        ])->all();

        $extras = $fresh->mapWithKeys(fn (Product $p): array => [(string) $p->id => [
            'barcode' => (string) ($p->barcode ?? ''), 'track' => (bool) $p->track_serial,
            'kind' => $p->usesSerialOnly() ? 'serial' : 'imei',
            'of' => $p->variant_of_id, 'label' => $p->variant_label, 'swatch' => $p->variant_swatch,
            'photos' => 0,
        ]])->all();

        return response()->json(['catalogue' => $catalogue, 'extras' => (object) $extras, 'now' => now()->getTimestamp()]);
    }

    /**
     * ⭐ কাউন্টারে একটা পিস স্ক্যান — IMEI-এর শেষ অঙ্ক, আগে থেকে চালু কি না; নিয়ম [[PurchaseSerials::forLine()]]-এরই, পাকা করার
     * মুহূর্তে আবার দেখা হয় (এটা কেবল আগাম খবর)।
     */
    public function checkPiece(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'no' => ['required', 'string', 'max:64'],
            'no2' => ['nullable', 'string', 'max:64'],
            'kind' => ['nullable', 'in:serial,imei'],
        ]);

        $product = Product::query()->findOrFail((int) $data['product_id']);
        $seen = [];

        try {
            $pieces = app(PurchaseSerials::class)->forLine(
                $product, [['no' => $data['no'], 'no2' => $data['no2'] ?? null]], $data['kind'] ?? null, '1', '0', $seen,
            );
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['ok' => true, 'piece' => $pieces[0] ?? null]);
    }

    /**
     * ⭐ সাপ্লায়ারের IMEI-তালিকা সরাসরি Excel থেকে — পিসগুলো পর্দায় ফেরে, কাউন্টার CSV-র একই পথে বসায় ([[SupplierPieceFile]])।
     * ⓘ ফাইল কোথাও রাখা হয় না — পড়ে ফেলে দেওয়া।
     */
    public function piecesFromFile(Request $request): JsonResponse
    {
        // ⛔ নামের শেষ আর ভেতরের চেহারা দুটোই .xlsx — .xlsm (ম্যাক্রো) নামে ঢোকে না; ভেতরের VBA [[SupplierPieceFile]] আলাদা দেখে
        $only = __('purchase::counter.file_xlsx_only');
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:5120'],
            'product_id' => ['nullable', 'integer'],
        ], array_fill_keys(['file.required', 'file.file', 'file.extensions', 'file.mimes', 'file.max'], $only));

        // ⓘ সিরিয়াল-পণ্যের ফাইলে IMEI-২ কলাম থাকলেও নেওয়া হয় না
        $product = $request->filled('product_id') ? Product::query()->find((int) $request->input('product_id')) : null;
        $read = app(SupplierPieceFile::class)->read((string) $request->file('file')?->getRealPath(), (bool) $product?->usesSerialOnly());

        return response()->json([
            'pieces' => $read['pieces'],
            'skipped' => $read['skipped'],
            'note' => __('purchase::counter.file_read', ['n' => count($read['pieces']), 'skipped' => $read['skipped']]),
        ]);
    }

    /**
     * সরাসরি ক্রয় আর ক্রয় কাউন্টার — দুই পর্দার একই তথ্য।
     *
     * @return array<string, mixed>
     */
    private function screen(Request $request, ?Warehouse $warehouse): array
    {
        return [
            'menu' => $this->menu->forUser($request->user()),
            'products' => $this->catalogue($warehouse),
            'suppliers' => Supplier::query()->inViewedBranch()->active()->forPurchasing()->orderBy('name_en')->get(),

            // ⭐ খালি লট-ঘরের প্রস্তাব — খরচ হয় না, সংরক্ষণে কাগজের তারিখে বসে ([[PurchaseLots]], মালিক, ৫ অক্টোবর ২০২৬)
            'lotHint' => $this->lots->upcoming(Carbon::today()),

            /*
             * ── গুদাম বনাম তাক — দুইটা আলাদা প্রশ্ন ──────────────────
             *
             * মালিকের কথা (৫ সেপ্টেম্বর ২০২৬): *"ডিরেক্ট পারচেসে
             * ওয়্যারহাউস দিয়ে দাও... গোডাউনে যদি আরো ছোটখাটো প্লেসমেন্ট
             * (তাক) থাকে, সে প্লেসমেন্টে করবে। আর যদি শুধুমাত্র ছোট
             * দোকান হয়... একজনই দুইটা করতে পারবেন।"*
             *
             * ⭐ তাই দুইটা স্তর, দুই জায়গায়:
             *
             *   কোন গুদামে          → এখানেই, কাউন্টারে
             *   গুদামের ভিতরে কোথায় → Inventory ▸ Stock Placement
             *
             * ⚠️ মালটা তবু **"বসানো হয়নি"** অবস্থাতেই ঢোকে (`unplaced`,
             * দেখুন [[PurchaseBillService::bringInDirectLines()]]) —
             * অর্থাৎ গুদামে আছে, কিন্তু বিক্রয়যোগ্য নয়। ⓘ পর্দায় কথাটা
             * লেখা আছে, নাহলে কাউন্টারের লোক ভাবতেন মাল তাকে উঠে গেছে।
             *
             * ⓘ ছোট দোকানের জন্য দুইটা ধাপই একজনের — Placement পর্দায়
             * এক ক্লিকেই বসে যায়।
             */
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'warehouse' => $warehouse,
            'moneyAccounts' => $this->moneyAccounts(),

            /*
             * প্যাকের তালিকা — কন্ট্রোল প্যানেলের সুইচের পেছনে।
             *
             * ⓘ ডাকটা হুবহু `components/line-editor.blade.php`-এর, আর
             * সেটাই দরকার: দুই পর্দায় দুই নিয়ম হলে একই পণ্য সরাসরি
             * ক্রয়ে বাক্সে আর বিলে পিসে লিখতে হত।
             *
             * ⚠️ সুইচ বন্ধ থাকলে তালিকাটা খালি, আর পর্দায় একক ঘর দুইটা
             * রেন্ডারই হয় না — কোম্পানি প্যাকে কেনে না, তাই ঘরটাও নেই।
             */
            'packs' => $this->settings->enabled('inventory.pack_entry_enabled')
                ? app(PackConversion::class)->optionsFor($this->products())
                : [],

            /*
             * ⭐ কোন প্যাকটা আগে থেকে বসবে — মালিকের বাছাই, ধাপ ৫,
             * ২০ সেপ্টেম্বর ২০২৬। ⓘ পণ্যের ফর্মের "কাউন্টারে" রেডিও যা বলে,
             * কেবল সেটাই; কেউ না বাছলে আগের মতোই পণ্যের নিজের একক।
             */
            'packDefaults' => $this->settings->enabled('inventory.pack_entry_enabled')
                ? app(PackConversion::class)->defaultsFor($this->products(), 'counter')
                : [],

            /*
             * ⭐ কে মালটা বুঝে নিলেন — মালিকের ছবির `Received by`।
             *
             * ⓘ বাছার কিছু নেই, তাই ড্রপডাউনও নেই: যিনি পর্দাটা খুলেছেন
             * তিনিই বুঝে নিচ্ছেন। ⚠️ বাছতে দিলে একদিন অন্যের নাম বসত,
             * আর "কে বুঝে নিয়েছিল" প্রশ্নের উত্তরটা **ভুল** হত — খালি
             * থাকার চেয়েও খারাপ।
             */
            /*
             * ⓘ নামের সাথে ভূমিকাও — মালিক, ৬ সেপ্টেম্বর ২০২৬:
             * *"Received by: Al-Amin Shuvo (Owner)"*।
             *
             * ⚠️ একই নামে দুইজন থাকতে পারেন, আর *"কে বুঝে নিয়েছিল"*
             * প্রশ্নের উত্তরে ভূমিকাটা পার্থক্য গড়ে দেয়। ⓘ টপবার এই
             * একই নিয়মে লেখে (`getRoleNames()->first()`), তাই দুই
             * জায়গায় একই মানুষ একইভাবে লেখা থাকে।
             */
            'receivedBy' => (function () use ($request): string {
                $user = $request->user();

                if ($user === null) {
                    return '';
                }

                $role = $user->getRoleNames()->first();

                // ⓘ RoleLabel, সরাসরি `__()` নয় — অনুবাদ না পেলে `__()`
                // চাবিটাই ফেরত দেয়, আর কাস্টম রোলের কোনো অনুবাদ থাকে না
                return $role === null
                    ? $user->name
                    : $user->name.' ('.RoleLabel::for($role).')';
            })(),

            /*
             * ── ক্রয় চালানের পরের নম্বর — দেখানোর জন্য, খরচের জন্য নয় ──
             *
             * ⛔ `next()` ডাকলে **পাতা খোলামাত্র একটা নম্বর খরচ হয়ে যেত**,
             * কেউ শুধু দেখে চলে গেলেও। দিনের শেষে সিরিজে ফাঁক, আর নিরীক্ষায়
             * *"৪৭ নম্বর বিলটা কোথায়"* প্রশ্নের কোনো উত্তর নেই।
             *
             * ⭐ `preview()` কেবল পড়ে — তালা নেয় না, কিছু বাড়ায় না। আসল
             * নম্বরটা বসে সংরক্ষণের ট্রানজেকশনের ভেতরে।
             *
             * ⚠️ দুইজন একসাথে কাউন্টার খুললে দুইজনেই একই নম্বর দেখবেন, আর
             * সেটা ঠিক আছে: যিনি আগে সেভ করবেন তিনি ওটা পাবেন, পরেরজন
             * পরেরটা। ⓘ ভুল হত দেখানো নম্বরটাকে **প্রতিশ্রুতি** ভাবলে —
             * ওটা পূর্বাভাস।
             *
             * ⓘ বিক্রয়ের কাউন্টারে এই যন্ত্রটা ৩ সেপ্টেম্বর থেকে চলছে
             * ([[DirectSaleController::invoicePreview()]]); এখানে হুবহু সেটাই।
             */
            'billPreview' => $this->billPreview(),

            /*
             * ── কত দিনের বাকিতে — ছবির `CREDIT PERIOD` ────────────────
             *
             * ⓘ সারি, ধ্রুবক নয়: ক্রেতা নিজের শর্ত যোগ করতে পারবেন
             * (মালিকের স্থায়ী নিয়ম — যে তালিকা গ্রাহকভেদে বদলায় সেটা
             * সেটিংসের সারি)।
             *
             * ⚠️ পর্দা শর্তের আইডি সার্ভারে পাঠায় না, পাঠায় তার ফল —
             * `due_on` তারিখ। ⛔ আইডি রাখলে একদিন কেউ শর্তের দিনসংখ্যা
             * বদলাতেন, আর **গত বছরের বন্ধ বিলগুলোর পরিশোধের তারিখও
             * নীরবে সরে যেত**। ⓘ তারিখটা একটা ঘটনা, শর্তটা একটা নীতি।
             */
            'paymentTerms' => $this->paymentTerms(),

            /*
             * ── ঘরটা কোন মান নিয়ে খোলে ───────────────────────────────
             *
             * মালিকের নির্দেশ: *"by defolt Closing 3day thakbe"*।
             *
             * ⛔ **তিনটা কোডে লেখা নেই**, আর সেটাই মূল কথা: এক গ্রাহকের ৩,
             * আরেকজনের ৭। ⓘ মালিকের স্থায়ী নিয়ম — যে সংখ্যা গ্রাহকভেদে
             * বদলায় সেটা সেটিংসের সারি, কোডের ধ্রুবক নয়।
             *
             * ⚠️ `SettingsService::get()`-এর দ্বিতীয় প্যারামিটারটা তখনই
             * কাজে লাগে যখন কোম্পানি এখনো কিছু বসায়নি — অর্থাৎ ওটা
             * "বাক্স থেকে বের হওয়ার" মান, নিয়ম নয়। ⓘ কেউ Control
             * Panel-এ ৭ বসালে পর্দা পরদিনই ৭ খোলে, কোড না ছুঁয়ে।
             */
            'paymentTermDefault' => $this->paymentTermDefault(),

            /*
             * ── টাকা দেওয়ার উপায়গুলো ─────────────────────────────────
             *
             * তালিকাটা `mdm_payment_methods`-এর সারি, কোডের ধ্রুবক নয় —
             * ক্রেতা নিজের উপায় যোগ করতে পারবেন (মালিকের স্থায়ী নিয়ম)।
             *
             * ⚠️ `kind` ঘরটাই সেতু: পরিশোধের `instrument` ওই মানই নেয়
             * (cash · cheque · bank · mfs)। নতুন সারির `kind` চেনা
             * মানগুলোর একটা না হলে "কীভাবে দেওয়া হলো" ঘরটা খালি যাবে।
             *
             * ⓘ `accountId` থাকলে পর্দা খাতটা আগেই বসিয়ে দেয় — কাউন্টারে
             * প্রতিবার দুইটা ঘর ভরার বদলে একটা।
             */
            /*
             * ── কে মালটা আনল ─────────────────────────────────────────
             *
             * ⚠️ কেবল নাম লেখার একটা ঘর যথেষ্ট নয়। মালিকের কথা:
             * *"পরিবহনকারী মানে মাল আনার খরচ"* — অর্থাৎ ভাড়াটা তার
             * খাতায় দেনা হয়ে জমবে আর মাস শেষে মিটবে। নাম লেখা থাকলে
             * খতিয়ানই দাঁড়ায় না, আর *"এই পরিবহনকারীকে এই মাসে কত
             * দিলাম"* প্রশ্নের উত্তর থাকে না।
             *
             * ⓘ ছাঁকনিটা পক্ষের **ধরনের কোড** ধরে, নাম ধরে নয় — তাই এই
             * ফাইলে কোনো প্রতিষ্ঠানের নাম লেখা নেই, আর কোম্পানি চাইলে
             * ধরনটা নিজে বাড়াতে পারে। বিক্রয়ের দিকেও হুবহু এটাই।
             */
            'carriers' => Supplier::query()->inViewedBranch()
                ->active()
                ->whereHas('partyType', fn ($q) => $q->whereIn('code', ['TRANSPORT']))
                ->orderBy('name_en')
                ->get(['id', 'code', 'name_en', 'name_bn'])
                ->map(fn (Supplier $carrier): array => [
                    'id' => (string) $carrier->id,
                    'label' => $carrier->name(),
                ])
                ->values(),

            'depositMethods' => PaymentMethod::query()
                ->active()
                ->orderBy('code')
                ->get()
                ->map(fn (PaymentMethod $method): array => [
                    'id' => (string) $method->id,
                    'label' => $method->name(),
                    'accountId' => $method->account_id === null ? '' : (string) $method->account_id,
                    'needsReference' => (bool) $method->needs_reference,
                    'kind' => $method->kind,
                ])
                ->values(),

            /*
             * ঘরগুলোর সুইচ — বিক্রয়ের পর্দার মতোই (নিয়ম ৭)।
             *
             * ভ্যাটের চাবিটা master_data-র, purchase-এর নয়: ভ্যাট দেওয়া
             * বা না-দেওয়া পুরো প্রতিষ্ঠানের ব্যাপার, এক মডিউলের নয়।
             */
            'show' => [
                'free_qty' => $this->settings->get('purchase.field_free_qty', true),
                'line_discount' => $this->settings->get('purchase.field_line_discount', true),
                'vat' => $this->settings->get('purchase.vat_enabled', false),
            ],

            // ⭐ আনলোডিং খরচ — সরাসরি ক্রয়েও বাধ্যতামূলক (মালিক, ১৮ নভেম্বর ২০২৬: "ওকে"; [[LabourCost]], [[UnloadingSplit]])
            'labourTills' => app(LabourCost::class)->cashTills(),
            'labourContractors' => app(LabourCost::class)->contractors(),
            'unloadRate' => UnloadingSplit::rate(),
            // ⓘ "＋ নতুন ঠিকাদার" — সেবাদাতার ফর্ম, নতুন ট্যাবে (হাম্মালি ঠিকাদার = সেবাদাতা, ধরন LABOUR)
            'newContractorUrl' => route('supplier.create', ['kind' => 'service']),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();

        $data = $request->validate(
            DirectPurchaseRules::store($companyId, $request->all()),
            DirectPurchaseRules::messages(),
        );

        /*
         * ⛔ টাকা আসে কেবল টাকার খাত থেকে — ২৭ সেপ্টেম্বর ২০২৬ (abos-10 যা পেয়েছেন)।
         *
         * ⓘ উপরের `exists` কেবল বলে খাতটা এই কোম্পানির। তাই খরচের খাত থেকেও
         * "পরিশোধ" বসত — দেনা কমত অথচ টাকা বেরোত না, আর খরচ উল্টো দিকে সরে লাভ
         * বাড়াত। নিয়ম এক জায়গায় ([[MoneyAccountRule]]), বার্তা ঠিক ঐ সারির নামে।
         */
        $money = app(MoneyAccountRule::class);

        foreach ($data['deposits'] ?? [] as $i => $row) {
            $account = $money->assert((int) $row['account_id'], field: 'deposits.'.$i.'.account_id');

            // ⛔ আর পদ্ধতির সাথে মেলে — "নগদ" পদ্ধতিতে বিকাশ থেকে নয় ([[MethodFitsAccount]], কাউন্টারের হুবহু)
            app(MethodFitsAccount::class)->assert(
                $account,
                PaymentMethod::query()->find($row['payment_method_id'] ?? null),
                'deposits.'.$i.'.account_id',
            );
        }

        if (filled($data['paid_from_account_id'] ?? null)) {
            $money->assert((int) $data['paid_from_account_id'], field: 'paid_from_account_id');
        }

        /*
         * ⓘ পর্দার `bill_no` সেবায় যায় `document_no` হয়ে — দুই নামের
         * সেতুটা এখানেই, আর কেবল এখানেই।
         */
        $data['document_no'] = $data['bill_no'] ?? null;

        /*
         * ⭐ অনুমোদনে আটকালে সোজা খসড়াটার কাছে — ১৯ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ মালিকের অভিযোগ: *"অনুমোদনে গেলে ক্রয়ের পর বিলটা হারিয়ে যায়।"*
         * ⓘ বিলটা আর মোছে না (খসড়া হয়ে থাকে), কিন্তু পর্দা ফিরে যেত
         * এই ভরা ফর্মেই — লাল বার্তা, খসড়াটার কোনো লিংক ছাড়া।
         *
         * ⚠️ আর ভরা ফর্মে আবার সেভ চাপলে **দ্বিতীয় একটা খসড়া** তৈরি হওয়ার
         * ঝুঁকি ছিল। ⭐ এখন মানুষ সোজা খসড়া বিলের পাতায় যান — নম্বরটা
         * চোখের সামনে, আর সই হলে ওখানেই "নিশ্চিত" বোতাম।
         *
         * ⓘ কেবল [[HeldForApproval]] ধরা হয়। ⛔ বাকি সব যাচাইয়ের ভুল
         * (নকল নম্বর, সারি নেই …) আগের মতোই ফর্মে ফেরে — ওগুলো সারাতে
         * ফর্মটাই লাগে।
         */
        // ⭐ দোকানের কাউন্টার থেকে এলে বিলটা রিটেইলের "সরাসরি ক্রয়"-এর তালিকায়, নইলে "সরাসরি মাল গ্রহণ"-এর (১৬ ডিসেম্বর ২০২৬)
        $data['entry_channel'] = $request->input('from') === 'pos' ? 'store_counter' : 'direct';

        try {
            $result = $this->purchases->complete($data, $data['lines'], $data['gifts'] ?? []);
        } catch (HeldForApproval $held) {
            return redirect()
                ->route('purchase.bill.show', $held->document->getKey())
                ->with('saved', __('purchase::message.direct_held', [
                    'no' => $held->document->getAttribute('document_no'),
                ]))
                ->withErrors($held->errors());
        }

        // ⭐ কাউন্টার মোড — ট্যাব খোলা থাকে, নতুন খালি বিল; উপরে "জমা হয়েছে" আর ছাপার বোতাম (মালিক, ২৬ নভেম্বর ২০২৬; [[CounterMode]])
        if ($request->boolean(CounterMode::PARAM)) {
            $bill = $result['bill'];

            // ⓘ রিটেইল ক্রয় কাউন্টার থেকে এলে সেখানেই ফেরে ([[counter()]])
            $back = $request->input('from') === 'pos' && Route::has('pos.purchase')
                ? redirect()->route('pos.purchase')
                : redirect()->route('purchase.direct.create', [CounterMode::PARAM => 1]);

            return $back
                ->with('counter_done', [
                    'no' => (string) $bill->document_no,
                    'party' => (string) ($bill->supplier?->name() ?? ''),
                    'total' => Money::format((string) $bill->total),
                    'view' => route('purchase.bill.show', $bill->id),
                    'print' => route('purchase.print.bill', $bill->id),
                ]);
        }

        return redirect()
            ->route('purchase.bill.show', $result['bill']->id)
            ->with('saved', __('purchase::message.direct_done', [
                'no' => $result['bill']->document_no,

                /*
                 * ⭐ সংখ্যা, বাক্য নয়।
                 *
                 * ⓘ *"৩০টা বসানোর অপেক্ষায়"* পড়ে মানুষ ক্লিক করেন;
                 * *"মাল ঢোকে বসানো হয়নি অবস্থায়"* পড়ে কেউ কিছু করেন না।
                 *
                 * ⚠️ ফ্রি পরিমাণও গোনা হয় — ওটাও একই লরিতে এসেছে আর
                 * ওটাও তাকে ওঠেনি। ⛔ বাদ দিলে সংখ্যাটা কম বলত, আর
                 * বসানোর পর্দায় গিয়ে মানুষ বেশি মাল দেখে অবাক হতেন।
                 *
                 * ⓘ লেজের শূন্যগুলো ছেঁটে ফেলা হয়: বাক্যটা মানুষ পড়ে,
                 * আর মানুষ *"১২"* লেখে, *"12.0000"* নয়। ⚠️ ভগ্নাংশ
                 * থাকলে সেটা থাকে — ২.৫ কেজি ২.৫-ই।
                 */
                'qty' => $this->plainQty($result['bill']->lines->reduce(
                    fn (string $sum, $line) => bcadd(
                        bcadd($sum, (string) $line->qty, 4),
                        (string) $line->free_qty,
                        4,
                    ),
                    '0',
                )),
            ]));
    }

    /**
     * এই সরবরাহকারীর কাছ থেকে গতবারের দরগুলো।
     *
     * ── কেন পাতার সাথে যায় না ───────────────────────────────────────
     * সরবরাহকারী বাছা হয় পাতা খোলার পরে, আর বাছাই বদলালে পুরো তালিকাটা
     * বদলে যায়। পাতার সাথে পাঠাতে হলে **সব** সরবরাহকারীর **সব** পণ্যের
     * দর পাঠাতে হত — হাজার হাজার সারি, যার একজনেরটা ছাড়া বাকি সব
     * অপ্রয়োজনীয়।
     *
     * ── ⚠️ সরবরাহকারীটা এই কোম্পানিরই কি না ─────────────────────────
     * রুট-বাঁধাই আইডি ধরে তুলে আনে, আর আইডিটা আসে ঠিকানা থেকে।
     * `Supplier` কোম্পানির ছাঁকনির নিচে থাকলেও প্রশ্নটা এখানে হাতে
     * দেখা হয়, কারণ **নীরব ভুলটা বেশি খরচের**: অন্য কোম্পানির দর দেখে
     * ফেলা মানে ব্যবসার গোপন কথা ফাঁস, আর সেটা কোনো ত্রুটি ছাড়াই ঘটত।
     */
    public function lastRates(Supplier $supplier): JsonResponse
    {
        abort_if($supplier->company_id !== CompanyContext::id(), 404);

        return response()->json([
            'rates' => $this->lastPaid->forSupplier((int) $supplier->id),

            /*
             * ⭐ ── আগের বকেয়া — এই দরজা দিয়েই, নতুন কোনোটা নয় ──────────
             *
             * পর্দাটা সরবরাহকারী বাছলেই এটাকে ডাকে, **আর যাচাই ব্যর্থ হয়ে
             * পাতা ফিরে এলেও** (`init()`-এ আবার ডাকা হয়)। ⓘ অর্থাৎ
             * দুইটা প্রবেশপথই আগে থেকে ঢাকা — নতুন একটা endpoint বানালে
             * দ্বিতীয়টা ঢাকতে ভুলে যাওয়ার সম্ভাবনা ছিল।
             *
             * ⚠️ **তালিকার সাথে পাঠানো হয় না, আর সেটা ইচ্ছাকৃত:** পাতা
             * খোলার সময় প্রতিটা সরবরাহকারীর বকেয়া গুনলে দুই হাজার সারিতে
             * দুই হাজার হিসাব হত, অথচ ব্যবহারকারী একজনকেই বাছেন।
             *
             * ⛔ **সংখ্যাটা "আজ পর্যন্ত", আর এই পর্দায় সেটাই "আগের
             * বকেয়া"** — কারণ এখানে কেবল নতুন বিল হয় (`create`/`store`),
             * আর খসড়া বিল খতিয়ানে বসেই না। ⚠️ যেদিন এই পর্দায় পুরনো বিল
             * সম্পাদনা করা যাবে, সেদিন `payable($upto)` লাগবে — নাহলে
             * বিলটা নিজেকে গুনত আর `DUE` দ্বিগুণ দেখাত।
             *
             * ⓘ ঋণাত্মক মানে অগ্রিম — পর্দা লেবেলটাই বদলে দেয়।
             */
            'due' => Money::jsonNumber($supplier->payable(), 4),

            /*
             * ⭐ ক্রেডিট লিমিট আর "আর কত টাকার বিল করা যাবে" — সরবরাহকারীর ঘরে (মালিক, ২৬ নভেম্বর ২০২৬, নমুনা v8)।
             * ⓘ ঘর = লিমিট − (দেনা + বিল-না-আসা মাল), [[Supplier::isOverTheirLimit()]]-এর একই মাপ; লিমিট শূন্য = সীমা নেই।
             */
            'limit' => Money::jsonNumber((string) $supplier->credit_limit, 4),
            'room' => bccomp((string) $supplier->credit_limit, '0', 4) === 0
                ? null
                : Money::jsonNumber(bcsub((string) $supplier->credit_limit, bcadd($supplier->payable(), $supplier->goodsNotBilled(), 4), 4), 4),
        ]);
    }

    private function warehouse(Request $request): ?Warehouse
    {
        $chosen = $request->integer('warehouse_id');

        /*
         * ── কোনটা আগে থেকে বসানো থাকবে ──────────────────────────────
         *
         * মালিকের কথা (৫ সেপ্টেম্বর ২০২৬): *"warehouse by defolt purches e
         * boslo, placement se approval er por dekhe dekhe korlo"* —
         * অর্থাৎ ঘরটা ভরা অবস্থায় খোলে, আর কাউন্টারে প্রতিবার একটা
         * ড্রপডাউন কম খুলতে হয়। ⓘ ডিফল্ট মানে **প্রস্তাব**, তালা নয় —
         * ব্যবহারকারী বদলাতে পারেন।
         *
         * ⛔ ডিফল্ট বসানো না থাকলে **নীরবে প্রথম গুদামটা নেওয়া হয় না**,
         * আর এখানে আগে ঠিক সেটাই হত (`orderBy('code')->first()`)। ⚠️ ওই
         * নীরবতার দাম: মাল ভুল গুদামে বসত, কোনো ত্রুটি ছাড়াই, আর ধরা
         * পড়ত মাস শেষে মজুদ মেলানোর সময় — যখন আর কোন চালানটা ভুল ছিল
         * তা বলা যায় না। ⓘ এখন ঘরটা খালি থাকে আর পর্দা কারণসহ বলে
         * কোথায় গিয়ে ঠিক করতে হবে।
         */
        return $chosen > 0
            ? Warehouse::query()->find($chosen)
            : Warehouse::query()->active()->where('is_default', true)->first();
    }

    /**
     * পর্দার পণ্য তালিকা — মজুদ ও শেষ দর সহ।
     *
     * @return array<int, array<string, mixed>>
     */
    private function catalogue(?Warehouse $warehouse): array
    {
        /*
         * ⭐ লট ধরা কি না — পর্দার লট-ঘরের জন্য।
         *
         * ⓘ `stockPanel()` সেবার জিনিস আর সেটা এটা জানে না; তাই এখানে
         * জোড়া লাগে। ⚠️ `track_batch` না গেলে পর্দা জানত না কোন সারিতে
         * লটের ঘর আঁকতে হবে।
         *
         * ⛔ "গতবারের লট" (`last_lot`) আর যায় না — ৫ অক্টোবর ২০২৬ থেকে
         * খালি লটে নতুন নম্বর বসে ([[PurchaseLots]], মালিকের আদেশ)।
         */
        $cartons = UnloadingSplit::cartonFactors($this->products());

        return $this->products()
            ->map(fn (Product $p) => $this->purchases->stockPanel($p, $warehouse) + [
                'track_batch' => (bool) $p->track_batch,
                /* ⭐ আনলোডিং পপআপের জন্য (মালিক, ২৬ নভেম্বর ২০২৬): কার্টনের মাপ আর পণ্যের নিজের কার্টনপ্রতি দর —
                   সার্ভারের হুবহু ([[UnloadingSplit::cartonFactors()]], [[ChargesUnloading]]), যাতে পর্দার ভাগ আর খাতার ভাগ মেলে */
                'carton' => $cartons[(int) $p->id] ?? '1',
                'unload_rate' => $p->unload_rate === null ? null : (string) $p->unload_rate,
            ])
            ->all();
    }

    /**
     * পণ্যের মডেলগুলো — এক পাতায় একবারই।
     *
     * ── কেন আলাদা একটা পদ্ধতি ও মনে রাখা ────────────────────────────
     * একই তালিকা দুইজন চায়: `catalogue()` (পর্দার সারি) আর প্যাকের
     * তালিকা (`PackConversion::optionsFor`)। ⛔ দুইবার তুললে দুই হাজার
     * সারি দুইবার আসত, আর দ্বিতীয়বারের `unit`/`tax` আবার জোড়া লাগত।
     *
     * ⚠️ `with(['unit', 'tax'])` — `preventLazyLoading` চালু, তাই এখানে
     * না চাইলে `stockPanel()` পর্দাটাই ভাঙত। ⓘ দুইটাই পর্দার নতুন
     * ঘরগুলোর জন্য: একক না বাছলে পণ্যের নিজের এককের নাম লেখা হয়, আর
     * "Per product" ভ্যাট ধরনটা হার ছাড়া কষতেই পারত না।
     *
     * @return Collection<int, Product>
     */
    private function products(): EloquentCollection
    {
        return $this->products ??= Product::query()->soldInViewedBranch()
            ->active()
            ->with(['unit', 'tax'])
            ->orderBy('name_en')
            ->limit(self::INLINE_CATALOGUE_LIMIT)
            ->get();
    }

    /**
     * পরিশোধের শর্তের তালিকা — মালিকের `Payment Terms`।
     *
     * ── ⚠️ কোনটা কোডে, কোনটা সারিতে ─────────────────────────────────
     * চারটা **আচরণ** কোডে: নগদ · COD · মাসের শেষ · নিজের তারিখ।
     * ⓘ ওগুলো তালিকা নয়, নিয়ম — প্রতিটা ব্যবসায় একই অর্থ বহন করে।
     *
     * ⭐ যেটা গ্রাহকভেদে বদলায় সেটা **দিনসংখ্যাগুলো**, আর ওগুলো আগে
     * থেকেই সারি (`mdm_payment_terms`)। ⚠️ এক গ্রাহকের ৫ দিন,
     * আরেকজনের ৪৫ — কোড না ছুঁয়ে।
     *
     * ⛔ `Date Range` তালিকায় নেই, আর সেটা ইচ্ছাকৃত: একটা পাওনার
     * **একটাই দেয় তারিখ**। ⓘ রেঞ্জ হলে বকেয়ার বয়সের রিপোর্ট বিলটাকে
     * কোনো ঘরে ফেলতে পারত না।
     *
     * ── ⓘ মানের ছাঁচ ────────────────────────────────────────────────
     * `cash` · `credit:7` · `month_end` · `fixed` — কোলনের পরের
     * সংখ্যাটা কেবল `credit`-এ, আর পর্দাই ওটা তারিখে অনুবাদ করে।
     *
     * @return list<array{value: string, label: string}>
     */
    private function paymentTerms(): array
    {
        $terms = [
            /*
             * ⛔ এখানে একটা `cod` ছিল — ৫ সেপ্টেম্বর ২০২৬ তুলে দেওয়া।
             *
             * মালিক: *"cod to purches e lagena sekane keno dile"*।
             *
             * ⚠️ COD মানে "মাল পৌঁছালে টাকা", অথচ **সরাসরি ক্রয়ের কাগজ
             * লেখাই হয় মাল পৌঁছানোর পরে**। ⓘ যে ঘটনার অপেক্ষায় শর্তটা,
             * সেটা ইতিমধ্যেই ঘটে গেছে — তাই ওটা নগদেরই দ্বিতীয় নাম ছিল।
             *
             * ⭐ শব্দটা অর্থহীন নয়, **এই কাগজে** অর্থহীন। ক্রয়াদেশে ওটা
             * সত্যি (মাল তখনো আসেনি), আর বিক্রয়েও সত্যি (মাল ভ্যানে
             * যায়, টাকা ফেরে) — সেখানে ওটা আছে।
             */
            ['value' => 'cash', 'label' => __('purchase::field.term_cash')],
        ];

        foreach ($this->creditTerms() as $term) {
            if ($term['days'] <= 0) {
                continue;
            }

            $terms[] = [
                'value' => 'credit:'.$term['days'],
                'label' => __('purchase::field.term_credit', ['count' => $term['days']]),
            ];
        }

        $terms[] = ['value' => 'month_end', 'label' => __('purchase::field.term_month_end')];
        $terms[] = ['value' => 'fixed', 'label' => __('purchase::field.term_fixed')];

        return $terms;
    }

    /**
     * পর্দা খোলার সময় কোনটা বাছা থাকবে।
     *
     * মালিক: *"by defolt Closing 3day thakbe"* — কিন্তু তিনটা **কোডে
     * নেই**, কোম্পানির সেটিংসে (`purchase.default_credit_days`)।
     *
     * ⚠️ ঐ দিনসংখ্যার কোনো শর্ত না থাকলে `creditTerms()` নিজেই সারিটা
     * বসিয়ে দেয়, তাই বিকল্পটা সবসময় পাওয়া যায়। ⓘ তবু শূন্য বা
     * ঋণাত্মক হলে নগদে ফেরা — একটা অচেনা মান পর্দায় পাঠানোর চেয়ে ভালো।
     */
    private function paymentTermDefault(): string
    {
        $days = (int) $this->settings->get('purchase.default_credit_days', 3);

        return $days > 0 ? 'credit:'.$days : 'cash';
    }

    /**
     * বাকির মেয়াদের তালিকা — দিনের সংখ্যা ধরে।
     *
     * ── কেন মান হিসেবে `days`, `id` নয় ──────────────────────────────
     * ⚠️ পর্দা শর্তের আইডি সার্ভারে পাঠায় না, পাঠায় তার **ফল** —
     * `due_on` তারিখ। ⛔ আইডি রাখলে একদিন কেউ শর্তের দিনসংখ্যা বদলাতেন,
     * আর গত বছরের বন্ধ বিলগুলোর পরিশোধের তারিখও নীরবে সরে যেত।
     * ⓘ তারিখটা একটা ঘটনা, শর্তটা একটা নীতি — খাতায় ঘটনাটাই থাকে।
     *
     * ── ⚠️ ডিফল্টের সংখ্যাটা তালিকায় না থাকলে ───────────────────────
     * কোম্পানির ডিফল্ট ৩ দিন, অথচ শর্তের তালিকায় ৩ দিনের কোনো সারি
     * নেই — এটা প্রথম দিনেই ঘটবে। ⛔ তখন ঘরটা খালি খুলত, আর মালিকের
     * *"by defolt 3 day"* কথাটা মিথ্যা হত।
     *
     * ⭐ তাই সংখ্যাটা তালিকায় বসিয়ে দেওয়া হয়, নিজের নামে ("৩ দিন")।
     * ⓘ এটা শর্তের সারি বানানো নয় — মেয়াদটা শেষ পর্যন্ত একটা সংখ্যা,
     * আর সংখ্যাটা কোম্পানি নিজেই বসিয়েছে।
     *
     * @return list<array{label: string, days: int}>
     */
    private function creditTerms(): array
    {
        $terms = PaymentTerm::query()
            ->active()
            ->orderBy('days')
            ->get()
            ->map(fn (PaymentTerm $term): array => [
                'label' => $term->name(),
                'days' => (int) $term->days,
            ])
            ->values()
            ->all();

        $default = (int) $this->settings->get('purchase.default_credit_days', 3);

        if ($default > 0 && ! in_array($default, array_column($terms, 'days'), true)) {
            $terms[] = ['label' => __('purchase::field.credit_days', ['count' => $default]), 'days' => $default];

            usort($terms, fn (array $a, array $b) => $a['days'] <=> $b['days']);
        }

        return $terms;
    }

    /** সিরিজের পরের নম্বর, কেবল দেখানোর জন্য — [[NumberSeriesEngine::preview()]]. */
    private function billPreview(): string
    {
        $series = NumberSeries::query()
            ->where('company_id', CompanyContext::id())
            ->where('doc_type', 'PBL')
            ->where('is_active', true)
            /* ⓘ শাখার নিজস্ব সিরিজ থাকলে সেটাই আগে; না থাকলে কোম্পানির। */
            ->orderByRaw('branch_id IS NULL')
            ->first();

        return $series === null ? '' : app(NumberSeriesEngine::class)->preview($series);
    }

    /**
     * সংখ্যাটা মানুষের মতো করে লেখা — ১২, `12.0000` নয়।
     *
     * ⓘ ভেতরে সব হিসাব চার দশমিকে হয়, আর সেটাই ঠিক; ⚠️ কিন্তু ঐ চারটা
     * শূন্য বাক্যের মধ্যে ঢুকলে বার্তাটা যন্ত্রের ভাষা হয়ে যায়।
     *
     * ⭐ ভগ্নাংশ থাকলে থাকে — ২.৫ কেজি ২.৫-ই, ২.৫০০০ নয় আবার ৩-ও নয়।
     */
    private function plainQty(string $qty): string
    {
        return str_contains($qty, '.') ? rtrim(rtrim($qty, '0'), '.') : $qty;
    }

    /** নগদ ও ব্যাংক — টাকাটা কোথা থেকে গেল। */
    public function moneyAccounts()
    {
        /*
         * ⛔ এখানে `postable()` ছিল, আর তাতে তালিকাটা **সবসময় খালি** — ১৯ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ `postable()` মানে `is_group = false`। অথচ টাকার তিন মা —
         * ১১০১ নগদ · ১১০২ ব্যাংক · ১১০৫ MFS — **তিনটাই দল**। ⚠️ তাই মা
         * খোঁজাটা শূন্য ফেরাত, আর শূন্য মায়ের সন্তানও শূন্য।
         *
         * ⛔ ফল: "Paid from" ঘরটা **প্রতিটা উপায়ে খালি** থাকত — নগদ,
         * ব্যাংক, সব। আর পর্দা বলত *"এই ধরনের কোনো খাত এখনো
         * বসানো নেই"* — অথচ প্রধান কাউন্টার শুরু থেকেই ছিল।
         * ⚠️ বার্তাটা মিথ্যা ছিল, আর মালিক সেটা বিশ্বাস করে ব্যাংক খাত
         * বসাতে চেয়েছিলেন।
         *
         * ⭐ মা খোঁজায় `postable()` নেই — মা দল হবেই, আর দল বাদ
         * পড়ে নিচের `is_group = false`-এ, যেখানে ওটাই ঠিক জায়গা।
         */
        $heads = Account::query()
            ->whereIn('code', StandardChart::MONEY_PARENTS)
            ->pluck('id');

        // ⭐ অন্য শাখার টিলের খাত বাদ (৩০ সেপ্টেম্বর ২০২৬) — [[Account::scopeNotAnotherBranchsTill()]]
        return Account::query()->notAnotherBranchsTill()
            ->where(fn ($q) => $q->whereIn('parent_id', $heads)->orWhereIn('id', $heads))
            ->where('is_group', false)
            ->orderBy('code')
            /*
             * ⓘ মা-টা সাথেই আসে: জমার প্যানেল উপায় অনুযায়ী খাত ছাঁকে, আর
             * ছাঁকনিটা মায়ের কোড দেখে (১১০১ নগদ · ১১০২ ব্যাংক · ১১০৫ MFS)।
             * ⚠️ `preventLazyLoading` চালু, তাই এটা না আনলে পর্দাটা ভাঙত।
             */
            ->with('parent:id,code')
            ->get()
            /*
             * ⛔ অন্যের নগদ বাক্স তালিকায় নয় — মালিকের নির্দেশ, ২৮ সেপ্টেম্বর ২০২৬: *"ekjoner
             * cash account e r ekjon taka nite parbe na r ta onno joner idte show korbe na"*।
             * ⓘ রসিদ ভাউচারের একই নিয়ম ([[CashTill::mayUse()]], [[DepositFormOptions]]); পোস্টের
             * সময় সার্ভারও আটকায় ([[VoucherService::assertCashLandsInOwnTill()]])।
             */
            ->filter(fn (Account $a) => ! $a->isCash() || CashTill::mayUse(auth()->id(), (int) $a->id))
            ->values();
    }
}
