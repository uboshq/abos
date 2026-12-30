<?php

declare(strict_types=1);

use App\Modules\Purchase\Http\Controllers\DirectPurchaseController;
use App\Modules\Purchase\Http\Controllers\PaymentController;
use App\Modules\Purchase\Http\Controllers\PaymentScheduleController;
use App\Modules\Purchase\Http\Controllers\PurchaseBillController;
use App\Modules\Purchase\Http\Controllers\PurchaseBulkController;
use App\Modules\Purchase\Http\Controllers\PurchaseOrderController;
use App\Modules\Purchase\Http\Controllers\PurchasePrintController;
use App\Modules\Purchase\Http\Controllers\PurchaseReceiptController;
use App\Modules\Purchase\Http\Controllers\PurchaseContractController;
use App\Modules\Purchase\Http\Controllers\PurchaseReportController;
use App\Modules\Purchase\Http\Controllers\PurchaseRequisitionController;
use App\Modules\Purchase\Http\Controllers\RfqController;
use App\Modules\Purchase\Http\Controllers\PurchaseReturnController;
use Illuminate\Support\Facades\Route;

/*
 * Purchase মডিউলের রুট — ModuleServiceProvider নিজে নিবন্ধন করে
 * (সেকশন ১৯.৩)। নামের উপসর্গ "purchase." আপনাআপনি বসে।
 *
 * স্থির পথ {model}-এর আগে, আর {model} সংখ্যায় বাঁধা — নাহলে
 * /orders/reports কে একটা id ভেবে বাইন্ডিং ৪০৪ দিত।
 */

Route::middleware('auth')->prefix('purchase')->group(function () {
    /*
     * ছাপা — চারটা কাগজ, তিনটা মাপে (?paper=58mm|80mm|a4)।
     *
     * সবগুলো GET, কারণ ছাপা কিছু বদলায় না — আর তাতে কাগজটা বুকমার্ক করা
     * যায় আর ব্রাউজারের ফিরে যাওয়ার বোতামও ভাঙে না। Sales-এর ছাপার
     * রুটগুলোও ঠিক একই ছাঁচে।
     *
     * গ্রুপটা উপরে, কারণ `print` একটা স্থির অংশ আর নিচের রুটগুলোয়
     * `{bill}`/`{order}` বসে — স্থির পথ আগে না বসালে একদিন একটা
     * প্যারামিটার ওটাকে গিলে ফেলে।
     */
    Route::prefix('print')->name('print.')->group(function () {
        Route::get('/bill/{bill}', [PurchasePrintController::class, 'bill'])
            ->whereNumber('bill')->name('bill');
        Route::get('/order/{order}', [PurchasePrintController::class, 'order'])
            ->whereNumber('order')->name('order');
        Route::get('/receipt/{receipt}', [PurchasePrintController::class, 'receipt'])
            ->whereNumber('receipt')->name('receipt');
        Route::get('/return/{return}', [PurchasePrintController::class, 'creditNote'])
            ->whereNumber('return')->name('return');
    });

    /*
     * সরাসরি ক্রয় চালান — এক পর্দায় মাল, দাম আর টাকা।
     *
     * তালিকা নেই ইচ্ছাকৃতভাবে: এটা একটা এন্ট্রির পর্দা, আর যা বসে
     * সেগুলো ক্রয় বিলের তালিকাতেই থাকে। আলাদা তালিকা রাখলে একই কাগজ
     * দুই জায়গায় দেখা যেত, আর কোনটা আসল তা নিয়ে প্রশ্ন উঠত।
     */
    Route::prefix('direct')->name('direct.')->group(function () {
        Route::get('/', [DirectPurchaseController::class, 'create'])->name('create');
        Route::post('/', [DirectPurchaseController::class, 'store'])->name('store');

        // ⭐ নিশ্চিতের আগে সারাংশ — পপ-আপের ভিতর ([[DirectPurchaseOverviewController]], ৪ অক্টোবর ২০২৬)
        Route::post('/overview', \App\Modules\Purchase\Http\Controllers\DirectPurchaseOverviewController::class)->name('overview');

        /*
         * এই সরবরাহকারীর কাছ থেকে গতবারের দরগুলো — একবারে সব পণ্যের।
         *
         * ⚠️ কেন একটা আলাদা ঠিকানা লাগল: সরবরাহকারী বাছা হয় পাতা খোলার
         * **পরে**, তাই পাতার সাথে পাঠানো যায় না। আর সব সরবরাহকারীর সব
         * দর একসাথে পাঠানো মানে হাজার হাজার সারি, যার মধ্যে একজনেরটা
         * ছাড়া বাকি সব অপ্রয়োজনীয়।
         *
         * ⓘ অনুমতি আসে কন্ট্রোলারের নিজের `can:purchase.bill.create`
         * থেকে — যে পর্দাটা খুলতে পারেন, তিনিই কেবল এই সংখ্যাগুলো
         * দেখতে পাবেন। দর কার কাছে কত, সেটা ব্যবসার গোপন কথা।
         */
        Route::get('/last-rates/{supplier}', [DirectPurchaseController::class, 'lastRates'])
            ->whereNumber('supplier')->name('last_rates');
    });

    /*
     * ⭐ ক্রয়ের চাহিদা — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ কাগজের গল্পে এটাই প্রথম: চাওয়া → আদেশ → গ্রহণ → বিল। তাই
     * রুটগুলোও আদেশের আগে।
     *
     * ⚠️ `order` রুট দুইটা আলাদা, কারণ ওটা চাহিদার কাজ নয় —
     * **আদেশ বানানো**, আর চাবিটাও আদেশের
     * ([[PurchaseRequisitionController::middleware()]])।
     */
    Route::prefix('requisitions')->name('requisition.')->group(function () {
        Route::get('/', [PurchaseRequisitionController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseRequisitionController::class, 'create'])->name('create');
        Route::post('/', [PurchaseRequisitionController::class, 'store'])->name('store');
        Route::get('/{requisition}', [PurchaseRequisitionController::class, 'show'])
            ->whereNumber('requisition')->name('show');
        Route::post('/{requisition}/approve', [PurchaseRequisitionController::class, 'approve'])
            ->whereNumber('requisition')->name('approve');
        Route::post('/{requisition}/order', [PurchaseRequisitionController::class, 'storeOrder'])
            ->whereNumber('requisition')->name('order');
        Route::post('/{requisition}/cancel', [PurchaseRequisitionController::class, 'cancel'])
            ->whereNumber('requisition')->name('cancel');
    });

    /*
     * ⭐ দরপত্রের অনুরোধ ও তুলনা — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ চাহিদার পরে, আদেশের আগে — কাগজের গল্পের ক্রমেই।
     *
     * ⚠️ `quote` দুইটা আলাদা চাবিতে: অনুরোধ পাঠানো ক্রয় বিভাগের
     * কাজ, আর দর **লেখা** অন্য কাজ — ওটা সরবরাহকারীর কাগজ থেকে
     * টুকে বসানো, আর ঐ সংখ্যাগুলোই পরে সিদ্ধান্তের ভিত্তি
     * ([[RfqPolicy]])।
     */
    /*
     * ⭐ ক্রয় চুক্তি — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⚠️ `rate` রুটটা আদেশের পর্দার জন্য, আর তার চাবিও আদেশের —
     * ⓘ যিনি আদেশ লেখেন তাঁরই ওটা লাগে, আর চুক্তির তালিকা দেখার
     * অনুমতি তাঁর না-ও থাকতে পারে।
     *
     * ⛔ ঠিকানাটা `{contract}`-এর আগে, কারণ `rate` একটা সংখ্যা
     * নয় — পরে রাখলে Laravel ওটাকে চুক্তির আইডি ধরে খুঁজত।
     */
    Route::prefix('contracts')->name('contract.')->group(function () {
        Route::get('/', [PurchaseContractController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseContractController::class, 'create'])->name('create');
        Route::get('/rate', [PurchaseContractController::class, 'rate'])->name('rate');
        Route::post('/', [PurchaseContractController::class, 'store'])->name('store');
        Route::get('/{contract}', [PurchaseContractController::class, 'show'])
            ->whereNumber('contract')->name('show');
        Route::post('/{contract}/activate', [PurchaseContractController::class, 'activate'])
            ->whereNumber('contract')->name('activate');
    });

    Route::prefix('rfqs')->name('rfq.')->group(function () {
        Route::get('/', [RfqController::class, 'index'])->name('index');
        Route::get('/create', [RfqController::class, 'create'])->name('create');
        Route::post('/', [RfqController::class, 'store'])->name('store');
        Route::get('/{rfq}', [RfqController::class, 'show'])
            ->whereNumber('rfq')->name('show');
        Route::post('/{rfq}/send', [RfqController::class, 'send'])
            ->whereNumber('rfq')->name('send');
        Route::get('/{rfq}/quote', [RfqController::class, 'quote'])
            ->whereNumber('rfq')->name('quote');
        Route::post('/{rfq}/quote', [RfqController::class, 'storeQuote'])
            ->whereNumber('rfq')->name('quote.store');
        Route::post('/{rfq}/award', [RfqController::class, 'award'])
            ->whereNumber('rfq')->name('award');
    });

    /*
     * ⭐ তালিকার একসাথে কাজ — বিল আর আদেশ: নিশ্চিত/অনুমোদনে পাঠানো, খসড়া বাতিল, অনুমোদন দেওয়া (মালিক, ১৯ নভেম্বর ২০২৬; [[BulkRun]])।
     * ⓘ চাবি নিয়ামকে — তালিকা দেখার চাবি ($this->authorize('viewAny')) আর একক দরজার নিজের চাবি ([[PurchaseBulkController::PAPERS]])।
     */
    Route::post('/bulk/{paper}/{action}', [PurchaseBulkController::class, 'run'])
        ->whereIn('paper', ['bill', 'order'])
        ->whereIn('action', ['submit', 'cancel'])
        ->name('bulk');
    // ⓘ অনুমোদন নিজের নামে — "সব শাখা" দেখাতেও খোলা ([[AllBranchesView::ALLOWED]]); কেবল আদেশ (বিল টাকার কাগজ, একটা একটা)
    Route::post('/bulk/{paper}/approve', [PurchaseBulkController::class, 'run'])
        ->whereIn('paper', ['order'])
        ->defaults('action', 'approve')
        ->name('bulk.approve');

    Route::prefix('orders')->name('order.')->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseOrderController::class, 'create'])->name('create');
        Route::post('/', [PurchaseOrderController::class, 'store'])->name('store');
        Route::get('/{order}', [PurchaseOrderController::class, 'show'])->whereNumber('order')->name('show');
        Route::get('/{order}/edit', [PurchaseOrderController::class, 'edit'])->whereNumber('order')->name('edit');
        Route::put('/{order}', [PurchaseOrderController::class, 'update'])->whereNumber('order')->name('update');
        Route::post('/{order}/confirm', [PurchaseOrderController::class, 'confirm'])->whereNumber('order')->name('confirm');
        Route::post('/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->whereNumber('order')->name('cancel');
    });

    Route::prefix('receipts')->name('receipt.')->group(function () {
        Route::get('/', [PurchaseReceiptController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseReceiptController::class, 'create'])->name('create');
        Route::post('/', [PurchaseReceiptController::class, 'store'])->name('store');
        Route::get('/{receipt}', [PurchaseReceiptController::class, 'show'])->whereNumber('receipt')->name('show');
        Route::get('/{receipt}/edit', [PurchaseReceiptController::class, 'edit'])->whereNumber('receipt')->name('edit');
        Route::put('/{receipt}', [PurchaseReceiptController::class, 'update'])->whereNumber('receipt')->name('update');
        Route::post('/{receipt}/confirm', [PurchaseReceiptController::class, 'confirm'])->whereNumber('receipt')->name('confirm');
        // ⭐ আনলোডিং — খসড়ার কার্ড থেকে (মালিক, ১৮ নভেম্বর ২০২৬)
        Route::put('/{receipt}/unloading', [PurchaseReceiptController::class, 'unloading'])->whereNumber('receipt')->name('unloading');
        Route::post('/{receipt}/cancel', [PurchaseReceiptController::class, 'cancel'])->whereNumber('receipt')->name('cancel');
        // ⓘ বাকি অংশের বিল — বিল এখন মাল গ্রহণেই আপনা থেকে হয় (১৯ সেপ্টেম্বর ২০২৬)
        Route::post('/{receipt}/bill', [PurchaseReceiptController::class, 'bill'])->whereNumber('receipt')->name('bill');
    });

    Route::prefix('bills')->name('bill.')->group(function () {
        Route::get('/', [PurchaseBillController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseBillController::class, 'create'])->name('create');
        Route::post('/', [PurchaseBillController::class, 'store'])->name('store');
        Route::get('/{bill}', [PurchaseBillController::class, 'show'])->whereNumber('bill')->name('show');
        Route::get('/{bill}/edit', [PurchaseBillController::class, 'edit'])->whereNumber('bill')->name('edit');
        Route::put('/{bill}', [PurchaseBillController::class, 'update'])->whereNumber('bill')->name('update');
        Route::post('/{bill}/confirm', [PurchaseBillController::class, 'confirm'])->whereNumber('bill')->name('confirm');
        Route::post('/{bill}/cancel', [PurchaseBillController::class, 'cancel'])->whereNumber('bill')->name('cancel');
    });

    /*
     * পরিশোধের সময়সূচি — কোন বিল কবে দিতে হবে (অর্থের মানচিত্র §৬)।
     * ⓘ বিলের শেষ তারিখ কেবল ক্রয় জানে, তাই পাতাটা এখানে।
     */
    Route::get('/payment-schedule', [PaymentScheduleController::class, 'index'])->name('payment_schedule.index');
    // ⭐ পরিশোধের প্রস্তাব — বাছা বিল থেকে খসড়া পরিশোধ (টাকা আসা-যাওয়ার পরিকল্পনা, ধাপ খ ১১, ৭ অক্টোবর ২০২৬)
    Route::post('/payment-schedule/propose', [PaymentScheduleController::class, 'propose'])->name('payment_schedule.propose');
    Route::get('/payment-proposals/{no}', [PaymentScheduleController::class, 'proposal'])->where('no', '[A-Za-z0-9\-/]+')->name('payment_schedule.proposal');
    // ⭐ ভা-২৩ — প্রস্তাবের পাতায় দেখা তালিকাটা এক সইয়ে (মোট আর তালিকা না মিললে কিছুই নয়; প্রতিটা কাগজ ইঞ্জিনের নিজের নিয়মে)
    Route::post('/payment-proposals/{no}/sign-all', [PaymentScheduleController::class, 'signAll'])->where('no', '[A-Za-z0-9\-/]+')->name('payment_schedule.sign_all');

    Route::prefix('payments')->name('payment.')->group(function () {
        Route::get('/', [PaymentController::class, 'index'])->name('index');
        Route::get('/create', [PaymentController::class, 'create'])->name('create');
        Route::post('/', [PaymentController::class, 'store'])->name('store');
        // ⭐ খাতায় যা যাবে — পোস্টের আগে, কিছু না লিখে (নকশা #১০; মালিক, ২১ অক্টোবর ২০২৬)
        Route::post('/simulate', [PaymentController::class, 'simulate'])->name('simulate');
        // ⭐ স্লিপ/TrxID আগে এই সরবরাহকারীকে দেওয়া পরিশোধে আছে কি না — লেখার সাথে সাথে, কিছু না লিখে (মিল-তালিকা #৫)
        Route::get('/slip-check', [PaymentController::class, 'slipCheck'])->name('slip_check');
        Route::get('/{payment}', [PaymentController::class, 'show'])->whereNumber('payment')->name('show');
        Route::get('/{payment}/edit', [PaymentController::class, 'edit'])->whereNumber('payment')->name('edit');
        Route::put('/{payment}', [PaymentController::class, 'update'])->whereNumber('payment')->name('update');
        Route::post('/{payment}/confirm', [PaymentController::class, 'confirm'])->whereNumber('payment')->name('confirm');
        Route::post('/{payment}/cancel', [PaymentController::class, 'cancel'])->whereNumber('payment')->name('cancel');
    });

    Route::prefix('returns')->name('return.')->group(function () {
        Route::get('/', [PurchaseReturnController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseReturnController::class, 'create'])->name('create');
        Route::post('/', [PurchaseReturnController::class, 'store'])->name('store');
        Route::get('/{return}', [PurchaseReturnController::class, 'show'])->whereNumber('return')->name('show');
        Route::get('/{return}/edit', [PurchaseReturnController::class, 'edit'])->whereNumber('return')->name('edit');
        Route::put('/{return}', [PurchaseReturnController::class, 'update'])->whereNumber('return')->name('update');
        Route::post('/{return}/confirm', [PurchaseReturnController::class, 'confirm'])->whereNumber('return')->name('confirm');
        // ⭐ নিশ্চিতের আগে সারাংশ — পপ-আপের ভিতর ([[PurchaseReturnOverviewController]], ৪ অক্টোবর ২০২৬)
        Route::post('/{return}/overview', \App\Modules\Purchase\Http\Controllers\PurchaseReturnOverviewController::class)->whereNumber('return')->name('overview');
        Route::post('/{return}/cancel', [PurchaseReturnController::class, 'cancel'])->whereNumber('return')->name('cancel');
    });

    // ⭐ ক্রয়ের খরচ — ক্রয় ইনভয়েস/GRN অনুযায়ী (নমুনা v6 গ, ২১ নভেম্বর ২০২৬; [[PurchaseCostReportController]])
    Route::get('/landed-cost', [\App\Modules\Purchase\Http\Controllers\PurchaseCostReportController::class, 'index'])->name('cost_report.index');

    Route::get('/reports/{slug}', [PurchaseReportController::class, 'show'])->name('report.show');

    // ⭐ কোম্পানির সাথে সংযোগ — ডিস্ট্রিবিউটরের ABOS থেকে কোম্পানির সেলস ইন্টেলিজেন্সে (নমুনা v5 পর্দা ২৩–২৫, ৫ ডিসেম্বর ২০২৬)
    require __DIR__.'/company_link.php';
});
