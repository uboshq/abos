<?php

declare(strict_types=1);

use App\Http\Middleware\EnsurePortalStillOpen;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use App\Modules\Sales\Http\Controllers\ChallanSampleController;
use App\Modules\Sales\Http\Controllers\CollectionController;
use App\Modules\Sales\Http\Controllers\CommissionClaimController;
use App\Modules\Sales\Http\Controllers\DeliveryChallanController;
use App\Modules\Sales\Http\Controllers\DepositClaimController;
use App\Modules\Sales\Http\Controllers\DirectSaleController;
use App\Modules\Sales\Http\Controllers\ChallanParcelController;
use App\Modules\Sales\Http\Controllers\InvoicePayController;
use App\Modules\Sales\Http\Controllers\InvoiceSampleController;
use App\Modules\Sales\Http\Controllers\LeadController;
use App\Modules\Sales\Http\Controllers\LotTraceController;
use App\Modules\Sales\Http\Controllers\OpportunityController;
use App\Modules\Sales\Http\Controllers\OrderSampleController;
use App\Modules\Sales\Http\Controllers\PortalController;
use App\Modules\Sales\Http\Controllers\PosController;
use App\Modules\Sales\Http\Controllers\PrintQueueController;
use App\Modules\Sales\Http\Controllers\ReceiptSampleController;
use App\Modules\Sales\Http\Controllers\RouteAccountController;
use App\Modules\Sales\Http\Controllers\MarginReportController;
use App\Modules\Sales\Http\Controllers\GatePassController;
use App\Modules\Sales\Http\Controllers\LoadingSheetController;
use App\Modules\Sales\Http\Controllers\SalesInvoiceController;
use App\Modules\Sales\Http\Controllers\SalesOverviewController;
use App\Modules\Sales\Http\Controllers\DeliveryScanController;
use App\Modules\Sales\Http\Controllers\DeliveryStageController;
use App\Modules\Sales\Http\Controllers\SalesOrderController;
use App\Modules\Sales\Http\Controllers\SalesQuotationController;
use App\Modules\Sales\Http\Controllers\SalesPrintController;
use App\Modules\Sales\Http\Controllers\SalesReportController;
use App\Modules\Sales\Http\Controllers\SalesReturnController;
use App\Modules\Sales\Http\Controllers\SalesReturnReasonReportController;
use App\Modules\Sales\Http\Controllers\SalesTargetController;
use App\Modules\Sales\Http\Controllers\SchemeController;
use App\Modules\Sales\Http\Controllers\ShiftController;
use App\Modules\Sales\Http\Controllers\ShipmentController;
use App\Modules\Sales\Services\InvoicePayLinks;
use App\Modules\Sales\TokenDoors\InvoicePayLinkDoor;
use App\Modules\Sales\TokenDoors\InvoicePaymentTryDoor;
use Illuminate\Support\Facades\Route;

/*
 * Sales মডিউলের রুট — ModuleServiceProvider নিজে নিবন্ধন করে (সেকশন ১৯.৩)।
 * স্থির পথ {model}-এর আগে, আর {model} সংখ্যায় বাঁধা।
 */

/*
 * ⭐ কাগজের QR-এর দরজা — মালিকের নির্দেশ, ৩০ সেপ্টেম্বর ২০২৬: *"ekta qr add korbe zate mobile scane
 * korei delivery dap gulo complate …"* আর *"ekoi code dilar scane kore tar hisab r invoice dekte pare"*।
 *
 * ⓘ লগইনের বাইরে, কারণ একই QR কর্মী আর ডিলার দুজনেই স্ক্যান করেন — কে এসেছেন তা controller দেখে
 * ঠিক করে কোন দরজায় পাঠাবে ([[DeliveryScanController::open()]])। ⛔ এই পাতা নিজে কিছু দেখায় না,
 * কিছু বদলায় না; `public_id` কেবল UUID-র আকারে মানা হয়।
 */
Route::get('/scan/{publicId}', [DeliveryScanController::class, 'open'])->where('publicId', '[0-9a-fA-F-]{36}')->name('scan');

/* ⭐ সই-করা QR — ছাপা কাগজের নতুন QR এখানে আসে, তারপর উপরের দরজায় (১ অক্টোবর ২০২৬, [[QrScanController]]) */
Route::get('/q/{token}', [\App\Modules\Sales\Http\Controllers\QrScanController::class, 'open'])->where('token', '[A-Za-z0-9_-]{38}')->name('qr');

// ⭐ বিলের অনলাইন পরিশোধ — গ্রাহক, লগইন ছাড়া; টোকেনের দরজা কোম্পানি বসায় ([[InvoicePayController]], ২ জানুয়ারি ২০২৭)
Route::group(['middleware' => ['throttle:60,1,sales.bill_pay'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/bill-pay/{token}', [InvoicePayController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(TokenDoor::for(InvoicePayLinkDoor::class))->name('bill_pay');
    Route::post('/bill-pay/{token}', [InvoicePayController::class, 'start'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(['throttle:10,1,sales.bill_pay.start', TokenDoor::for(InvoicePayLinkDoor::class)])->name('bill_pay.start');
    Route::get('/bill-pay/done/{tran}', [InvoicePayController::class, 'done'])->where('tran', InvoicePayLinks::TRAN_SHAPE)
        ->middleware(TokenDoor::for(InvoicePaymentTryDoor::class))->name('bill_pay.done');
});

Route::middleware('auth')->prefix('sales')->group(function () {
    Route::post('/invoices/{invoice}/pay-link', [InvoicePayController::class, 'make'])->whereNumber('invoice')
        ->middleware(['can:sales.collection.create', 'throttle:30,1,sales.invoice.pay_link'])->name('invoice.pay_link');


    // ⭐ মজুদ ধরে রাখা — মজুদের তালিকার সারির মেনু থেকে পপআপে (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; [[CustomerHoldController]])
    Route::prefix('customer-holds')->name('customer_hold.')->group(function () {
        // ⓘ খোলে মজুদের তালিকার ⋮ থেকে — বাঁয়ে মজুদের মেনু আর পথ-রেখা থাকে ([[MenuBuilder::onThisScreen()]]; মালিক, MRG, ২০ ডিসেম্বর ২০২৬)
        Route::get('/product/{product}', [\App\Modules\Sales\Http\Controllers\CustomerHoldController::class, 'create'])->whereNumber('product')->name('create')
            ->defaults('_menu_row', 'inventory.stock.index');
        Route::post('/product/{product}', [\App\Modules\Sales\Http\Controllers\CustomerHoldController::class, 'store'])->whereNumber('product')->name('store');
        Route::post('/{hold}/release', [\App\Modules\Sales\Http\Controllers\CustomerHoldController::class, 'release'])->whereNumber('hold')->name('release');
    });

    // ⭐ টাকা ফেরত — গ্রাহকের জমা নগদে, আর মালিকের কাছে আসা অনুরোধ (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; [[CounterRefundController]])
    Route::prefix('refunds')->name('refund.')->group(function () {
        Route::get('/customer/{customer}', [\App\Modules\Sales\Http\Controllers\CounterRefundController::class, 'create'])->whereNumber('customer')->name('advance.create');
        Route::post('/customer/{customer}', [\App\Modules\Sales\Http\Controllers\CounterRefundController::class, 'store'])->whereNumber('customer')->name('advance.store');
        Route::get('/{refund}', [\App\Modules\Sales\Http\Controllers\CounterRefundController::class, 'show'])->whereNumber('refund')->name('show');
        Route::post('/{refund}/approve', [\App\Modules\Sales\Http\Controllers\CounterRefundController::class, 'approve'])->whereNumber('refund')->name('approve');
        Route::post('/{refund}/reject', [\App\Modules\Sales\Http\Controllers\CounterRefundController::class, 'reject'])->whereNumber('refund')->name('reject');
    });

    /*
     * কাউন্টার — সবচেয়ে উপরে, কারণ দিনের সবচেয়ে বেশি ব্যবহৃত পর্দা এটাই।
     */
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');

        // ⭐ কাউন্টার খোলা — নমুনার পর্দা ১ (মালিকের ok, ৮ ডিসেম্বর ২০২৬): চার ধাপ, না-দেখে গোনা, যিনি টাকা দিলেন তাঁর পিন
        Route::get('/open', [\App\Modules\Sales\Http\Controllers\CounterOpenController::class, 'show'])->name('open');
        Route::post('/open', [\App\Modules\Sales\Http\Controllers\CounterOpenController::class, 'store'])->name('open.store');

        // ⭐ নমুনার চাবি Ctrl+T টাকা তোলা · Ctrl+H না-দেখে গুনে বন্ধ (৯ ডিসেম্বর ২০২৬) — নিজের শিফটে, সাক্ষীর পিনে / নোট ধরে গোনায়
        Route::post('/shift/{shift}/pickup', [\App\Modules\Sales\Http\Controllers\CounterDeskController::class, 'pickup'])->whereNumber('shift')->name('pickup');
        // ⭐ ব্যাংকে জমা — দিনশেষের নগদ, স্লিপ নম্বর আর সাক্ষীর পিনে ([[ShiftMovements::bankDeposit()]]; POS ডেমো gate, ১০ ডিসেম্বর ২০২৬:
        //   সেবা ছিল, ডাকার দরজা ছিল না)। খোলা বা বন্ধ — দুই শিফটেই (বন্ধের পরে Z-এর গোনা টাকা থেকে)
        Route::post('/shift/{shift}/bank-deposit', [\App\Modules\Sales\Http\Controllers\CounterDeskController::class, 'bankDeposit'])->whereNumber('shift')
            ->middleware('throttle:30,1,pos-bank-deposit')->name('bank_deposit');
        Route::get('/shift/{shift}/close', [\App\Modules\Sales\Http\Controllers\CounterDeskController::class, 'closing'])->whereNumber('shift')->name('close');
        Route::post('/shift/{shift}/close', [\App\Modules\Sales\Http\Controllers\CounterDeskController::class, 'close'])->whereNumber('shift')->name('close.store');
        Route::post('/shift/{shift}/x', [\App\Modules\Sales\Http\Controllers\CounterDeskController::class, 'x'])->whereNumber('shift')->name('x');
        Route::post('/shift/{shift}/drawer', [\App\Modules\Sales\Http\Controllers\CounterDeskController::class, 'drawer'])->whereNumber('shift')->name('drawer');
        Route::post('/', [PosController::class, 'checkout'])->name('checkout');
        Route::get('/lookup', [PosController::class, 'lookup'])->name('lookup');
        // ⭐ পাতা খোলার পরে নতুন পণ্য — রিফ্রেশ ছাড়া খোঁজায় (মালিক, ২১ ডিসেম্বর ২০২৬)
        Route::get('/fresh', [PosController::class, 'fresh'])->middleware('throttle:60,1,sales-pos-fresh')->name('fresh');
        // ⭐ কাউন্টার খোলা থাকলে সেশন জাগিয়ে রাখা আর নতুন CSRF চাবি — কিছু পড়ে না, কিছু লেখে না
        Route::get('/alive', [PosController::class, 'alive'])->middleware('throttle:30,1,sales.alive')->name('alive');
        // ⓘ পরিশোধের পরের অপেক্ষার মাপ — কেবল সংখ্যা, লগে ([[PosController::timing()]])
        Route::post('/timing', [PosController::class, 'timing'])->middleware('throttle:30,1,sales.timing')->name('timing');
        // ⓘ Alt+I পিস বাছুন — এই পণ্যের পিসগুলো, কেবল পড়া (গ্যাজেট কাউন্টার, ১১ ডিসেম্বর ২০২৬)
        Route::get('/pieces', [PosController::class, 'pieces'])->name('pieces');
        Route::get('/elsewhere', [PosController::class, 'elsewhere'])->name('elsewhere');
        // ⓘ বিলের ভাগ — পণ্যের ভাগ ধরে যোগফল, করযোগ্য, ভ্যাট; কেবল জিজ্ঞেস ([[CounterSplitController]], অ্যাপোলো ১১)
        Route::get('/split', \App\Modules\Sales\Http\Controllers\CounterSplitController::class)->middleware('can:sales.pos')->name('split');
        // ⓘ ওষুধ: এই গুদামের ব্যাচ আর মেয়াদ, FEFO ক্রমে — কেবল পড়া ([[CounterBatchController]], ১৮ ডিসেম্বর ২০২৬)
        Route::get('/batches', \App\Modules\Sales\Http\Controllers\CounterBatchController::class)->middleware('can:sales.pos')->name('batches');
        // ⓘ খুঁজে না-পাওয়া, মজুদ-শূন্য পণ্য + অন্য শাখার মজুদ ([[PosController::outOfStock()]], ১৮ ডিসেম্বর ২০২৬)
        // ⓘ হাতে লেখা বিলের তালিকা ([[PosController::manualBills()]], ১৮ ডিসেম্বর ২০২৬)
        Route::get('/manual-bills', [PosController::class, 'manualBills'])->name('manual_bills');
        Route::get('/out-of-stock', [PosController::class, 'outOfStock'])->middleware('throttle:60,1,sales.out_of_stock')->name('out_of_stock');
        // ⓘ কেবল দাম জিজ্ঞেস — কিছু লেখে না, তাই GET (কার্টটা query-তে); বসে বিল পাকা হওয়ার সময়
        Route::get('/offers', [PosController::class, 'offers'])->name('offers');
        Route::get('/coupon', [PosController::class, 'coupon'])->name('coupon');
        // ⭐ বাংলা QR ধাপ খ — এই বিলের টাকাসহ QR (মালিক, ১২ ডিসেম্বর ২০২৬); কিছু লেখে না
        Route::get('/bill-qr', [PosController::class, 'billQr'])->middleware('throttle:60,1,pos-bill-qr')->name('bill_qr');
        // ⭐ কার্ড মেশিন (ECR) — অঙ্ক মেশিনে, ফল দেখা, স্লিপ থেকে হাতে, বাতিল (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই")
        Route::post('/card-charge', [\App\Modules\Sales\Http\Controllers\CardChargeController::class, 'start'])
            ->middleware('throttle:30,1,pos-card-charge')->name('card_charge.start');
        Route::get('/card-charge/{charge}', [\App\Modules\Sales\Http\Controllers\CardChargeController::class, 'show'])
            ->whereUuid('charge')->middleware('throttle:120,1,pos-card-charge-show')->name('card_charge.show');
        Route::post('/card-charge/{charge}/by-hand', [\App\Modules\Sales\Http\Controllers\CardChargeController::class, 'byHand'])
            ->whereUuid('charge')->middleware('throttle:30,1,pos-card-charge')->name('card_charge.by_hand');
        Route::post('/card-charge/{charge}/cancel', [\App\Modules\Sales\Http\Controllers\CardChargeController::class, 'cancel'])
            ->whereUuid('charge')->middleware('throttle:30,1,pos-card-charge')->name('card_charge.cancel');

        /*
         * কাউন্টারে ধরে রাখা বিল — ক্রেতা টাকা আনতে গেছেন।
         *
         * তোলাটা POST, GET নয়: তোলার সময় বিলটার parked_at মুছে যায়,
         * অর্থাৎ অবস্থা বদলায়। GET হলে ব্রাউজারের prefetch বা কারো
         * পাঠানো লিংকেই বিলটা কাউন্টারের তালিকা থেকে হারিয়ে যেত।
         */
        Route::post('/park', [PosController::class, 'park'])->name('park');
        // ⭐ কাউন্টার থেকেই নতুন গ্রাহক (মালিক, ১৫ ডিসেম্বর ২০২৬)
        Route::post('/customer', [\App\Modules\Sales\Http\Controllers\CounterCustomerController::class, 'store'])->middleware('throttle:30,1,sales.customer.store')->name('customer.store');

        Route::post('/{invoice}/resume', [PosController::class, 'resume'])
            ->whereNumber('invoice')->name('resume');
        // ⭐ ম্যানেজারের মোবাইলে অনুমোদন — কাউন্টার কয়েক সেকেন্ড পরপর অবস্থা দেখে (নমুনা v2 অমিল ৯৪); কেবল পড়া
        Route::get('/{invoice}/approval', [PosController::class, 'approvalState'])
            ->whereNumber('invoice')->middleware('throttle:120,1,sales.approval_state')->name('approval_state');

        /*
         * কাউন্টার থেকেই ফেরত।
         *
         * খোঁজাটা GET (কিছু বদলায় না), নেওয়াটা POST — মাল গুদামে ফেরে,
         * খাতায় দাখিলা বসে, আর টাকা ড্রয়ার থেকে যেতে পারে।
         */
        Route::get('/bill', [PosController::class, 'bill'])->name('bill');
        Route::post('/return', [PosController::class, 'takeBack'])->name('return');
        // ⭐ পুরনো কেনা (BB-…) — টাকা ড্রয়ার থেকে; ভুল PIN-এর গোনা থামাতে ধীর ([[TradeInService::buyBack()]])
        // ⭐ বদলের পর্দা (s3) — গ্রাহকের ফোনের IMEI আমাদের খাতায়: মূল বিল, মডেল; কেবল পড়া
        Route::get('/trade-lookup', \App\Modules\Sales\Http\Controllers\CounterTradeLookupController::class)->middleware('throttle:60,1,sales.trade_lookup')->name('trade_lookup');
        // ⭐ একই NID বারবার — কেবল সতর্কতা ([[SellerRepeats]])
        Route::post('/seller-check', \App\Modules\Sales\Http\Controllers\CounterSellerCheckController::class)->middleware('throttle:60,1,sales.seller_check')->name('seller_check');
        Route::post('/gift-card', [PosController::class, 'giftCard'])->middleware('throttle:60,1,sales.gift_card')->name('gift_card');
        // ⭐ পয়েন্ট ভাঙানোর সম্মতি — গ্রাহকের মোবাইলে কোড, তারপর মেলানো ([[PointsOtp]]); ধীর, কোড আন্দাজ ঠেকাতে
        Route::post('/points-otp', [PosController::class, 'pointsOtp'])->middleware('throttle:6,1,pos-points-otp')->name('points_otp');
        Route::post('/points-verify', [PosController::class, 'pointsVerify'])->middleware('throttle:20,1,pos-points-verify')->name('points_verify');
        // ⭐ পর্দা-লক (Ctrl+L) — সেশনে তালা বসে আর নিজের কাউন্টার-পিনে ওঠে ([[CounterLockController]]); পিন আন্দাজ ঠেকাতে ধীর
        Route::put('/screen-lock', [\App\Modules\Sales\Http\Controllers\CounterLockController::class, 'lock'])->middleware('throttle:30,1,pos-screen-lock')->name('lock');
        Route::delete('/screen-lock', [\App\Modules\Sales\Http\Controllers\CounterLockController::class, 'unlock'])->middleware('throttle:20,1,pos-screen-unlock')->name('unlock');
        Route::post('/buy-back', [PosController::class, 'buyBack'])->middleware('throttle:30,1,pos-buy-back')->name('buy_back');
        // ⭐ পুরনো কেনা ম্যানেজারের মোবাইলে — কাউন্টার অবস্থা দেখে (কেবল পড়া), সই এলে শেষ করে
        Route::get('/buy-back/{trade}/approval', [PosController::class, 'buyApprovalState'])
            ->whereNumber('trade')->middleware('throttle:120,1,sales.buy_approval_state')->name('buy_approval_state');
        Route::post('/buy-back/{trade}/finish', [PosController::class, 'buyFinish'])
            ->whereNumber('trade')->middleware('throttle:30,1,pos-buy-back')->name('buy_finish');
    });

    /*
     * সরাসরি বিক্রয় — অর্ডার ছাড়াই মাল ও বিল, এক চাপে।
     *
     * তালিকার কোনো পর্দা নেই: যা তৈরি হয় সেগুলো চালান ও বিলের তালিকাতেই
     * দেখা যায়। আলাদা তালিকা রাখলে একই চালান দুই জায়গায় থাকত, আর
     * "কত মাল বেরিয়েছে" প্রশ্নের দুইটা উত্তর হত।
     */
    /*
     * ⭐ মেনুতে আগে বসানো পর্দা — উদ্ধৃতি ও বিক্রয় আদেশ (মালিক, ২৮ সেপ্টেম্বর ২০২৬)।
     * ⓘ নাম তালিকার বাইরে হলে ৪০৪ ([[PlannedScreenController::SCREENS]])।
     */
    /*
     * ⭐ মূল্য তালিকা — পণ্যের বিক্রয়-দাম, সারি থেকেই বদলানো (মালিক, ২৭ সেপ্টেম্বর ২০২৬)।
     * ⓘ দেখা sales.order.view, বদলানো inventory.product.update — কন্ট্রোলারের middleware()-এ।
     */
    Route::prefix('price-list')->name('price_list.')->group(function () {
        Route::get('/', [\App\Modules\Sales\Http\Controllers\PriceListController::class, 'index'])->name('index');
        // ⭐ এই গ্রাহকের দর — কাউন্টার, আদেশ, উদ্ধৃতি ([[PriceQuoteController]], দর তালিকা, ৫ অক্টোবর ২০২৬)
        Route::get('/quote', [\App\Modules\Sales\Http\Controllers\PriceQuoteController::class, 'quote'])->name('quote');
        Route::put('/{product}', [\App\Modules\Sales\Http\Controllers\PriceListController::class, 'update'])
            ->whereNumber('product')->name('update');
        Route::get('/{product}/history', [\App\Modules\Sales\Http\Controllers\PriceListController::class, 'history'])
            ->whereNumber('product')->name('history');
    });

    /*
     * ⭐ দর তালিকা — গ্রাহক, ধরন, এলাকা, সবার; পণ্যপ্রতি দর ও মেয়াদ (৫ অক্টোবর ২০২৬; [[PriceBookController]])।
     * ⓘ দেখা sales.price_list.view, বসানো sales.price_list.manage — কন্ট্রোলারের middleware()-এ।
     */
    Route::prefix('price-lists')->name('price_book.')->group(function () {
        $c = \App\Modules\Sales\Http\Controllers\PriceBookController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/create', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->name('store');
        Route::get('/{list}', [$c, 'show'])->whereNumber('list')->name('show');
        Route::get('/{list}/edit', [$c, 'edit'])->whereNumber('list')->name('edit');
        Route::put('/{list}', [$c, 'update'])->whereNumber('list')->name('update');
        Route::post('/{list}/items', [$c, 'storeItems'])->whereNumber('list')->name('items.store');
        Route::delete('/{list}/items/{item}', [$c, 'destroyItem'])->whereNumber(['list', 'item'])->name('items.destroy');
        Route::get('/{list}/history/{product}', [$c, 'history'])->whereNumber(['list', 'product'])->name('history');
    });

    /*
     * ⭐ দাম বদলের কাগজ (PCH) — একসাথে অনেক পণ্যের দাম, অনুমোদন পেরিয়ে (মালিকের "ওকে" দেওয়া নমুনা, ১২ ডিসেম্বর ২০২৬;
     *   [[PriceChangeController]])। ⓘ দেখা sales.price_change.view, তোলা sales.price_change.create — কন্ট্রোলারের middleware()-এ।
     */
    Route::prefix('price-changes')->name('price_change.')->group(function () {
        $c = \App\Modules\Sales\Http\Controllers\PriceChangeController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/create', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->middleware('throttle:30,1,sales.store')->name('store');
        Route::get('/{change}', [$c, 'show'])->whereNumber('change')->name('show');
    });

    Route::get('/planned/{screen}', [\App\Modules\Sales\Http\Controllers\PlannedScreenController::class, 'show'])
        ->name('planned');

    /*
     * ⭐ ডেলিভারি অর্ডার — প্রতিটা বিক্রির চালান, ধাপের ট্যাবে (মালিকের সিদ্ধান্ত, ২৮ সেপ্টেম্বর
     * ২০২৬)। ⓘ কেবল দেখা, তাই একটাই GET।
     */
    Route::get('/do', [\App\Modules\Sales\Http\Controllers\DeliveryOrderController::class, 'index'])->name('do.index');

    /*
     * ⭐ আসল DO কাগজের ডেস্ক — "DO Create & List" (মালিক, ২ অক্টোবর ২০২৬; [[DeliveryOrderDeskController]])।
     * ⓘ মেনুর "ডেলিভারি অর্ডার (DO)" ভাঁজ এখানে আসে; উপরের পুরনো `/do` কাউন্টারের চালানের ধাপ।
     */
    // ⭐ পুরনো পণ্যের বিক্রেতা — কার কাছ থেকে কতবার, কত টাকার (মালিক, ২৯ ডিসেম্বর ২০২৬; [[UsedSellerController]])
    Route::prefix('used-sellers')->name('used_seller.')->group(function () {
        Route::get('/', [\App\Modules\Sales\Http\Controllers\UsedSellerController::class, 'index'])->name('index');
        Route::get('/{seller}', [\App\Modules\Sales\Http\Controllers\UsedSellerController::class, 'show'])->whereNumber('seller')->name('show');
    });

    // ⭐ ফার্মেসির ডাক্তারের তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬); quick = কাউন্টার থেকে এক ধাপে নতুন ডাক্তার (JSON)
    Route::prefix('doctors')->name('doctor.')->group(function () {
        Route::get('/', [\App\Modules\Sales\Http\Controllers\DoctorController::class, 'index'])->name('index');
        Route::get('/create', [\App\Modules\Sales\Http\Controllers\DoctorController::class, 'create'])->name('create');
        Route::post('/', [\App\Modules\Sales\Http\Controllers\DoctorController::class, 'store'])->name('store');
        Route::post('/quick', [\App\Modules\Sales\Http\Controllers\DoctorController::class, 'quick'])->middleware('throttle:60,1,sales.quick')->name('quick');
        Route::get('/{doctor}/edit', [\App\Modules\Sales\Http\Controllers\DoctorController::class, 'edit'])->whereNumber('doctor')->name('edit');
        Route::put('/{doctor}', [\App\Modules\Sales\Http\Controllers\DoctorController::class, 'update'])->whereNumber('doctor')->name('update');
    });

    Route::prefix('delivery-orders')->name('delivery_order.')->group(function () {
        Route::get('/', [\App\Modules\Sales\Http\Controllers\DeliveryOrderDeskController::class, 'index'])->name('index');
        Route::get('/create', [\App\Modules\Sales\Http\Controllers\DeliveryOrderDeskController::class, 'create'])->name('create');
        Route::post('/', [\App\Modules\Sales\Http\Controllers\DeliveryOrderDeskController::class, 'store'])->name('store');
        Route::get('/{order}', [\App\Modules\Sales\Http\Controllers\DeliveryOrderDeskController::class, 'show'])->whereNumber('order')->name('show');
        Route::post('/{order}/submit', [\App\Modules\Sales\Http\Controllers\DeliveryOrderDeskController::class, 'submit'])->whereNumber('order')->name('submit');
        Route::post('/{order}/quantities', [\App\Modules\Sales\Http\Controllers\DeliveryOrderDeskController::class, 'quantities'])->whereNumber('order')->name('quantities');
    });

    Route::prefix('direct')->name('direct.')->group(function () {
        Route::get('/', [DirectSaleController::class, 'create'])->name('create');
        Route::post('/', [DirectSaleController::class, 'store'])->name('store');
        // ⭐ নিশ্চিতের আগে সারাংশ — পপ-আপের ভিতর ([[DirectSaleOverviewController]], ৪ অক্টোবর ২০২৬)
        Route::post('/overview', \App\Modules\Sales\Http\Controllers\DirectSaleOverviewController::class)->name('overview');
        // ⭐ "ক্রয়মূল্য"-এর পপআপ — শেষ ক্রয়ের দর, আনলোডিং, মোট খরচ (মালিক, ২৬ নভেম্বর ২০২৬); চাবি নিয়ামকের ভিতরে (`sales.cost.view`)
        Route::get('/cost/{product}', \App\Modules\Sales\Http\Controllers\DirectSaleCostController::class)->whereNumber('product')->name('cost');

        /*
         * ⭐ রাখা খসড়া বাতিল — মালিকের নির্দেশ, ২৬ সেপ্টেম্বর ২০২৬: খোলা খসড়া
         * থাকলে নতুন বিল নয়; আগে "conf … batil … edit"। ⓘ চাবিটা কাউন্টারের
         * নিজের (নিয়ামকের `can:sales.challan.create`) — খসড়াটা ঐ কাউন্টারেরই।
         */
        Route::post('/drafts/{invoice}/discard', [DirectSaleController::class, 'discard'])->name('discard');
        // ⭐ বিল বাতিল (Ctrl+X) — পাকা হওয়ার আগে, কারণসহ, অডিটে (মালিক, ৪ অক্টোবর ২০২৬)
        Route::post('/void', [DirectSaleController::class, 'void'])->name('void');

        /*
         * ⭐ রাখা খসড়ার তালিকা — মালিকের নির্দেশ, ২৮ সেপ্টেম্বর ২০২৬: *"সরাসরি
         * বিক্রয় menu er pore ro ekta menu … খসড়া"*। ⓘ কেবল দেখা আর খোলা —
         * খসড়া বানানো ও পাকা করা কাউন্টারেই, তাই একই চাবি।
         */
        Route::get('/drafts', [DirectSaleController::class, 'drafts'])->name('drafts');
        // ⓘ খসড়া সরিয়ে রাখা ও ফেরানো — তালিকার বোতাম (মালিক, ২৮ সেপ্টেম্বর ২০২৬)
        Route::post('/drafts/{invoice}/pause', [DirectSaleController::class, 'pauseDraft'])->name('draft_pause');
        Route::post('/drafts/{invoice}/resume', [DirectSaleController::class, 'resumeDraft'])->name('draft_resume');
        // ⓘ সইয়ের অপেক্ষা থেকে খসড়ায় ফেরানো — কেবল যিনি পাঠিয়েছেন (মালিক, ২৮ সেপ্টেম্বর ২০২৬)
        Route::post('/drafts/{invoice}/withdraw', [DirectSaleController::class, 'withdrawHeld'])->name('draft_withdraw');
        // ⭐ সই হয়েছে, শেষ হয়নি — আবার চেষ্টা আর খসড়ায় ফেরান (লাইভ DRF-0008, ৭ অক্টোবর ২০২৬)
        Route::post('/drafts/{invoice}/retry', [DirectSaleController::class, 'retrySigned'])->name('signed_retry');
        Route::post('/drafts/{invoice}/return', [DirectSaleController::class, 'returnSigned'])->name('signed_return');

        /*
         * এই মালে কতটা ফ্রি — সারি যোগ করার আগে জিজ্ঞাসা।
         *
         * ⓘ এটা প্রশ্ন, আদেশ নয় — ⚠️ কিছু বসায় না, কেবল সংখ্যাটা
         * বলে। দেয়ালটা [[DirectSaleService]]-এই থাকে।
         */
        Route::get('/free-allowed', [DirectSaleController::class, 'freeAllowed'])->name('free_allowed');
        // ⭐ কোম্পানির স্কিম — পণ্যটা শেষবার কত কিনে কত ফ্রি এসেছিল ("20 + 1"), ফ্রি-র বাক্সে (মালিক, ২৯ নভেম্বর ২০২৬)
        Route::get('/scheme', [DirectSaleController::class, 'scheme'])->name('scheme');
        // ⭐ এই ক্রেতার শেষ দর — নতুন কাউন্টারের নীল বাক্স ([[LastSaleRates]]; ২৮ নভেম্বর ২০২৬)। চাবি কন্ট্রোলারের (sales.challan.create)
        Route::get('/last-rates', [DirectSaleController::class, 'lastRates'])->name('last_rates');

        /*
         * ⭐ ডিপোর যাচাই — হিসাবে অনুমোদিত DO, "যাচাই করে বিক্রয়ে খুলুন" (বিক্রয়ের কাজের ধারা, ২ অক্টোবর ২০২৬, ধাপ ঙ)।
         * ⓘ কেবল দেখা; খোলা কাউন্টারেই (`create?source=do`)। চাবি কাউন্টারের ([[DepotCheckController]])।
         */
        Route::get('/depot-check', [\App\Modules\Sales\Http\Controllers\DepotCheckController::class, 'index'])->name('depot_check');
        Route::post('/depot-check/open', [\App\Modules\Sales\Http\Controllers\DepotCheckController::class, 'open'])->name('depot_check.open');
    });

    /*
     * ⭐ বিক্রয় উদ্ধৃতি — NEXUS §৮। ওদেশের আগে, কারণ কাগজটাও আদেশের আগের ধাপ।
     * ⓘ প্রতিটা ধাপ POST — অবস্থা বদলায়; কাগজ (`paper`) GET, কারণ ছাপা কিছু বদলায় না।
     */
    Route::prefix('quotations')->name('quotation.')->group(function () {
        Route::get('/', [SalesQuotationController::class, 'index'])->name('index');
        Route::get('/create', [SalesQuotationController::class, 'create'])->name('create');
        // ⭐ তুলনা আর সংস্করণ — মেনুর "আগে বসানো" দুই সারি এখন আসল পাতা (মালিকের আন্তর্জাতিক পরিকল্পনা, ৪ অক্টোবর ২০২৬)
        Route::get('/compare', [SalesQuotationController::class, 'compare'])->name('compare');
        Route::get('/revisions', [SalesQuotationController::class, 'revisions'])->name('revisions');
        Route::post('/', [SalesQuotationController::class, 'store'])->name('store');
        Route::get('/{quotation}', [SalesQuotationController::class, 'show'])->whereNumber('quotation')->name('show');
        Route::get('/{quotation}/edit', [SalesQuotationController::class, 'edit'])->whereNumber('quotation')->name('edit');
        Route::put('/{quotation}', [SalesQuotationController::class, 'update'])->whereNumber('quotation')->name('update');
        Route::post('/{quotation}/submit', [SalesQuotationController::class, 'submit'])->whereNumber('quotation')->name('submit');
        Route::post('/{quotation}/approve', [SalesQuotationController::class, 'approve'])->whereNumber('quotation')->name('approve');
        Route::post('/{quotation}/send', [SalesQuotationController::class, 'send'])->whereNumber('quotation')->name('send');
        Route::post('/{quotation}/accept', [SalesQuotationController::class, 'accept'])->whereNumber('quotation')->name('accept');
        Route::post('/{quotation}/reject', [SalesQuotationController::class, 'reject'])->whereNumber('quotation')->name('reject');
        Route::post('/{quotation}/revise', [SalesQuotationController::class, 'revise'])->whereNumber('quotation')->name('revise');
        Route::post('/{quotation}/cancel', [SalesQuotationController::class, 'cancel'])->whereNumber('quotation')->name('cancel');
        Route::post('/{quotation}/convert', [SalesQuotationController::class, 'convert'])->whereNumber('quotation')->name('convert');
        Route::get('/{quotation}/paper', [SalesQuotationController::class, 'paper'])->whereNumber('quotation')->name('paper');
    });

    /*
     * ⭐ লিড ও সুযোগ — NEXUS §৭। ⓘ আদেশের আগে, কারণ কাজের ধারায় খোঁজ আগে।
     * ⚠️ `{lead}`/`{opportunity}` সংখ্যা — কন্ট্রোলার নিজে খোঁজে (দেখার দেয়াল)।
     */
    Route::prefix('leads')->name('lead.')->group(function () {
        Route::get('/', [LeadController::class, 'index'])->name('index');
        Route::get('/create', [LeadController::class, 'create'])->name('create');
        Route::post('/', [LeadController::class, 'store'])->name('store');
        Route::get('/{lead}', [LeadController::class, 'show'])->whereNumber('lead')->name('show');
        Route::get('/{lead}/edit', [LeadController::class, 'edit'])->whereNumber('lead')->name('edit');
        Route::put('/{lead}', [LeadController::class, 'update'])->whereNumber('lead')->name('update');
        Route::post('/{lead}/convert', [LeadController::class, 'convert'])->whereNumber('lead')->name('convert');
    });

    Route::prefix('opportunities')->name('opportunity.')->group(function () {
        Route::get('/', [OpportunityController::class, 'index'])->name('index');
        Route::get('/pipeline', [OpportunityController::class, 'pipeline'])->name('pipeline');
        Route::get('/create', [OpportunityController::class, 'create'])->name('create');
        Route::post('/', [OpportunityController::class, 'store'])->name('store');
        Route::get('/{opportunity}', [OpportunityController::class, 'show'])->whereNumber('opportunity')->name('show');
        Route::get('/{opportunity}/edit', [OpportunityController::class, 'edit'])->whereNumber('opportunity')->name('edit');
        Route::put('/{opportunity}', [OpportunityController::class, 'update'])->whereNumber('opportunity')->name('update');
    });

    Route::prefix('orders')->name('order.')->group(function () {
        // ⭐ পাঠানোর আগের হিসাব আর লাইনের অফার — JSON (১ অক্টোবর ২০২৬, [[OrderStandingController]])
        Route::get('/standing/{customer}', [\App\Modules\Sales\Http\Controllers\OrderStandingController::class, 'standing'])->name('standing');
        Route::post('/offers', [\App\Modules\Sales\Http\Controllers\OrderStandingController::class, 'offers'])->name('offers');

        Route::get('/', [SalesOrderController::class, 'index'])->name('index');
        /*
         * ⭐ আদেশ কোথায় দাঁড়িয়ে — মালিকের চাওয়া, ১৯ সেপ্টেম্বর ২০২৬।
         * ⓘ `{order}`-এর আগে, কারণ "track" একটা স্থির পথ।
         */
        Route::get('/track', [SalesOrderController::class, 'track'])->name('track');
        Route::get('/create', [SalesOrderController::class, 'create'])->name('create');
        Route::post('/', [SalesOrderController::class, 'store'])->name('store');
        Route::get('/{order}', [SalesOrderController::class, 'show'])->whereNumber('order')->name('show');
        Route::get('/{order}/edit', [SalesOrderController::class, 'edit'])->whereNumber('order')->name('edit');
        Route::put('/{order}', [SalesOrderController::class, 'update'])->whereNumber('order')->name('update');
        Route::post('/{order}/confirm', [SalesOrderController::class, 'confirm'])->whereNumber('order')->name('confirm');
        // ⭐ নিশ্চিতের আগে সারাংশ — পপ-আপের ভিতর ([[SalesPaperOverviewController]], ৪ অক্টোবর ২০২৬)
        Route::post('/{order}/overview', [\App\Modules\Sales\Http\Controllers\SalesPaperOverviewController::class, 'order'])->whereNumber('order')->name('overview');
        Route::post('/{order}/cancel', [SalesOrderController::class, 'cancel'])->whereNumber('order')->name('cancel');
        // ⭐ বন্ধ — চাবি sales.order.close, কন্ট্রোলারের middleware()-এ
        Route::post('/{order}/close', [SalesOrderController::class, 'close'])->whereNumber('order')->name('close');
        // ⭐ নতুন ধারার দুই দরজা — চাবি কন্ট্রোলারের middleware()-এ (নকশার ধাপ ৮)
        Route::post('/{order}/quantities', [SalesOrderController::class, 'quantities'])->whereNumber('order')->name('quantities');
        Route::post('/{order}/reject-rest', [SalesOrderController::class, 'rejectRest'])->whereNumber('order')->name('reject_rest');
    });

    Route::prefix('challans')->name('challan.')->group(function () {
        Route::get('/', [DeliveryChallanController::class, 'index'])->name('index');
        Route::get('/create', [DeliveryChallanController::class, 'create'])->name('create');
        Route::post('/', [DeliveryChallanController::class, 'store'])->name('store');
        Route::get('/{challan}', [DeliveryChallanController::class, 'show'])->whereNumber('challan')->name('show');
        Route::get('/{challan}/edit', [DeliveryChallanController::class, 'edit'])->whereNumber('challan')->name('edit');
        Route::put('/{challan}', [DeliveryChallanController::class, 'update'])->whereNumber('challan')->name('update');
        Route::post('/{challan}/confirm', [DeliveryChallanController::class, 'confirm'])->whereNumber('challan')->name('confirm');
        // ⭐ নিশ্চিতের আগে সারাংশ — পপ-আপের ভিতর ([[SalesPaperOverviewController]], ৪ অক্টোবর ২০২৬)
        Route::post('/{challan}/overview', [\App\Modules\Sales\Http\Controllers\SalesPaperOverviewController::class, 'challan'])->whereNumber('challan')->name('overview');
        Route::post('/{challan}/cancel', [DeliveryChallanController::class, 'cancel'])->whereNumber('challan')->name('cancel');

        // ⭐ খসড়া চালানে অফার বসানো ও তোলা — অডিট §১১ ([[ChallanOffers]])
        Route::post('/{challan}/offers', [\App\Modules\Sales\Http\Controllers\ChallanOfferController::class, 'store'])->whereNumber('challan')->name('offer.store');
        Route::delete('/{challan}/offers/{line}/{offer}', [\App\Modules\Sales\Http\Controllers\ChallanOfferController::class, 'destroy'])
            ->whereNumber(['challan', 'line', 'offer'])->name('offer.destroy');
    });

    /*
     * শিপমেন্ট — গাড়ির একটা দিন।
     *
     * `settle` সারি ধরে, তাই ট্রিপ ও সারি দুইটাই ঠিকানায় থাকে — আর
     * কন্ট্রোলার মিলিয়ে দেখে সারিটা সত্যিই ওই ট্রিপের কি না, নাহলে
     * অন্য ট্রিপের সারিতে হাত দেওয়া যেত।
     */
    /*
     * লক্ষ্যমাত্রা — একটাই পর্দা, দেখা ও বসানো দুইটাই।
     *
     * দেখার চাবি আর বসানোর চাবি আলাদা: মালিক বসান, বিক্রয়কর্মী
     * নিজেরটা দেখেন — নিজের টার্গেট নিজে বদলাতে পারলে ওটা আর
     * টার্গেট থাকত না।
     */
    /*
     * ডিলারের কমিশন — কোম্পানির কাছে দাবি।
     *
     * তালিকাই প্রধান পর্দা, আর সিদ্ধান্ত সারি থেকেই। বসানোটা এখন
     * নিজের পাতায় (`/create`) — তালিকার নিচে গোঁজা ফর্মটা সরানো হয়েছে,
     * নকল করা হয়নি: দুইটা পথ থাকলে একদিন একটা বদলাত, অন্যটা নয়।
     * `show` নেই — একটা দাবির পুরো কথাটা সারিতেই ধরে।
     */
    /*
     * গ্রাহকদের তোলা জমার দাবি — ডিপোর দিক।
     *
     * সিদ্ধান্ত সারি থেকেই, আলাদা পাতায় নয়: দিনে বিশটা দাবি যাচাই
     * করতে গিয়ে প্রতিটার জন্য যাওয়া-আসা করলে কেউ আর তালিকাটা খুলত না।
     */
    Route::prefix('deposit-claims')->name('claim.')->group(function () {
        Route::get('/', [DepositClaimController::class, 'index'])->name('index');
        Route::post('/{claim}/accept', [DepositClaimController::class, 'accept'])
            ->whereNumber('claim')->name('accept');
        Route::post('/{claim}/reject', [DepositClaimController::class, 'reject'])
            ->whereNumber('claim')->name('reject');
        // ⭐ যাচাই শুরু — পাঠানো → যাচাই চলছে (টাকার পরিকল্পনা ১, ৭ অক্টোবর ২০২৬)
        Route::post('/{claim}/verify', [DepositClaimController::class, 'verify'])
            ->whereNumber('claim')->name('verify');
        // ⭐ স্লিপসহ জমার অনুরোধ — কর্মীর হাতে, আর হিসাবরক্ষকের স্লিপ দেখা (১ অক্টোবর ২০২৬, [[DepositRequestController]])
        Route::get('/request/new', [\App\Modules\Sales\Http\Controllers\DepositRequestController::class, 'create'])->name('request.create');
        Route::post('/request', [\App\Modules\Sales\Http\Controllers\DepositRequestController::class, 'store'])->name('request.store');
        Route::get('/{claim}/slip', [\App\Modules\Sales\Http\Controllers\DepositRequestController::class, 'slip'])
            ->whereNumber('claim')->name('slip');
        // ⭐ ব্যাংক স্টেটমেন্টে মেলানো, আর খাতায় ওঠা জমার মানি রিসিট (ধাপ গ, ১৮ নভেম্বর ২০২৬; [[DepositMatchController]])
        Route::get('/bank', [\App\Modules\Sales\Http\Controllers\DepositMatchController::class, 'index'])->name('match.index');
        Route::post('/bank/statement', [\App\Modules\Sales\Http\Controllers\DepositMatchController::class, 'load'])->name('match.load');
        Route::post('/bank/line', [\App\Modules\Sales\Http\Controllers\DepositMatchController::class, 'line'])->name('match.line');
        // ⭐ এক ব্যাংক-সারি, কয়েকটা খবর (মালিক, ২১ নভেম্বর ২০২৬; [[DepositMatchController::matchLine()]])
        Route::post('/bank/{line}/match', [\App\Modules\Sales\Http\Controllers\DepositMatchController::class, 'matchLine'])
            ->whereNumber('line')->name('match.many');
        Route::post('/{claim}/match', [\App\Modules\Sales\Http\Controllers\DepositMatchController::class, 'match'])
            ->whereNumber('claim')->name('match.store');
        Route::post('/{claim}/unmatch', [\App\Modules\Sales\Http\Controllers\DepositMatchController::class, 'unmatch'])
            ->whereNumber('claim')->name('match.unmatch');
        Route::get('/{claim}/receipt', [\App\Modules\Sales\Http\Controllers\DepositMatchController::class, 'receipt'])
            ->whereNumber('claim')->name('receipt');
    });

    /*
     * স্কিম — কমিশনের নিয়ম যেখানে লেখা থাকে।
     *
     * ধাপগুলো স্কিমের নিজের পাতায় বসে ও মুছে, তাই ওদের রুট স্কিমের
     * নিচেই — নাহলে একটা ধাপ কোন স্কিমের তা ঠিকানা দেখে বলা যেত না।
     */
    Route::prefix('schemes')->name('scheme.')->group(function () {
        Route::get('/', [SchemeController::class, 'index'])->name('index');

        // বসানোর পর্দা — `/{scheme}`-এর আগে, নাহলে "create" একটা id ভেবে ৪০৪
        Route::get('/create', [SchemeController::class, 'create'])->name('create');
        Route::post('/', [SchemeController::class, 'store'])->name('store');
        Route::get('/{scheme}', [SchemeController::class, 'show'])
            ->whereNumber('scheme')->name('show');
        Route::put('/{scheme}', [SchemeController::class, 'update'])
            ->whereNumber('scheme')->name('update');
        Route::post('/{scheme}/rules', [SchemeController::class, 'addRule'])
            ->whereNumber('scheme')->name('rule.add');
        Route::delete('/{scheme}/rules/{rule}', [SchemeController::class, 'removeRule'])
            ->whereNumber('scheme')->whereNumber('rule')->name('rule.remove');
        Route::post('/{scheme}/activate', [SchemeController::class, 'activate'])
            ->whereNumber('scheme')->name('activate');
        Route::post('/{scheme}/cancel', [SchemeController::class, 'cancel'])
            ->whereNumber('scheme')->name('cancel');
    });

    Route::prefix('commissions')->name('commission.')->group(function () {
        Route::get('/', [CommissionClaimController::class, 'index'])->name('index');

        // বসানোর পর্দা — `/{claim}`-এর আগে, নাহলে "create" একটা id ভেবে ৪০৪
        Route::get('/create', [CommissionClaimController::class, 'create'])->name('create');
        Route::post('/', [CommissionClaimController::class, 'store'])->name('store');
        Route::post('/{claim}/settle', [CommissionClaimController::class, 'settle'])
            ->whereNumber('claim')->name('settle');
        Route::post('/{claim}/reject', [CommissionClaimController::class, 'reject'])
            ->whereNumber('claim')->name('reject');
        Route::post('/{claim}/cancel', [CommissionClaimController::class, 'cancel'])
            ->whereNumber('claim')->name('cancel');
    });

    Route::prefix('targets')->name('target.')->group(function () {
        Route::get('/', [SalesTargetController::class, 'index'])->name('index');
        Route::post('/', [SalesTargetController::class, 'store'])->name('store');
    });

    // ⭐ ডিলারের মাসিক আদায়ের লক্ষ্য — বিলের "টার্গেট রিমাইন্ডার" (মালিক, ৩ অক্টোবর ২০২৬)
    Route::prefix('dealer-targets')->name('customer_target.')->group(function () {
        Route::get('/', [\App\Modules\Sales\Http\Controllers\CustomerTargetController::class, 'index'])->name('index');
        Route::post('/', [\App\Modules\Sales\Http\Controllers\CustomerTargetController::class, 'store'])->name('store');
    });

    // ⭐ পণ্যের মাসিক বিক্রির লক্ষ্য — পণ্য ধরে লক্ষ্য বনাম বিক্রয়ের জন্য (মালিক, ২৩ নভেম্বর ২০২৬)
    Route::prefix('product-targets')->name('product_target.')->group(function () {
        Route::get('/', [\App\Modules\Sales\Http\Controllers\ProductTargetController::class, 'index'])->name('index');
        Route::post('/', [\App\Modules\Sales\Http\Controllers\ProductTargetController::class, 'store'])->name('store');
    });

    // রুটের খাতা — তালিকা, একটা রুট, সাপ্তাহিক ছক আর মাসের লক্ষ্য (NEXUS §২৭)
    Route::prefix('routes')->name('route.')->group(function () {
        Route::get('/', [RouteAccountController::class, 'index'])->name('index');
        Route::get('/{location}', [RouteAccountController::class, 'show'])
            ->whereNumber('location')->name('show');
        Route::post('/{location}/visits', [RouteAccountController::class, 'assign'])
            ->whereNumber('location')->name('visit.assign');
        Route::post('/visits/{visit}/end', [RouteAccountController::class, 'end'])
            ->whereNumber('visit')->name('visit.end');
        Route::post('/{location}/target', [RouteAccountController::class, 'target'])
            ->whereNumber('location')->name('target');
    });

    Route::prefix('shipments')->name('shipment.')->group(function () {
        Route::get('/', [ShipmentController::class, 'index'])->name('index');
        Route::get('/create', [ShipmentController::class, 'create'])->name('create');
        Route::post('/', [ShipmentController::class, 'store'])->name('store');
        Route::get('/{shipment}', [ShipmentController::class, 'show'])->whereNumber('shipment')->name('show');
        Route::get('/{shipment}/edit', [ShipmentController::class, 'edit'])->whereNumber('shipment')->name('edit');
        Route::put('/{shipment}', [ShipmentController::class, 'update'])->whereNumber('shipment')->name('update');
        Route::post('/{shipment}/dispatch', [ShipmentController::class, 'dispatch'])
            ->whereNumber('shipment')->name('dispatch');
        Route::post('/{shipment}/lines/{line}/settle', [ShipmentController::class, 'settle'])
            ->whereNumber(['shipment', 'line'])->name('settle');
        Route::post('/{shipment}/close', [ShipmentController::class, 'close'])
            ->whereNumber('shipment')->name('close');
        Route::post('/{shipment}/cancel', [ShipmentController::class, 'cancel'])
            ->whereNumber('shipment')->name('cancel');
        // ⭐ ট্রিপের পরে-দেব ভাড়া দেওয়া (মালিক, ৭ অক্টোবর ২০২৬; সিদ্ধান্ত ঘ; [[ChallanFareController::payTrip()]])
        Route::post('/{shipment}/fare/pay', [\App\Modules\Sales\Http\Controllers\ChallanFareController::class, 'payTrip'])
            ->whereNumber('shipment')->name('fare.pay');
    });

    /*
     * ⭐ ডেলিভারির ধাপ — NEXUS §২১–২২। ⓘ ধাপ মাল নড়ায় না; নড়ায় চালান আর
     * ট্রিপ, ধাপ কেবল বলে কোথায় আছে ([[DeliveryStageService]])।
     */
    // ⭐ ডেলিভারি ট্র্যাকিং — প্রতিটা বিক্রি কোথায়, কে কখন (মালিক, ২ অক্টোবর ২০২৬; ফোনেরই হিসাব, [[SaleTracking]])
    Route::get('/tracking', [\App\Modules\Sales\Http\Controllers\SaleTrackingController::class, 'page'])->name('tracking.index');
    Route::get('/tracking/{kind}/{id}', [\App\Modules\Sales\Http\Controllers\SaleTrackingController::class, 'story'])
        ->where('kind', 'challan|order')->whereUuid('id')->name('tracking.show');

    Route::prefix('deliveries')->name('delivery.')->group(function () {
        /* ⭐ QR থেকে কর্মী — চাবি controller-এ (can:sales.delivery.view); `{challan}`-এর আগে */
        Route::get('/scan/{publicId}', [DeliveryScanController::class, 'staff'])->where('publicId', '[0-9a-fA-F-]{36}')->name('scan');
        Route::get('/', [DeliveryStageController::class, 'index'])->name('index');
        Route::get('/{challan}', [DeliveryStageController::class, 'show'])->whereNumber('challan')->name('show');
        Route::post('/{challan}/stage', [DeliveryStageController::class, 'move'])->whereNumber('challan')->name('move');
    });

    // ⭐ বাতিল-ইনভয়েসের পাতা আর ছাপা (৪ অক্টোবর ২০২৬)
    Route::get('/cancellations/{cancellation}', [\App\Modules\Sales\Http\Controllers\SalesInvoiceCancellationController::class, 'show'])
        ->whereNumber('cancellation')->name('cancellation.show');
    Route::get('/cancellations/{cancellation}/print', [SalesPrintController::class, 'cancellation'])
        ->whereNumber('cancellation')->name('cancellation.print');

    Route::prefix('invoices')->name('invoice.')->group(function () {
        Route::get('/', [SalesInvoiceController::class, 'index'])->name('index');
        Route::get('/create', [SalesInvoiceController::class, 'create'])->name('create');
        Route::post('/', [SalesInvoiceController::class, 'store'])->name('store');
        Route::get('/{invoice}', [SalesInvoiceController::class, 'show'])->whereNumber('invoice')->name('show');
        Route::get('/{invoice}/edit', [SalesInvoiceController::class, 'edit'])->whereNumber('invoice')->name('edit');
        Route::put('/{invoice}', [SalesInvoiceController::class, 'update'])->whereNumber('invoice')->name('update');
        Route::post('/{invoice}/confirm', [SalesInvoiceController::class, 'confirm'])->whereNumber('invoice')->name('confirm');
        // ⭐ নিশ্চিতের আগে সারাংশ — পপ-আপের ভিতর ([[SalesPaperOverviewController]], ৪ অক্টোবর ২০২৬)
        Route::post('/{invoice}/overview', [\App\Modules\Sales\Http\Controllers\SalesPaperOverviewController::class, 'invoice'])->whereNumber('invoice')->name('overview');
        Route::post('/{invoice}/cancel', [SalesInvoiceController::class, 'cancel'])->whereNumber('invoice')->name('cancel');
        // ⭐ বাতিল-ইনভয়েস — পাকা ইনভয়েসের পুরো উল্টো কাগজ, নিজের নম্বরে (মালিক, ৪ অক্টোবর ২০২৬)
        Route::post('/{invoice}/cancellation', [\App\Modules\Sales\Http\Controllers\SalesInvoiceCancellationController::class, 'store'])
            ->whereNumber('invoice')->name('cancellation');
    });

    Route::prefix('collections')->name('collection.')->group(function () {
        Route::get('/', [CollectionController::class, 'index'])->name('index');
        Route::get('/create', [CollectionController::class, 'create'])->name('create');
        Route::post('/', [CollectionController::class, 'store'])->name('store');
        // ⭐ টাকা নেওয়ার পর্দা — গ্রাহকের খোলা বিল ও ক্রেডিট, খাতার প্রিভিউ, আর নতুন কাগজের নিশ্চিত-সারাংশ (নকশা ১০০, ২১ অক্টোবর ২০২৬)
        Route::get('/open-items', [CollectionController::class, 'openItems'])->name('open_items');
        Route::match(['post', 'put'], '/preview', [CollectionController::class, 'preview'])->name('preview');
        // ⓘ PUT-ও — খসড়ার পাতার ফর্মে `_method=PUT` থাকে, আর পপ-আপ আর প্রিভিউ পুরো ফর্মটাই পাঠায়
        Route::match(['post', 'put'], '/overview', [CollectionController::class, 'overviewNew'])->name('overview_new');
        Route::get('/{collection}', [CollectionController::class, 'show'])->whereNumber('collection')->name('show');
        Route::get('/{collection}/edit', [CollectionController::class, 'edit'])->whereNumber('collection')->name('edit');
        Route::put('/{collection}', [CollectionController::class, 'update'])->whereNumber('collection')->name('update');
        Route::post('/{collection}/confirm', [CollectionController::class, 'confirm'])->whereNumber('collection')->name('confirm');
        // ⭐ নিশ্চিতের আগে সারাংশ — পপ-আপের ভিতর ([[SalesPaperOverviewController]], ৪ অক্টোবর ২০২৬)
        Route::post('/{collection}/overview', [\App\Modules\Sales\Http\Controllers\SalesPaperOverviewController::class, 'collection'])->whereNumber('collection')->name('overview');
        Route::post('/{collection}/cancel', [CollectionController::class, 'cancel'])->whereNumber('collection')->name('cancel');

        // চেকের খাতা থেকে আদায়ে-পোস্ট-করা চেকের ফেরত — param চেক, collection নয়
        Route::post('/cheque/{cheque}/bounce', [CollectionController::class, 'bounceCheque'])
            ->whereNumber('cheque')->name('cheque_bounce');
    });

    /*
     * ছাপার রুট — ছয়টা কাগজ, তিনটা মাপ (?paper=a4|80mm|58mm)।
     *
     * সবগুলো GET, কারণ ছাপা কিছু বদলায় না — আর তাতে কাগজটা বুকমার্ক করা
     * যায়, আর ব্রাউজারের ফিরে যাওয়ার বোতামও ভাঙে না।
     */
    /*
     * শিফট — ড্রয়ারটার জন্য কেউ একজন দায়ী।
     *
     * খোলা ও বন্ধ দুইটাই POST: অবস্থা বদলায়, আর টাকার দায় বদলায়।
     * Z-রিপোর্ট GET — ওটা প্রশ্ন, তাই লিংকটা পাঠানো যায়।
     */
    Route::prefix('shifts')->name('shift.')->group(function () {
        Route::get('/', [ShiftController::class, 'index'])->name('index');
        Route::post('/', [ShiftController::class, 'open'])->name('open');
        Route::post('/{shift}/close', [ShiftController::class, 'close'])
            ->whereNumber('shift')->name('close');
        Route::get('/{shift}', [ShiftController::class, 'show'])
            ->whereNumber('shift')->name('show');
    });

    /*
     * রিকল — "এই লটটা কাদের কাছে গেছে"।
     *
     * বিক্রয়ে, মজুদে নয়: উত্তরটা গ্রাহকের নাম ও ফোন নম্বরের তালিকা।
     * GET, কারণ এটা প্রশ্ন — লিংকটা কপি করে পাঠানো যায়।
     */
    Route::get('/lots/trace', [LotTraceController::class, 'show'])->name('lot.trace');

    /*
     * যে কাগজগুলো এখনো বেরোয়নি।
     *
     * তালিকাটা GET — একটা প্রশ্ন। "বেরিয়ে গেছে" চিহ্নিত করা POST,
     * কারণ ওটা অবস্থা বদলায়।
     */
    Route::prefix('print-queue')->name('print_queue.')->group(function () {
        Route::get('/', [PrintQueueController::class, 'index'])->name('index');
        Route::post('/{job}/settle', [PrintQueueController::class, 'settle'])
            ->whereNumber('job')->name('settle');
    });

    /*
     * ⭐ "Set Invoice Information"-এর নমুনা বিল — বানানো তথ্যে, কারও আসল বিল নয়
     * ([[InvoiceSampleController]])। ⓘ ছাপার নিয়ন্ত্রণের পাতা `Route::has()` দিয়ে এটা খোঁজে।
     */
    Route::get('/print/invoice-sample', [InvoiceSampleController::class, 'show'])->name('invoice_sample');
    Route::get('/print/challan-sample', [ChallanSampleController::class, 'show'])->name('challan_sample');
    Route::get('/print/order-sample', [OrderSampleController::class, 'show'])->name('order_sample');
    Route::get('/print/receipt-sample', [ReceiptSampleController::class, 'show'])->name('receipt_sample');

    // ⭐ "মাল কীভাবে যাবে" — নিশ্চিতের পরে, ছাপার আগে; ঠিকানার শেষে নম্বর, তাই তালিকা থেকে পপআপে খোলে
    Route::get('/transport/invoice/{invoice}', [\App\Modules\Sales\Http\Controllers\ChallanTransportController::class, 'forInvoice'])
        ->whereNumber('invoice')->name('invoice.transport');
    // ⭐ চালানের মাল কুরিয়ারে ([[ChallanParcels]], ২ জানুয়ারি ২০২৭)
    Route::prefix('challans/{challan}/parcels')->whereNumber(['challan', 'parcel'])->name('challan.parcel.')->group(function () {
        Route::post('/', [ChallanParcelController::class, 'book'])->name('book');
        Route::post('/{parcel}/check', [ChallanParcelController::class, 'check'])->name('check');
        Route::post('/{parcel}/cancel', [ChallanParcelController::class, 'cancel'])->name('cancel');
        Route::post('/{parcel}/number', [ChallanParcelController::class, 'record'])->name('record');
        Route::post('/{parcel}/collected', [ChallanParcelController::class, 'collected'])->name('collected');
    });

    Route::get('/transport/challan/{challan}', [\App\Modules\Sales\Http\Controllers\ChallanTransportController::class, 'forChallan'])
        ->whereNumber('challan')->name('challan.transport');
    Route::put('/transport/challan/{challan}', [\App\Modules\Sales\Http\Controllers\ChallanTransportController::class, 'update'])
        ->whereNumber('challan')->name('challan.transport.update');
    // ⭐ ভাড়া — পাকা চালানে লেখা, আর পরে-দেব ভাড়া দেওয়া (মালিক, ৭ অক্টোবর ২০২৬; [[ChallanFareController]])
    Route::post('/transport/challan/{challan}/fare', [\App\Modules\Sales\Http\Controllers\ChallanFareController::class, 'record'])
        ->whereNumber('challan')->name('challan.fare.record');
    Route::post('/transport/challan/{challan}/fare/pay', [\App\Modules\Sales\Http\Controllers\ChallanFareController::class, 'pay'])
        ->whereNumber('challan')->name('challan.fare.pay');
    // ⭐ লোডিং — পাকা চালানে লেখা (মালিক, ১৮ নভেম্বর ২০২৬; [[ChallanLoadingController]])
    Route::post('/transport/challan/{challan}/loading', [\App\Modules\Sales\Http\Controllers\ChallanLoadingController::class, 'record'])
        ->whereNumber('challan')->name('challan.loading.record');

    Route::prefix('print')->name('print.')->group(function () {
        Route::get('/invoice/{invoice}', [SalesPrintController::class, 'invoice'])
            ->whereNumber('invoice')->name('invoice');
        Route::get('/invoice/{invoice}/draft', [SalesPrintController::class, 'draft'])
            ->whereNumber('invoice')->name('draft');
        Route::get('/challan/{challan}', [SalesPrintController::class, 'challan'])
            ->whereNumber('challan')->name('challan')
            // ⭐ মাল কীভাবে যাবে, না বলে চালান ছাপা নয় (মালিক, ১ অক্টোবর ২০২৬; [[RequireTransportBeforePrint]])
            ->middleware(\App\Modules\Sales\Http\Middleware\RequireTransportBeforePrint::class);
        Route::get('/challan/{challan}/gatepass', [SalesPrintController::class, 'gatepass'])
            ->whereNumber('challan')->name('gatepass')->middleware(\App\Modules\Sales\Http\Middleware\RequireTransportBeforePrint::class);
        // ⭐ গেট পাস — নিজের কাগজ, রওনার মুহূর্তে তৈরি ([[GatePassService]])
        Route::get('/gate-pass/{gatePass}', [SalesPrintController::class, 'gatePassDocument'])
            ->whereNumber('gatePass')->name('gate_pass')->middleware(\App\Modules\Sales\Http\Middleware\RequireTransportBeforePrint::class);
        // ⭐ লোডিং শিট — ট্রিপ ধরে ([[LoadingSheetController]])
        Route::get('/loading-sheet/{shipment}', [SalesPrintController::class, 'loadingSheet'])
            ->whereNumber('shipment')->name('loading_sheet');
        Route::get('/order/{order}', [SalesPrintController::class, 'order'])
            ->whereNumber('order')->name('order');
        Route::get('/order/{order}/delivery-order', [SalesPrintController::class, 'deliveryOrder'])
            ->whereNumber('order')->name('delivery_order');
        Route::get('/collection/{collection}', [SalesPrintController::class, 'receipt'])
            ->whereNumber('collection')->name('receipt');
    });

    Route::prefix('returns')->name('return.')->group(function () {
        Route::get('/', [SalesReturnController::class, 'index'])->name('index');
        Route::get('/create', [SalesReturnController::class, 'create'])->name('create');

        // কারণ ধরে ফেরত (NEXUS §২৪) — নাম `*.report.show`, যাতে রিপোর্টের দুই পাহারা দরজাটা চেনে
        Route::get('/reports/{slug}', [SalesReturnReasonReportController::class, 'show'])->name('report.show');
        Route::post('/', [SalesReturnController::class, 'store'])->name('store');
        Route::get('/{return}', [SalesReturnController::class, 'show'])->whereNumber('return')->name('show');
        Route::get('/{return}/edit', [SalesReturnController::class, 'edit'])->whereNumber('return')->name('edit');
        Route::put('/{return}', [SalesReturnController::class, 'update'])->whereNumber('return')->name('update');
        Route::post('/{return}/confirm', [SalesReturnController::class, 'confirm'])->whereNumber('return')->name('confirm');
        // ⭐ নিশ্চিতের আগে সারাংশ — পপ-আপের ভিতর ([[SalesPaperOverviewController]], ৪ অক্টোবর ২০২৬)
        Route::post('/{return}/overview', [\App\Modules\Sales\Http\Controllers\SalesPaperOverviewController::class, 'salesReturn'])->whereNumber('return')->name('overview');
        Route::post('/{return}/cancel', [SalesReturnController::class, 'cancel'])->whereNumber('return')->name('cancel');
    });

    /*
     * ⭐ তালিকা থেকে একসাথে কাজ — আদেশ, চালান, বিল, ফেরত (মালিক, ১৯ নভেম্বর ২০২৬, নমুনা Q2W6mM3S v3; [[SalesBulkController]])।
     * ⓘ চাবি পদ্ধতির ভিতরে (`$this->authorize()`): তালিকা দেখার চাবি + একটা একটা দরজার চাবি, কাগজ আর কাজ ধরে।
     */
    Route::post('bulk/{paper}/{action}', [\App\Modules\Sales\Http\Controllers\SalesBulkController::class, 'run'])
        ->whereIn('paper', \App\Modules\Sales\Http\Controllers\SalesBulkController::PAPERS)
        ->whereIn('action', ['submit', 'cancel'])
        ->name('bulk');
    // ⓘ অনুমোদন নিজের নামে — "সব শাখা" দেখাতেও খোলা, একটা একটা অনুমোদনের মতো ([[AllBranchesView::ALLOWED]]); পাঠানো/বাতিল সেখানে থামে
    Route::post('bulk/{paper}/approve', [\App\Modules\Sales\Http\Controllers\SalesBulkController::class, 'run'])
        ->whereIn('paper', \App\Modules\Sales\Http\Controllers\SalesBulkController::PAPERS)
        ->defaults('action', 'approve')
        ->name('bulk.approve');

    // ⭐ বিক্রয়ের সারসংক্ষেপ — প্রতিটা কার্ড নিজের চাবি দেখে ([[SalesOverview]])
    Route::get('/overview', [SalesOverviewController::class, 'index'])->name('overview');
    Route::get('/reports/{slug}', [SalesReportController::class, 'show'])->name('report.show');

    // ⭐ লোডিং শিট — খোলা ট্রিপ, শিট, আর "লোডিং নিশ্চিত" ([[LoadingSheetController]])
    Route::prefix('loading-sheets')->name('loading_sheet.')->group(function () {
        Route::get('/', [LoadingSheetController::class, 'index'])->name('index');
        Route::get('/{shipment}', [LoadingSheetController::class, 'show'])->whereNumber('shipment')->name('show');
        Route::post('/{shipment}/confirm', [LoadingSheetController::class, 'confirm'])->whereNumber('shipment')->name('confirm');
    });

    // ⭐ পরিবহন বরাদ্দ — নিশ্চিত চালান তিন ট্যাবে; সারির বোতাম চালানের পরিবহন-পপআপ খোলে ([[TransportAssignmentController]])
    // ⭐ ডেলিভারির মাপকাঠি — OTIF, আদেশ থেকে রওনা, দেরির তালিকা ([[DeliveryPerformanceController]])
    Route::get('/delivery-performance', [\App\Modules\Sales\Http\Controllers\DeliveryPerformanceController::class, 'index'])->name('delivery_performance.index');

    Route::get('/transport', [\App\Modules\Sales\Http\Controllers\TransportAssignmentController::class, 'index'])->name('transport.index');

    // ⭐ গেট পাস — তালিকা, দেখা, কারণসহ বাতিল; তৈরির দরজা নেই ([[GatePassController]])
    Route::prefix('gate-passes')->name('gate_pass.')->group(function () {
        Route::get('/', [GatePassController::class, 'index'])->name('index');
        Route::get('/{gatePass}', [GatePassController::class, 'show'])->whereNumber('gatePass')->name('show');
        Route::post('/{gatePass}/cancel', [GatePassController::class, 'cancel'])->whereNumber('gatePass')->name('cancel');
    });
    // ⓘ মার্জিনের রিপোর্ট — নিজের চাবি ([[MarginReportController]], NEXUS §৩২)
    Route::get('/margin/{slug}', [MarginReportController::class, 'show'])->name('margin.report.show');
    // ⭐ ডেলিভারি খরচ — চালান অনুযায়ী, নিজের চাবি ([[DeliveryCostController]], নমুনা v6 খ, ২১ নভেম্বর ২০২৬)
    Route::get('/delivery-cost', [\App\Modules\Sales\Http\Controllers\DeliveryCostController::class, 'index'])->name('delivery_cost.index');
});

/*
 * গ্রাহক পোর্টাল — বাইরের মানুষ, তাই `auth` গ্রুপের বাইরে।
 *
 * উপসর্গ `sales` নয়, `portal`: গ্রাহক "বিক্রয় মডিউল" চেনেন না, তিনি
 * চেনেন "আমার পাতা"। আর ঠিকানাটা ছোট হলে ফোনে লিখতেও সহজ।
 */
Route::prefix('portal')->name('portal.')->group(function () {
    Route::middleware('guest:portal')->group(function () {
        Route::get('/login', [PortalController::class, 'showLogin'])->name('login');

        /*
         * বাইরের দরজায় একটা তালা — মিনিটে পাঁচবার।
         *
         * ── কেন কর্মীর লগইনে যা লাগে না, এখানে লাগে ─────────────────
         * কর্মীর লগইন অফিসের ভেতরের ব্যাপার। এই পাতাটা ইন্টারনেটে
         * খোলা, আর লগইনের নামটা গোপন কিছু নয় — কোডটা প্রতিটা বিলের
         * উপরে ছাপা থাকে। CUS-0001 থেকে CUS-9999 পর্যন্ত ধরে ধরে
         * চেষ্টা করাটা তাই আন্দাজ নয়, তালিকা মিলিয়ে দেখা।
         *
         * সীমা ছাড়া একটা স্ক্রিপ্ট রাতভর চললে দুর্বল পাসওয়ার্ডওয়ালা
         * গ্রাহকের খাতা খুলে যেত, আর কোনো চিহ্নও থাকত না।
         */
        Route::post('/login', [PortalController::class, 'login'])
            ->middleware('throttle:5,1,portal-login')->name('login.attempt');
    });

    Route::middleware(['auth:portal', EnsurePortalStillOpen::class])->group(function () {
        Route::get('/', [PortalController::class, 'home'])->name('home');

        /* ⭐ QR থেকে ডিলার — কেবল নিজের চালান ([[ScannedPaper::dealer()]]), অন্যেরটা ৪০৪ */
        Route::get('/scan/{publicId}', [DeliveryScanController::class, 'dealer'])->where('publicId', '[0-9a-fA-F-]{36}')->name('scan');
        Route::post('/scan/{publicId}/received', [DeliveryScanController::class, 'received'])->where('publicId', '[0-9a-fA-F-]{36}')->name('scan.received');

        /*
         * নিজের খতিয়ান — "আমার কত বাকি" প্রশ্নের পূর্ণ উত্তর।
         *
         * ⓘ কোনো `{customer}` প্যারামিটার নেই, আর সেটাই এখানকার
         * নিরাপত্তা: গ্রাহক আসে সেশন থেকে ([[CustomerPapers::customer()]]),
         * ঠিকানা থেকে নয়। URL-এ একটা আইডি থাকলে একদিন কেউ সংখ্যাটা
         * বদলে অন্যের খাতা দেখে ফেলতেন।
         */
        Route::get('/ledger', [PortalController::class, 'ledger'])->name('ledger');
        Route::post('/logout', [PortalController::class, 'logout'])->name('logout');
        Route::get('/claims/new', [PortalController::class, 'showClaim'])->name('claim.create');
        Route::post('/claims', [PortalController::class, 'storeClaim'])->name('claim.store');
        Route::get('/claims/{claim}', [PortalController::class, 'showOwnClaim'])
            ->whereNumber('claim')->name('claim.show');
        Route::get('/claims/{claim}/slip', [PortalController::class, 'ownClaimSlip'])
            ->whereNumber('claim')->name('claim.slip');
        // ⭐ নিজের বিক্রি কোথায় — ডেলিভারি ট্র্যাকিং ([[PortalController::tracking()]])
        // ⭐ ডিলারের নিজের DO — লেখা আর জমা ([[PortalDeliveryOrderController]], ২ অক্টোবর ২০২৬)
        Route::get('/do', [\App\Modules\Sales\Http\Controllers\PortalDeliveryOrderController::class, 'index'])->name('do.index');
        Route::get('/do/new', [\App\Modules\Sales\Http\Controllers\PortalDeliveryOrderController::class, 'create'])->name('do.create');
        Route::post('/do', [\App\Modules\Sales\Http\Controllers\PortalDeliveryOrderController::class, 'store'])->name('do.store');
        Route::get('/do/{id}', [\App\Modules\Sales\Http\Controllers\PortalDeliveryOrderController::class, 'show'])->whereUuid('id')->name('do.show');
        Route::post('/do/{id}/submit', [\App\Modules\Sales\Http\Controllers\PortalDeliveryOrderController::class, 'submit'])->whereUuid('id')->name('do.submit');
        // ⭐ নিজের বিক্রয় আদেশ — DO-র জায়গায়, কোম্পানির সুইচে ([[PortalOrderController]]; DO+SO মেশানো, ধাপ ৯)
        Route::get('/orders', [\App\Modules\Sales\Http\Controllers\PortalOrderController::class, 'index'])->name('order.index');
        Route::get('/orders/new', [\App\Modules\Sales\Http\Controllers\PortalOrderController::class, 'create'])->name('order.create');
        Route::post('/orders', [\App\Modules\Sales\Http\Controllers\PortalOrderController::class, 'store'])->name('order.store');
        Route::get('/orders/{id}', [\App\Modules\Sales\Http\Controllers\PortalOrderController::class, 'show'])->whereUuid('id')->name('order.show');
        Route::post('/orders/{id}/submit', [\App\Modules\Sales\Http\Controllers\PortalOrderController::class, 'submit'])->whereUuid('id')->name('order.submit');
        Route::get('/tracking', [PortalController::class, 'tracking'])->name('tracking');
        Route::get('/tracking/{kind}/{id}', [PortalController::class, 'trackingStory'])
            ->where('kind', 'challan|order')->whereUuid('id')->name('tracking.show');
    });
});
