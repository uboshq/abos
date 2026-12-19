<?php

declare(strict_types=1);

use App\Modules\Inventory\Http\Controllers\BatchController;
use App\Modules\Inventory\Http\Controllers\CatalogController;
use App\Modules\Inventory\Http\Controllers\LabelController;
use App\Modules\Inventory\Http\Controllers\OpeningCorrectionController;
use App\Modules\Inventory\Http\Controllers\OpeningPrincipalController;
use App\Modules\Inventory\Http\Controllers\OpeningStockController;
use App\Modules\Inventory\Http\Controllers\ProductController;
use App\Modules\Inventory\Http\Controllers\ProductVariantController;
use App\Modules\Inventory\Http\Controllers\QualityInspectionController;
use App\Modules\Inventory\Http\Controllers\SerialNumberController;
use App\Modules\Inventory\Http\Controllers\StockAnalysisController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Http\Controllers\StockCountController;
use App\Modules\Inventory\Http\Controllers\StockOverviewController;
use App\Modules\Inventory\Http\Controllers\StockPlacementController;
use App\Modules\Inventory\Http\Controllers\StockPrintController;
use App\Modules\Inventory\Http\Controllers\StockReportController;
use App\Modules\Inventory\Http\Controllers\StockTransferController;
use App\Modules\Inventory\Http\Controllers\StorageLocationController;
use App\Modules\Inventory\Http\Controllers\StrandedStockController;
use App\Modules\Inventory\Http\Controllers\WarehouseController;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\Route;

/*
 * Inventory মডিউলের রুট — ModuleServiceProvider নিজে নিবন্ধন করে
 * (সেকশন ১৯.৩)। নামের উপসর্গ "inventory." আপনাআপনি বসে।
 *
 * প্রতিটা গ্রুপে স্থির পথ {model}-এর আগে, আর {model} সংখ্যায় বাঁধা —
 * নাহলে /products/reports কে একটা id ভেবে বাইন্ডিং ৪০৪ দিত।
 */

Route::middleware('auth')->prefix('inventory')->group(function () {

    /*
     * লেবেল ছাপা — পণ্যের গায়ে সাঁটার কাগজ।
     *
     * GET, কারণ ছাপা কিছু বদলায় না আর নতুন ট্যাবে খোলা দরকার; বাছাটা
     * ঠিকানায় থাকে বলে একই বাছাই আবার ছাপতে হলে রিফ্রেশই যথেষ্ট।
     */
    Route::prefix('labels')->name('label.')->group(function () {
        Route::get('/', [LabelController::class, 'index'])->name('index');
        Route::get('/print', [LabelController::class, 'print'])->name('print');
        // ⓘ স্টকের ট্যাবে শত শত পণ্যের সংখ্যা — GET-এর ঠিকানায় ধরে না
        Route::post('/print', [LabelController::class, 'print'])->name('print.post');
    });

    Route::prefix('products')->name('product.')->group(function () {
        Route::get('/', [ProductController::class, 'index'])->name('index');
        Route::get('/create', [ProductController::class, 'create'])->name('create');
        // ⭐ দোকানের নিজের বারকোড (মালিক, ১৯ ডিসেম্বর ২০২৬) — নিজের নামের গণনায়
        Route::get('/barcode/next', [ProductController::class, 'nextBarcode'])->middleware(['can:create,'.Product::class, 'throttle:60,1,inventory-barcode-next'])->name('barcode.next');
        Route::post('/', [ProductController::class, 'store'])->name('store');

        // ⭐ রেডিমেড ক্যাটালগ থেকে আনা (মালিক, 13 Dec 2026; [[CatalogController]]) — চাবি পণ্য তৈরির
        Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
        Route::get('/catalog/preview', [CatalogController::class, 'preview'])->name('catalog.preview');
        Route::post('/catalog', [CatalogController::class, 'store'])->middleware('throttle:20,1,inventory.catalog.store')->name('catalog.store');
        Route::post('/catalog/starter', [CatalogController::class, 'starter'])->middleware('throttle:20,1,inventory.catalog.starter.store')->name('catalog.starter.store');
        Route::get('/{product}', [ProductController::class, 'show'])->whereNumber('product')->name('show');
        Route::get('/{product}/edit', [ProductController::class, 'edit'])->whereNumber('product')->name('edit');
        Route::put('/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('update');
        Route::delete('/{product}', [ProductController::class, 'destroy'])->whereNumber('product')->name('destroy');
        Route::post('/{product}/activate', [ProductController::class, 'activate'])->whereNumber('product')->name('activate');

        // ⭐ রঙের ফিতা আর রং ধরে ছবি — ক্রয় কাউন্টার (12 Dec 2026); চাবি পণ্যের নিজের ([[ProductVariantController]])
        Route::get('/{product}/colours', [ProductVariantController::class, 'colours'])->whereNumber('product')
            ->middleware('can:view,product')->name('colours');
        Route::post('/{product}/colours', [ProductVariantController::class, 'addColour'])->whereNumber('product')
            ->middleware(['can:create,'.Product::class, 'throttle:60,1,inventory.colours.store'])->name('colours.store');
        Route::get('/{product}/photos', [ProductVariantController::class, 'photos'])->whereNumber('product')
            ->middleware('can:view,product')->name('photos');
        Route::post('/{product}/photos', [ProductVariantController::class, 'addPhoto'])->whereNumber('product')
            ->middleware(['can:update,product', 'throttle:60,1,inventory.photos.store'])->name('photos.store');
        Route::post('/{product}/photos/{attachment}/main', [ProductVariantController::class, 'makeMain'])
            ->whereNumber(['product', 'attachment'])->middleware('can:update,product')->name('photos.main');
        Route::delete('/{product}/photos/{attachment}', [ProductVariantController::class, 'removePhoto'])
            ->whereNumber(['product', 'attachment'])->middleware('can:update,product')->name('photos.destroy');
    });

    Route::prefix('warehouses')->name('warehouse.')->group(function () {
        Route::get('/', [WarehouseController::class, 'index'])->name('index');
        Route::get('/create', [WarehouseController::class, 'create'])->name('create');
        Route::post('/', [WarehouseController::class, 'store'])->name('store');
        /*
         * গুদামের নিজের পাতা — ২০ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ `/create`-এর নিচে, কারণ পথটা সংখ্যায় বাঁধা (`whereNumber`) —
         * নাহলে "create" কে একটা গুদামের আইডি ভেবে বাইন্ডিং ৪০৪ দিত।
         */
        Route::get('/{warehouse}', [WarehouseController::class, 'show'])->whereNumber('warehouse')->name('show');
        Route::get('/{warehouse}/edit', [WarehouseController::class, 'edit'])->whereNumber('warehouse')->name('edit');
        Route::put('/{warehouse}', [WarehouseController::class, 'update'])->whereNumber('warehouse')->name('update');
        Route::delete('/{warehouse}', [WarehouseController::class, 'destroy'])->whereNumber('warehouse')->name('destroy');

        // ফেরার পথ — নিষ্ক্রিয় করা একমুখী দরজা হতে পারে না
        // (WarehouseService::activate-এ কারণ)
        Route::post('/{warehouse}/activate', [WarehouseController::class, 'activate'])
            ->whereNumber('warehouse')->name('activate');

        /*
         * গুদামের ভিতরের জায়গা — ব্লক ▸ র‍্যাক ▸ শেলফ।
         *
         * ⭐ ঠিকানাটা গুদামের **নিচে**, আলাদা কোনো শাখায় নয়। একটা তাক
         * গুদাম ছাড়া কিছুই নয়, আর ঠিকানাটা সেটাই বলে — ভুল গুদামের
         * তাক খোলার কোনো পথই থাকে না।
         */
        Route::prefix('/{warehouse}/places')->name('place.')->group(function () {
            Route::get('/', [StorageLocationController::class, 'index'])
                ->whereNumber('warehouse')->name('index');
            Route::post('/', [StorageLocationController::class, 'store'])
                ->whereNumber('warehouse')->name('store');
            Route::put('/{place}', [StorageLocationController::class, 'update'])
                ->whereNumber(['warehouse', 'place'])->name('update');
            Route::delete('/{place}', [StorageLocationController::class, 'destroy'])
                ->whereNumber(['warehouse', 'place'])->name('destroy');
        });
    });

    Route::prefix('stock')->name('stock.')->group(function () {
        /*
         * এক নজরে গুদাম — স্টকের নিজের সারাংশ।
         *
         * মডিউলের ড্যাশবোর্ড আলাদা (`dashboard/{module}`, কোরের
         * ইঞ্জিন থেকে)। এটা তার চেয়ে সংকীর্ণ ও গভীর: কেবল মজুদ,
         * কিন্তু গুদাম ধরে ছাঁকা যায়।
         */
        Route::get('/overview', [StockOverviewController::class, 'index'])->name('overview');

        // মরা · ধীর · দ্রুত চলা মাল — ড্যাশবোর্ডের সংখ্যার ড্রিল-ডাউন তালিকা
        Route::get('/movement', [StockAnalysisController::class, 'movement'])->name('movement');

        // স্টকের বয়স — কোন বাকেটে কত টাকা আটকে (FIFO স্তর ধরে)
        Route::get('/age', [StockAnalysisController::class, 'age'])->name('age');

        Route::get('/', [StockController::class, 'index'])->name('index');

        /*
         * মাল বুঝে নেওয়া — গাড়ি থেকে নামা আর গুদামে ঢোকা এক নয়।
         *
         * ক্রয় বা রিসিভের মাল প্রথমে "বসেনি" ঘরে বসে, আর এই পর্দা
         * দিয়ে তাকে তোলা হয়। ⓘ ততক্ষণ মালটা বিক্রয়যোগ্য নয় — মালিকের
         * নিয়ম, ৪ সেপ্টেম্বর ২০২৬।
         */
        Route::get('/placement', [StockPlacementController::class, 'index'])->name('placement');
        Route::post('/placement', [StockPlacementController::class, 'store'])->name('placement.store');

        Route::get('/adjust', [StockController::class, 'adjust'])->name('adjust');
        Route::post('/adjust', [StockController::class, 'storeAdjustment'])->name('adjust.store');

        // বিক্রি ছাড়া মাল বেরোনো — আপ্যায়ন, উপহার, মালিকের ব্যবহার, নমুনা
        Route::get('/issue', [StockController::class, 'issue'])->name('issue');
        Route::post('/issue', [StockController::class, 'storeIssue'])->name('issue.store');

        // খোলা মজুদ — পুরনো খাতা থেকে আসার দিনের কাজ, সমন্বয় নয়
        Route::get('/opening', [OpeningStockController::class, 'index'])->name('opening');
        Route::post('/opening', [OpeningStockController::class, 'store'])->name('opening.store');
        // ⭐ খোলা মজুদের কার্ট — এক চাপে অনেক সারি (মালিক, ৬ অক্টোবর ২০২৬)
        Route::post('/opening/cart', [OpeningStockController::class, 'storeMany'])->name('opening.cart');
        // ⭐ স্ক্যান করে খোলা মজুদ — মডেল বেছে বাক্সের IMEI/সিরিয়াল একটার পর একটা (মালিক, ১৪ ডিসেম্বর ২০২৬)
        Route::post('/opening/scan', [OpeningStockController::class, 'storeScanned'])->name('opening.scan');

        // ⭐ আগে বসানো খোলা মজুদে প্রিন্সিপাল বসানো — মালিক, ৬ অক্টোবর ২০২৬ ([[OpeningPrincipalController]])
        Route::get('/opening/principal', [OpeningPrincipalController::class, 'index'])->name('opening.principal');
        Route::post('/opening/principal', [OpeningPrincipalController::class, 'update'])->name('opening.principal.update');

        // ⭐ খোলা মজুদের সারি সংশোধন ও মুছে ফেলা — মালিক, ৬ অক্টোবর ২০২৬ ([[OpeningCorrectionController]])
        Route::get('/opening/{movement}/edit', [OpeningCorrectionController::class, 'edit'])->whereNumber('movement')->name('opening.edit');
        Route::put('/opening/{movement}', [OpeningCorrectionController::class, 'update'])->whereNumber('movement')->name('opening.update');
        Route::delete('/opening/{movement}', [OpeningCorrectionController::class, 'destroy'])->whereNumber('movement')->name('opening.destroy');

        /*
         * লট বসানো — মাল আনা নয়, নাম বসানো।
         *
         * ⓘ লট ধরা চালু করার আগেকার মজুদ বিক্রয়ের বাছাইয়ে আসে না —
         * সেই মালগুলোর লট এখান থেকে বসানো হয়। ⚠️ খোলা মজুদের পর্দায়
         * নয়, কারণ ওটা মাল **আনে** — আর এই মাল আগে থেকেই তাকে।
         */
        Route::get('/lot', [StrandedStockController::class, 'index'])->name('lot');
        Route::post('/lot', [StrandedStockController::class, 'store'])->name('lot.store');
        Route::post('/hold', [StockController::class, 'storeHold'])->name('hold');
        Route::post('/release', [StockController::class, 'storeRelease'])->name('release');
        // ⭐ দাম সম্পাদনা — তালিকার সারির মেনু থেকে পপআপে (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; [[StockPriceController]])
        Route::get('/{product}/price', [\App\Modules\Inventory\Http\Controllers\StockPriceController::class, 'edit'])->whereNumber('product')->name('price');
        Route::post('/{product}/price', [\App\Modules\Inventory\Http\Controllers\StockPriceController::class, 'update'])->whereNumber('product')->name('price.update');
    });

    /*
     * লট — এখন কেবল দুইটা সংশোধন, নিজের কোনো তালিকা নেই।
     *
     * লটগুলো পণ্যের পাতায় দেখা যায়, আর ওখান থেকেই বদলানো হয়। আলাদা
     * তালিকা বানালে সেটা হত পণ্যহীন একরাশ নম্বরের পাতা — কেউ ওভাবে
     * লট খোঁজে না, সবাই খোঁজে "এই ওষুধের কোন লটটা"।
     */
    /*
     * লট — কেবল দুইটা সংশোধন।
     *
     * রিকলের পর্দাটা এখানে নেই, Sales-এ (`sales.lot.trace`): উত্তরটা
     * গ্রাহকের তালিকা, আর Inventory ঘোষণা করেছে সে Sales-এর উপর
     * দাঁড়ায় না।
     */
    Route::prefix('batches')->name('batch.')->group(function () {
        Route::put('/{batch}/price', [BatchController::class, 'reprice'])
            ->whereNumber('batch')->name('reprice');
        Route::put('/{batch}/expiry', [BatchController::class, 'correctExpiry'])
            ->whereNumber('batch')->name('expiry');
    });

    Route::prefix('transfers')->name('transfer.')->group(function () {
        Route::get('/', [StockTransferController::class, 'index'])->name('index');
        Route::get('/create', [StockTransferController::class, 'create'])->name('create');
        Route::post('/', [StockTransferController::class, 'store'])->name('store');
        Route::get('/{transfer}', [StockTransferController::class, 'show'])->whereNumber('transfer')->name('show');

        /*
         * কাগজটা — মালের সাথে যায়, দুই প্রান্তে দুইজনের সই নিয়ে।
         *
         * `{transfer}` সংখ্যায় বাঁধা, তাই `print` অংশটা তার সাথে
         * সংঘাত করে না।
         */
        Route::get('/{transfer}/print', [StockPrintController::class, 'transfer'])
            ->whereNumber('transfer')->name('print');
        Route::get('/{transfer}/edit', [StockTransferController::class, 'edit'])->whereNumber('transfer')->name('edit');
        Route::put('/{transfer}', [StockTransferController::class, 'update'])->whereNumber('transfer')->name('update');

        // রওনা আর বুঝে নেওয়া — দুইটা আলাদা কাজ, দুইটা আলাদা চাবি
        Route::post('/{transfer}/dispatch', [StockTransferController::class, 'dispatch'])
            ->whereNumber('transfer')->name('dispatch');
        Route::post('/{transfer}/receive', [StockTransferController::class, 'receive'])
            ->whereNumber('transfer')->name('receive');
        Route::post('/{transfer}/cancel', [StockTransferController::class, 'cancel'])
            ->whereNumber('transfer')->name('cancel');
    });

    /*
     * ⭐ মাল গোনা — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ ইঞ্জিনটা ছিল, দরজাটা ছিল না ────────────────────────────────
     * [[StockCountService]]-এ `record()` ও `approve()` দুইটাই লেখা, সই
     * সহ। ⚠️ কিন্তু কোনো রুট ওটাকে ডাকত না — গোনার একমাত্র পথ ছিল
     * সমন্বয়ের পর্দার ভিতরে এক সারি, অর্থাৎ একবারে একটা পণ্য।
     *
     * ⓘ `approve` আলাদা রুট, কারণ ওটা আলাদা চাবি: গোনা একটা
     * পর্যবেক্ষণ, মেনে নেওয়া একটা সিদ্ধান্ত ([[StockCountPolicy]])।
     */
    Route::prefix('counts')->name('count.')->group(function () {
        Route::get('/', [StockCountController::class, 'index'])->name('index');
        Route::get('/create', [StockCountController::class, 'create'])->name('create');
        Route::post('/', [StockCountController::class, 'store'])->name('store');
        Route::get('/{count}', [StockCountController::class, 'show'])
            ->whereNumber('count')->name('show');
        Route::post('/{count}/approve', [StockCountController::class, 'approve'])
            ->whereNumber('count')->name('approve');
        // ⓘ পড়ে থাকা খসড়া বাতিল (অডিট গ৭)
        Route::post('/{count}/cancel', [StockCountController::class, 'cancel'])
            ->whereNumber('count')->name('cancel');
    });

    /*
     * ⭐ গুণমান পরিদর্শন — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ `decide` আলাদা রুট, কারণ ওটা আলাদা চাবি: কাগজ খোলা মানে
     * *"এই মালটা দেখা দরকার"*, আর রায় মানে *"এই মাল নেওয়া হবে না"* —
     * আর দ্বিতীয়টায় মাল আটকে যায় ([[QualityInspectionPolicy]])।
     */
    Route::prefix('quality')->name('qc.')->group(function () {
        Route::get('/', [QualityInspectionController::class, 'index'])->name('index');
        Route::get('/create', [QualityInspectionController::class, 'create'])->name('create');
        Route::post('/', [QualityInspectionController::class, 'store'])->name('store');
        Route::get('/{inspection}', [QualityInspectionController::class, 'show'])
            ->whereNumber('inspection')->name('show');
        Route::post('/{inspection}/dispose', [QualityInspectionController::class, 'dispose'])
            ->whereNumber('inspection')->name('dispose');
        Route::post('/{inspection}/decide', [QualityInspectionController::class, 'decide'])
            ->whereNumber('inspection')->name('decide');
    });

    /*
     * ⭐ সিরিয়াল নম্বর — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ তিনটাই যথেষ্ট: তালিকা (নম্বর ধরে খোঁজা), ঢোকানোর ফর্ম, আর
     * সংরক্ষণ। ⚠️ বেরোনোর পথটা এখানে নেই, ইচ্ছাকৃতভাবে — পিস বেরোয়
     * বিক্রয়ের কাগজে, আর সেই জোড়াটা বিক্রয়ের দিক থেকে লাগাতে হবে
     * ([[SerialNumberService::issue()]] প্রস্তুত হয়ে আছে)।
     */
    Route::prefix('serials')->name('serial.')->group(function () {
        Route::get('/', [SerialNumberController::class, 'index'])->name('index');
        Route::get('/create', [SerialNumberController::class, 'create'])->name('create');
        Route::post('/', [SerialNumberController::class, 'store'])->name('store');

        /*
         * ⭐ পিস বেরোনো — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ স্থির পথ `issue` আগে বসানোর দরকার নেই, কারণ এই গ্রুপে
         * কোনো `{serial}` প্যারামিটার নেই — ⓘ কিন্তু একদিন এলে
         * এই দুইটা সারি তার **উপরে** রাখতে হবে।
         */
        Route::get('/issue', [SerialNumberController::class, 'issue'])->name('issue');
        Route::post('/issue', [SerialNumberController::class, 'storeIssue'])->name('issue.store');

        // ⭐ ফেরত পিস দেখে গুদামে ফেরত — `{serial}` তাই স্থির পথগুলোর নিচে (মজুদ ছ৩)
        Route::post('/{serial}/back-to-stock', [SerialNumberController::class, 'backToStock'])->whereNumber('serial')->name('back_to_stock');
    });

    /*
     * ⓘ রেসিপির রুটগুলো এখানে ছিল — ১৫ সেপ্টেম্বর ২০২৬-এ রেস্তোরাঁয় গেছে।
     *
     * ── ⚠️ আর এখানে যে কারণটা লেখা ছিল, সেটা এখন পুরনো ─────────────
     * লেখা ছিল: *"রেসিপি বিক্রির কথা নয়, স্টকের কথা… বিক্রয়ে রাখলে
     * উৎপাদনকে বিক্রয়ের উপর নির্ভর করতে হত।"*
     *
     * ⭐ যুক্তিটা তখন ঠিক ছিল, আর আজও ঠিক — কিন্তু উত্তরটা ভুল ছিল।
     * রেসিপি **রেস্তোরাঁর** কথা, আর উৎপাদনও তাই; দুইটাই এখন একসাথে
     * ওখানে। মালিকের সিদ্ধান্ত: *"রেসিপি রান্নাঘরে যাবে।"*
     *
     * ── ⛔ যে দেয়ালটা এতদিন আটকে রেখেছিল, আর যেভাবে ভাঙা হলো ────────
     * [[App\Modules\Sales\Services\SalesInvoiceService]] রেসিপি পড়ে
     * (বিক্রি হলে উপকরণ কাটতে হয়), আর বিক্রয় রেস্তোরাঁর উপর দাঁড়াতে
     * পারে না। ⓘ তাই মাঝখানে কোরের একটা চুক্তি বসেছে —
     * [[App\Core\Contracts\RecipeBook]] — আর বিক্রয় এখন কেবল সেটাই চেনে।
     */

    /*
     * রান্নাঘরের বোর্ড — এখন আর কী কী বানানো যাবে।
     *
     * `refresh` একই প্রশ্নের JSON উত্তর, আর একই সেশন ও একই অনুমতিতে
     * চলে: একটা পাতা নিজের সংখ্যাটা আবার আনার জন্য bearer টোকেন
     * বানানো মানে XSS-এর সামনে একটা সত্যিকারের টোকেন রেখে দেওয়া,
     * কোনো লাভ ছাড়াই।
     */

    /*
     * ⓘ রান্নার রুটগুলো এখানে ছিল — ১৫ সেপ্টেম্বর ২০২৬-এ রেস্তোরাঁয় গেছে।
     *
     * মালিক ছবিতে দাগিয়ে বলেছেন *"cooking, food cost — egolo Restaurant
     * modiule zawar kotha"*। ⭐ কথাটা ঠিক: রান্না একটা রেস্তোরাঁর ঘটনা,
     * মজুদের নয়। মজুদ কেবল বলে কী ঢুকল আর কী বেরোল।
     *
     * ⚠️ রেসিপি কিন্তু **এখানেই থেকে গেছে**, আর সেটা ইচ্ছাকৃত —
     * [[App\Modules\Sales\Services\SalesInvoiceService]] রেসিপি পড়ে
     * (বিক্রি হলে উপকরণ কাটতে হয়)। রেসিপি রেস্তোরাঁয় সরালে বিক্রয়কে
     * রেস্তোরাঁ চিনতে হত, আর [[BoundariesTest]] ঠিকই লাল হত — বিক্রয়ের
     * `depends_on`-এ রেস্তোরাঁ নেই, থাকার কথাও নয়।
     */

    Route::get('/reports/{slug}', [StockReportController::class, 'show'])->name('report.show');
});
