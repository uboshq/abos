<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Middleware\RefuseModulesOffOnThePhone;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\ResolveCompanyContext;
use App\Http\Middleware\TokenDoor;
use App\Modules\Sales\Http\Controllers\CardTerminalCallbackController;
use App\Modules\Sales\Http\Controllers\DepositRequestController;
use App\Modules\Sales\Http\Controllers\InvoicePayController;
use App\Modules\Sales\Http\Controllers\OrderStandingController;
use App\Modules\Sales\Http\Controllers\QrScanController;
use App\Modules\Sales\Http\Controllers\SaleTrackingController;
use App\Modules\Sales\Services\InvoicePayLinks;
use App\Modules\Sales\TokenDoors\InvoicePaymentTryDoor;
use Illuminate\Support\Facades\Route;

/*
 * বিক্রয়ের ফোন-দরজা — `/api/v1/sales/…` (১ অক্টোবর ২০২৬)।
 *
 * ⓘ মডিউলের নিজের ফাইল, তাই এখানে কেবল `api` মিডলওয়্যার আর `api` উপসর্গ আসে
 * ([[ModuleServiceProvider::registerRoutes()]]) — বাকি পাহারা হাতে, `routes/api.php`-এর
 * ফোন-গ্রুপের হুবহু: টোকেন, `abilities:app` (refresh টোকেনে খোলে না), কোম্পানির প্রসঙ্গ,
 * আর ফোনে বিক্রয় বন্ধ থাকলে ৪০৩ `module_off`। চাবি দেখে কন্ট্রোলার নিজে।
 */
Route::prefix('v1/sales')
    ->middleware([
        'auth:sanctum',
        'throttle:app',
        'abilities:'.AuthController::APP,
        ResolveCompanyContext::class,
        RefuseModulesOffOnThePhone::class.':sales',
    ])
    ->group(function (): void {
        Route::get('/standing/{customer}', [OrderStandingController::class, 'standing'])->name('standing');
        // ⭐ গ্রাহকের খাতা, ফোনে — মালিক, ১২ অক্টোবর ২০২৬ ([[CustomerLedgerApiController]])
        Route::get('/customers/{id}/ledger', [\App\Modules\Sales\Http\Controllers\CustomerLedgerApiController::class, 'show'])->whereUuid('id')->name('customer.ledger');
        Route::post('/offers', [OrderStandingController::class, 'offers'])->name('offers');
        // ⭐ বিক্রয় বিল আর চালান — তালিকা ও পাতা (মালিক, ১৩ অক্টোবর ২০২৬: "kono kichuri list show korche na"; [[SalesPaperApiController]])
        Route::get('/invoices', [\App\Modules\Sales\Http\Controllers\SalesPaperApiController::class, 'invoices'])->middleware('can:sales.invoice.view')->name('invoice.list');
        Route::get('/invoices/{id}', [\App\Modules\Sales\Http\Controllers\SalesPaperApiController::class, 'invoice'])->whereUuid('id')->middleware('can:sales.invoice.view')->name('invoice.show');
        Route::get('/challans', [\App\Modules\Sales\Http\Controllers\SalesPaperApiController::class, 'challans'])->middleware('can:sales.challan.view')->name('challan.list');
        Route::get('/challans/{id}', [\App\Modules\Sales\Http\Controllers\SalesPaperApiController::class, 'challan'])->whereUuid('id')->middleware('can:sales.challan.view')->name('challan.show');

        // ⭐ এক কাগজে এক QR — দেখা, "মাল বেরোল", "ডেলিভারি নিশ্চিত" ([[QrScanController]])
        Route::get('/scan/{token}', [QrScanController::class, 'show'])->middleware('can:sales.delivery.view')->name('scan');
        Route::post('/scan/{token}/gate-out', [QrScanController::class, 'gateOut'])->middleware('can:sales.delivery.update')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('scan.gate_out');
        Route::post('/scan/{token}/deliver', [QrScanController::class, 'deliver'])->middleware('can:sales.delivery.update')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('scan.deliver');

        // ⭐ স্লিপসহ জমার অনুরোধ — SR দোকানির ব্যাংক স্লিপের ছবি পাঠান ([[DepositRequestController]])
        Route::get('/deposit-requests/accounts', [DepositRequestController::class, 'accounts'])->name('deposit_request.accounts');
        Route::get('/deposit-requests', [DepositRequestController::class, 'apiIndex'])->name('deposit_request.index');
        // ⭐ ডিলারের খোলা বিল — বিজ্ঞপ্তির "কোন বিলের বিপরীতে" (টাকার পরিকল্পনা ২, ৭ অক্টোবর ২০২৬)
        Route::get('/deposit-requests/bills', [DepositRequestController::class, 'bills'])->name('deposit_request.bills');
        Route::post('/deposit-requests', [DepositRequestController::class, 'apiStore'])->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('deposit_request.store');

        // ⭐ ডেলিভারি ট্র্যাকিং — বিক্রি কোথায়, কে কখন ([[SaleTrackingController]]); চাবি দুইয়ের যেকোনো একটা, পদ্ধতিতে
        Route::get('/tracking', [SaleTrackingController::class, 'index'])->name('tracking.index');
        Route::get('/tracking/{kind}/{id}', [SaleTrackingController::class, 'show'])
            ->where('kind', 'challan|order')->whereUuid('id')->name('tracking.show');

        // ⭐ ডেলিভারি অর্ডার — লেখা, জমা, সুপারভাইজারের পরিমাণ ([[DeliveryOrderApiController]], ২ অক্টোবর ২০২৬)
        // ⭐ ফোনের কাউন্টার — ওয়েবের একই যাচাই আর একই দরজা ([[DirectSaleApiController]], ৪ অক্টোবর ২০২৬); টাকা আছে, কেবল অনলাইনে
        // ⭐ ফোনের কাউন্টার — ওয়েবের একই PosService ([[PosApiController]]; মালিক, ২০ ডিসেম্বর ২০২৬)
        Route::get('/pos/setup', [\App\Modules\Sales\Http\Controllers\PosApiController::class, 'setup'])->middleware('can:sales.pos')->name('pos.setup');
        Route::post('/pos', [\App\Modules\Sales\Http\Controllers\PosApiController::class, 'store'])
            ->middleware(['can:sales.pos', \App\Http\Middleware\RemembersAPhoneWrite::class])->name('pos.store');
        Route::get('/pos/day', [\App\Modules\Sales\Http\Controllers\PosApiController::class, 'day'])->middleware('can:sales.pos')->name('pos.day');
        Route::post('/pos/day/close', [\App\Modules\Sales\Http\Controllers\PosApiController::class, 'closeDay'])
            ->middleware(['can:sales.pos', \App\Http\Middleware\RemembersAPhoneWrite::class])->name('pos.day.close');

        Route::get('/direct/setup', [\App\Modules\Sales\Http\Controllers\DirectSaleApiController::class, 'setup'])->name('direct.setup');
        Route::get('/direct/free-allowed', [\App\Modules\Sales\Http\Controllers\DirectSaleApiController::class, 'freeAllowed'])->name('direct.free_allowed');
        Route::post('/direct/overview', [\App\Modules\Sales\Http\Controllers\DirectSaleApiController::class, 'overview'])->name('direct.overview');
        // ⛔ একই বিক্রি একবারই — ফোনের চাবিতে ([[RemembersAPhoneWrite]]; ফোন লাইন-ধরে নিরীক্ষা, ১৫ অক্টোবর ২০২৬; Api/Sync নিরীক্ষার
        // [[TheMainCounterNoLongerPaysAFareOnANewSaleTest::test_the_same_key_sells_once_at_the_phone_counter]] একই কথা মাপে)
        Route::post('/direct', [\App\Modules\Sales\Http\Controllers\DirectSaleApiController::class, 'store'])->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('direct.store');
        // ⭐ কাউন্টারের বাকি বোতাম — খসড়া খোলা আর কারণসহ বাতিল, ওয়েবের একই সেবা (মালিক, ৪ অক্টোবর ২০২৬)
        Route::get('/direct/drafts', [\App\Modules\Sales\Http\Controllers\DirectSaleApiController::class, 'drafts'])->name('direct.drafts');
        Route::get('/direct/drafts/{id}', [\App\Modules\Sales\Http\Controllers\DirectSaleApiController::class, 'draft'])->whereUuid('id')->name('direct.draft');
        Route::post('/direct/void', [\App\Modules\Sales\Http\Controllers\DirectSaleApiController::class, 'void'])->name('direct.void');
        Route::get('/direct/price/{product}', [\App\Modules\Sales\Http\Controllers\DirectSaleApiController::class, 'price'])->whereUuid('product')->name('direct.price');
        // ⭐ ফোনে বিক্রি ফেরত — ওয়েবের একই যাচাই, সেবা আর সারাংশ ([[SalesReturnApiController]], ৪ অক্টোবর ২০২৬)
        // ⭐ আজকের ডেলিভারি — পথে থাকা চালান, পৌঁছানো QR-এর একই দরজায় ([[DeliveryRunApiController]], ধাপ ৭, ৬ অক্টোবর ২০২৬)
        Route::get('/deliveries', [\App\Modules\Sales\Http\Controllers\DeliveryRunApiController::class, 'index'])->middleware('can:sales.delivery.update')->name('delivery_run.index');
        // ⭐ লোডিং শিট — পণ্য ধরে কত, চালান ধরে কার জন্য, আর "প্যাক হয়েছে" ([[LoadingApiController]], ধাপ ৪, ৬ অক্টোবর ২০২৬)
        Route::get('/loading', [\App\Modules\Sales\Http\Controllers\LoadingApiController::class, 'index'])->middleware('can:sales.shipment.view')->name('loading.index');
        Route::get('/loading/{id}', [\App\Modules\Sales\Http\Controllers\LoadingApiController::class, 'show'])->whereUuid('id')->middleware('can:sales.shipment.view')->name('loading.show');
        Route::post('/loading/{id}/packed', [\App\Modules\Sales\Http\Controllers\LoadingApiController::class, 'packed'])->whereUuid('id')->middleware('can:sales.delivery.update')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('loading.packed');
        // ⭐ টাকা আদায় — কেবল পড়া, ওয়েবের আদায়ের চাবিতে ([[CollectionApiController]], মালিক, ৬ অক্টোবর ২০২৬)
        // ⭐ ফোনে আদায় লেখার প্রস্তুতি — টাকার খাত, ওয়েবের ফর্মের একই তালিকা; লেখা নিজে সিঙ্কে ([[CollectionSync]], ৭ অক্টোবর ২০২৬)
        Route::get('/collections/setup', [\App\Modules\Sales\Http\Controllers\CollectionApiController::class, 'setup'])->middleware(['can:sales.collection.create', 'can:accounts.voucher.create'])->name('collection.setup');
        Route::get('/collections', [\App\Modules\Sales\Http\Controllers\CollectionApiController::class, 'index'])->name('collection.index');
        Route::get('/collections/{id}', [\App\Modules\Sales\Http\Controllers\CollectionApiController::class, 'show'])->whereUuid('id')->name('collection.show');
        // ⭐ টাকা নেওয়ার নকশা ১০০ — a4-এর চুক্তির নাম (২১ অক্টোবর ২০২৬): খোলা বিল ও ক্রেডিট, খাতার প্রিভিউ (কিছু লেখে না), স্লিপ
        Route::get('/collections/open-bills', [\App\Modules\Sales\Http\Controllers\CollectionApiController::class, 'openBills'])->middleware('can:sales.collection.create')->name('collection.open_bills');
        Route::post('/collections/preview', [\App\Modules\Sales\Http\Controllers\CollectionApiController::class, 'preview'])->middleware('can:sales.collection.create')->name('collection.preview');
        Route::post('/collections/{id}/attachment', [\App\Modules\Sales\Http\Controllers\CollectionApiController::class, 'attachment'])->whereUuid('id')->middleware(['can:sales.collection.create', \App\Http\Middleware\RemembersAPhoneWrite::class])->name('collection.attachment');
        Route::get('/returns/setup', [\App\Modules\Sales\Http\Controllers\SalesReturnApiController::class, 'setup'])->name('return.setup');
        Route::get('/returns/invoice/{id}', [\App\Modules\Sales\Http\Controllers\SalesReturnApiController::class, 'invoice'])->whereUuid('id')->name('return.invoice');
        Route::post('/returns', [\App\Modules\Sales\Http\Controllers\SalesReturnApiController::class, 'store'])->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('return.store');
        Route::get('/returns/{id}/overview', [\App\Modules\Sales\Http\Controllers\SalesReturnApiController::class, 'overview'])->whereUuid('id')->name('return.overview');
        Route::post('/returns/{id}/confirm', [\App\Modules\Sales\Http\Controllers\SalesReturnApiController::class, 'confirm'])->whereUuid('id')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('return.confirm');

        Route::get('/delivery-orders', [\App\Modules\Sales\Http\Controllers\DeliveryOrderApiController::class, 'index'])->name('delivery_order.index');
        Route::post('/delivery-orders', [\App\Modules\Sales\Http\Controllers\DeliveryOrderApiController::class, 'store'])->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('delivery_order.store');
        Route::get('/delivery-orders/{id}', [\App\Modules\Sales\Http\Controllers\DeliveryOrderApiController::class, 'show'])->whereUuid('id')->name('delivery_order.show');
        // ⛔ সইয়ের অপেক্ষার কাগজ ফোন থেকেও কেউ বদলান না — ৪০৯ (মালিক, ২০ নভেম্বর ২০২৬; [[AWaitingPaperIsNotEditedFromThePhone]])
        Route::put('/delivery-orders/{id}', [\App\Modules\Sales\Http\Controllers\DeliveryOrderApiController::class, 'update'])->whereUuid('id')->middleware(\App\Http\Middleware\AWaitingPaperIsNotEditedFromThePhone::for(\App\Modules\Sales\Models\DeliveryOrder::class))->name('delivery_order.update');
        Route::post('/delivery-orders/{id}/submit', [\App\Modules\Sales\Http\Controllers\DeliveryOrderApiController::class, 'submit'])->whereUuid('id')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('delivery_order.submit');
        // ⓘ চাবি ছকের — এখনকার স্তরের অনুমোদনকারী ([[DeliveryOrderService::setApprovedQuantities()]])
        // ⚠️ অপেক্ষার পাহারার বাইরে, জেনেবুঝে — এটা সইকারীর সিদ্ধান্তের অংশ, কেবল অপেক্ষায় চলে, আর আদেশ সংশোধনে ফেরত যায় না
        //    (কাগজ খসড়া নয়); ওয়েবের `sales.do.quantities`-এর একই (২০ নভেম্বর ২০২৬, মালিকের কথার অপেক্ষায়; [[AWaitingPaperIsNotEditedFromThePhone]])
        Route::post('/delivery-orders/{id}/approved-quantities', [\App\Modules\Sales\Http\Controllers\DeliveryOrderApiController::class, 'approvedQuantities'])->whereUuid('id')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('delivery_order.approved_quantities');

        // ⭐ বিক্রয় আদেশ — DO-র যমজ দরজা, একই আকারের JSON ([[SalesOrderApiController]]; DO বিক্রয় আদেশে মেশানো, ধাপ ১০, ৫ অক্টোবর ২০২৬)
        Route::get('/orders', [\App\Modules\Sales\Http\Controllers\SalesOrderApiController::class, 'index'])->name('order.index');
        Route::post('/orders', [\App\Modules\Sales\Http\Controllers\SalesOrderApiController::class, 'store'])->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('order.store');
        Route::get('/orders/{id}', [\App\Modules\Sales\Http\Controllers\SalesOrderApiController::class, 'show'])->whereUuid('id')->name('order.show');
        // ⛔ সইয়ের অপেক্ষার কাগজ ফোন থেকেও কেউ বদলান না — ৪০৯ (মালিক, ২০ নভেম্বর ২০২৬; [[AWaitingPaperIsNotEditedFromThePhone]])
        Route::put('/orders/{id}', [\App\Modules\Sales\Http\Controllers\SalesOrderApiController::class, 'update'])->whereUuid('id')->middleware(\App\Http\Middleware\AWaitingPaperIsNotEditedFromThePhone::for(\App\Modules\Sales\Models\SalesOrder::class))->name('order.update');
        Route::post('/orders/{id}/submit', [\App\Modules\Sales\Http\Controllers\SalesOrderApiController::class, 'submit'])->whereUuid('id')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('order.submit');
        // ⓘ চাবি ছকের — এখনকার স্তরের অনুমোদনকারী ([[SalesOrderService::setApprovedQuantities()]])
        // ⚠️ অপেক্ষার পাহারার বাইরে, জেনেবুঝে — DO-র উপরের একই কারণ (ওয়েবের `sales.order.quantities`)
        Route::post('/orders/{id}/approved-quantities', [\App\Modules\Sales\Http\Controllers\SalesOrderApiController::class, 'approvedQuantities'])->whereUuid('id')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('order.approved_quantities');

        // ⭐ বিক্রয়ের হালচাল, ফোনের নিজের পর্দায় — ওয়েবের একই সেবা ও চাবি (মালিক, ১৭ অক্টোবর ২০২৬; [[SalesOverviewApiController]])
        Route::get('/overview', \App\Modules\Sales\Http\Controllers\SalesOverviewApiController::class)->name('overview');

        // ⭐ বিক্রয়ের ডেস্ক-পাতা ফোনের নিজের পর্দায় — ডিপোর যাচাই, না ছাপা কাগজ, ডেলিভারির কাজ, পাইপলাইন (মালিক, ১৭ অক্টোবর ২০২৬;
        // [[SalesDeskApiController]]; চাবি কন্ট্রোলারে, ওয়েবের হুবহু)
        Route::get('/depot-check', [\App\Modules\Sales\Http\Controllers\SalesDeskApiController::class, 'depotCheck'])->name('desk.depot_check');
        Route::get('/print-queue', [\App\Modules\Sales\Http\Controllers\SalesDeskApiController::class, 'printQueue'])->name('desk.print_queue');
        Route::post('/print-queue/{id}/settle', [\App\Modules\Sales\Http\Controllers\SalesDeskApiController::class, 'settlePrint'])->whereUuid('id')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('desk.print_settle');
        Route::get('/delivery-performance', [\App\Modules\Sales\Http\Controllers\SalesDeskApiController::class, 'deliveryPerformance'])->name('desk.delivery_performance');
        Route::get('/opportunities/pipeline', [\App\Modules\Sales\Http\Controllers\SalesDeskApiController::class, 'pipeline'])->name('desk.pipeline');

        // ⭐ আমার আজকের রুট — সাপ্তাহিক ছকের রুট আর তার দোকান, রুট-পাতার একই অঙ্কে ([[MyRouteApiController]], ৫ অক্টোবর ২০২৬)
        Route::get('/my-route', [\App\Modules\Sales\Http\Controllers\MyRouteApiController::class, 'index'])->name('my_route.index');

        // ⭐ লিড — মাঠ থেকে নতুন দোকানের খোঁজ, ওয়েবের একই সেবা ও চাবি ([[LeadApiController]], ৫ অক্টোবর ২০২৬)
        Route::get('/leads/setup', [\App\Modules\Sales\Http\Controllers\LeadApiController::class, 'setup'])->name('lead.setup');
        Route::get('/leads', [\App\Modules\Sales\Http\Controllers\LeadApiController::class, 'index'])->name('lead.index');
        Route::post('/leads', [\App\Modules\Sales\Http\Controllers\LeadApiController::class, 'store'])->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('lead.store');
        Route::get('/leads/{id}', [\App\Modules\Sales\Http\Controllers\LeadApiController::class, 'show'])->whereUuid('id')->name('lead.show');
        Route::put('/leads/{id}', [\App\Modules\Sales\Http\Controllers\LeadApiController::class, 'update'])->whereUuid('id')->name('lead.update');

        // ⭐ উদ্ধৃতি — মাঠ থেকে দাম, জমা, পাঠানো, দোকানির উত্তর, আদেশে রূপান্তর; ওয়েবের একই সেবা ও যাচাই ([[SalesQuotationApiController]])
        // ⭐ তুলনা আর সংস্করণ — `{id}`-এর আগে (মালিক, ১৭ অক্টোবর ২০২৬; [[QuotationCompareApiController]])
        Route::get('/quotations/compare', [\App\Modules\Sales\Http\Controllers\QuotationCompareApiController::class, 'compare'])->name('quotation.compare');
        Route::get('/quotations/revisions', [\App\Modules\Sales\Http\Controllers\QuotationCompareApiController::class, 'revisions'])->name('quotation.revisions');
        Route::get('/quotations', [\App\Modules\Sales\Http\Controllers\SalesQuotationApiController::class, 'index'])->name('quotation.index');
        Route::post('/quotations', [\App\Modules\Sales\Http\Controllers\SalesQuotationApiController::class, 'store'])->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('quotation.store');
        Route::get('/quotations/{id}', [\App\Modules\Sales\Http\Controllers\SalesQuotationApiController::class, 'show'])->whereUuid('id')->name('quotation.show');
        Route::post('/quotations/{id}/submit', [\App\Modules\Sales\Http\Controllers\SalesQuotationApiController::class, 'submit'])->whereUuid('id')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('quotation.submit');
        Route::post('/quotations/{id}/send', [\App\Modules\Sales\Http\Controllers\SalesQuotationApiController::class, 'send'])->whereUuid('id')->name('quotation.send');
        Route::post('/quotations/{id}/accept', [\App\Modules\Sales\Http\Controllers\SalesQuotationApiController::class, 'accept'])->whereUuid('id')->name('quotation.accept');
        Route::post('/quotations/{id}/reject', [\App\Modules\Sales\Http\Controllers\SalesQuotationApiController::class, 'reject'])->whereUuid('id')->middleware(\App\Http\Middleware\RemembersAPhoneWrite::class)->name('quotation.reject');
        Route::post('/quotations/{id}/convert', [\App\Modules\Sales\Http\Controllers\SalesQuotationApiController::class, 'convert'])->whereUuid('id')->name('quotation.convert');
    });

/*
 * ⭐ কার্ড মেশিনের দরজা — লগইন নেই, পাহারা মেশিনের চাবির সইয়ে (মালিক, ১২ ডিসেম্বর ২০২৬; [[CardChargeService]])।
 * ⓘ `/api/v1/card-terminals/{কোম্পানির public_id}/{মেশিনের public_id}/next|result`
 */
// ⓘ `picks_its_company` — স্থগিত বা বন্ধ কোম্পানির মেশিন ৪০৪ ([[\App\Http\Middleware\GuardsGuestApiRoutes]], ১৯ ডিসেম্বর ২০২৬)
Route::group([\App\Http\Middleware\RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::prefix('v1/card-terminals/{company}/{terminal}')
        ->middleware('throttle:120,1,sales.api.card-terminals')
        ->whereUuid(['company', 'terminal'])
        ->group(function (): void {
            Route::get('/next', [CardTerminalCallbackController::class, 'next'])->name('api.card-terminals.next');
            Route::post('/result', [CardTerminalCallbackController::class, 'report'])->name('api.card-terminals.result');
        });
});

// ⭐ গেটওয়ের ফেরা আর জানানো — গেটওয়ের সাইট থেকে, তাই সেশন বা CSRF নেই; প্রমাণ গেটওয়ের সার্ভার নিজে ([[InvoicePayLinks::complete()]])
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::match(['get', 'post'], 'sales/bill-pay/{tran}/return', [InvoicePayController::class, 'back'])->where('tran', InvoicePayLinks::TRAN_SHAPE)
        ->middleware(['throttle:60,1,sales.api.bill_pay.return', TokenDoor::for(InvoicePaymentTryDoor::class)])->name('bill_pay.return');
    Route::post('sales/bill-pay/{tran}/ipn', [InvoicePayController::class, 'ipn'])->where('tran', InvoicePayLinks::TRAN_SHAPE)
        ->middleware(['throttle:600,1,sales.api.bill_pay.ipn', TokenDoor::for(InvoicePaymentTryDoor::class)])->name('bill_pay.ipn');
});
