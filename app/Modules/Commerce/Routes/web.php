<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use App\Modules\Commerce\Http\Controllers\BundleController;
use App\Modules\Commerce\Http\Controllers\BuyerAccountController;
use App\Modules\Commerce\Http\Controllers\CodBlockController;
use App\Modules\Commerce\Http\Controllers\ContentPageController;
use App\Modules\Commerce\Http\Controllers\CourierController;
use App\Modules\Commerce\Http\Controllers\ExperimentController;
use App\Modules\Commerce\Http\Controllers\FlashSaleController;
use App\Modules\Commerce\Http\Controllers\FlowController;
use App\Modules\Commerce\Http\Controllers\GatewayController;
use App\Modules\Commerce\Http\Controllers\GiftReceiptController;
use App\Modules\Commerce\Http\Controllers\ListingController;
use App\Modules\Commerce\Http\Controllers\ListingImportController;
use App\Modules\Commerce\Http\Controllers\ListingPhotoController;
use App\Modules\Commerce\Http\Controllers\MarketplaceController;
use App\Modules\Commerce\Http\Controllers\OrderBulkController;
use App\Modules\Commerce\Http\Controllers\OrderController;
use App\Modules\Commerce\Http\Controllers\OrderEditController;
use App\Modules\Commerce\Http\Controllers\OrderExportController;
use App\Modules\Commerce\Http\Controllers\OrderHoldController;
use App\Modules\Commerce\Http\Controllers\OrderLimitController;
use App\Modules\Commerce\Http\Controllers\OrderNoteController;
use App\Modules\Commerce\Http\Controllers\OrderTrackingImportController;
use App\Modules\Commerce\Http\Controllers\PaymentController;
use App\Modules\Commerce\Http\Controllers\PickListController;
use App\Modules\Commerce\Http\Controllers\ProductFeedController;
use App\Modules\Commerce\Http\Controllers\QuestionController;
use App\Modules\Commerce\Http\Controllers\QuickController;
use App\Modules\Commerce\Http\Controllers\QuoteController;
use App\Modules\Commerce\Http\Controllers\ReferralController;
use App\Modules\Commerce\Http\Controllers\ReportController;
use App\Modules\Commerce\Http\Controllers\ReturnController;
use App\Modules\Commerce\Http\Controllers\ReviewController;
use App\Modules\Commerce\Http\Controllers\SavedCartController;
use App\Modules\Commerce\Http\Controllers\SearchWordController;
use App\Modules\Commerce\Http\Controllers\ShipmentController;
use App\Modules\Commerce\Http\Controllers\ShopAppController;
use App\Modules\Commerce\Http\Controllers\ShopController;
use App\Modules\Commerce\Http\Controllers\ShopNoticeController;
use App\Modules\Commerce\Http\Controllers\ShopPauseController;
use App\Modules\Commerce\Http\Controllers\ShopThemeController;
use App\Modules\Commerce\Http\Controllers\StorefrontController;
use App\Modules\Commerce\Http\Controllers\SubscriptionController;
use App\Modules\Commerce\Http\Controllers\TradeCatalogController;
use App\Modules\Commerce\Http\Controllers\TradeMemberController;
use App\Modules\Commerce\Http\Middleware\OpensTheShopDoor;
use App\Modules\Commerce\Http\Middleware\RequiresTheShopsBuyer;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\TokenDoors\CartLinkDoor;
use App\Modules\Commerce\TokenDoors\PayLinkDoor;
use App\Modules\Commerce\TokenDoors\WishlistShareDoor;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ ডিজিটাল কমার্স D1 — দোকান আর অনলাইন পণ্য (নমুনায় মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)।
 * ⓘ দেখা `commerce.view`; বদলের চাবি কন্ট্রোলারে (দোকান `commerce.shop.manage`, পণ্য `commerce.listing.manage`)।
 */
Route::middleware(['auth', 'can:commerce.view'])->prefix('commerce')->group(function () {
    Route::get('/shops', [ShopController::class, 'index'])->name('shop.index');
    Route::get('/shops/create', [ShopController::class, 'create'])->name('shop.create');
    Route::post('/shops', [ShopController::class, 'store'])->name('shop.store');
    Route::get('/shops/{shop}/edit', [ShopController::class, 'edit'])->name('shop.edit');
    Route::put('/shops/{shop}', [ShopController::class, 'update'])->name('shop.update');
    Route::post('/shops/{shop}/domains', [ShopController::class, 'addDomain'])->name('shop.domain.store');
    Route::post('/shops/{shop}/warehouses', [ShopController::class, 'addWarehouse'])->name('shop.warehouse.store');
    Route::post('/shops/{shop}/live', [ShopController::class, 'goLive'])->name('shop.live');
    Route::post('/shops/{shop}/close', [ShopController::class, 'close'])->name('shop.close');
    // ⭐ D6খ — ফিডের চাবি বানানো/বদলানো (পুরনো ঠিকানা বন্ধ)
    Route::post('/shops/{shop}/feed-token', [ShopController::class, 'feedToken'])->name('shop.feed_token');
    // ⭐ গ্যাপ ৬ — হেডলেস API-র চাবি
    Route::post('/shops/{shop}/api-key', [ShopController::class, 'apiKey'])->name('shop.api_key');
    Route::delete('/shops/{shop}/api-key', [ShopController::class, 'apiKeyOff'])->name('shop.api_key_off');
    // ⭐ গ্যাপ ৭৪ — দোকানের রং, লোগো, ব্যানার
    Route::post('/shops/{shop}/theme', [ShopThemeController::class, 'update'])->name('shop.theme');
    Route::delete('/shops/{shop}/theme/{kind}', [ShopThemeController::class, 'destroy'])->whereIn('kind', ['logo', 'banner'])->name('shop.theme.destroy');
    // ⭐ D6গ — Meta/TikTok সংযোগ
    Route::post('/shops/{shop}/social/{kind}', [ShopController::class, 'saveSocial'])->whereIn('kind', \App\Modules\Commerce\Models\SocialChannel::KINDS)->name('shop.social');

    // ⭐ গ্যাপ ১০ — দোকানে পণ্য আর পাতা CSV দিয়ে একসাথে
    Route::get('/listings/import', [ListingImportController::class, 'form'])->name('listing.import');
    Route::get('/listings/import/current.csv', [ListingImportController::class, 'template'])->name('listing.import.template');
    Route::post('/listings/import', [ListingImportController::class, 'import'])->middleware('throttle:10,1,commerce.listing.import.run')->name('listing.import.run');
    Route::get('/listings', [ListingController::class, 'index'])->name('listing.index');
    Route::post('/listings', [ListingController::class, 'store'])->name('listing.store');
    Route::put('/listings/{listing}', [ListingController::class, 'update'])->name('listing.update');
    // ⭐ E9 — অর্ডারপ্রতি কম আর বেশির সীমা ([[OrderLimitController]])
    Route::put('/listings/{listing}/limits', [OrderLimitController::class, 'update'])->name('listing.limits');
    // ⭐ গ্যাপ ৬৫ — প্রি/ব্যাক-অর্ডার
    Route::put('/listings/{listing}/advance', [\App\Modules\Commerce\Http\Controllers\ListingAdvanceController::class, 'update'])->name('listing.advance');
    // ⭐ গ্যাপ ৩৯ — কর্মীর বাছা "এগুলোও দেখুন"
    Route::put('/listings/{listing}/related', [\App\Modules\Commerce\Http\Controllers\RelatedPickController::class, 'update'])->name('listing.related');
    Route::get('/listings/page/{product}/edit', [ListingController::class, 'editPage'])->whereNumber('product')->name('listing.page.edit');
    Route::put('/listings/page/{product}', [ListingController::class, 'updatePage'])->whereNumber('product')->name('listing.page.update');
    // ⭐ গ্যাপ ১১ — পণ্যের পাতার বাড়তি ছবি
    Route::get('/listings/page/{product}/photos', [ListingPhotoController::class, 'index'])->whereNumber('product')->name('listing.photos');
    Route::get('/listings/page/{product}/photos/{photo}', [ListingPhotoController::class, 'show'])->whereNumber('product')->whereNumber('photo')->name('listing.photos.show');
    Route::post('/listings/page/{product}/photos', [ListingPhotoController::class, 'store'])->whereNumber('product')->middleware('throttle:30,1,commerce.listing.photos.store')->name('listing.photos.store');
    Route::delete('/listings/page/{product}/photos/{photo}', [ListingPhotoController::class, 'destroy'])->whereNumber('product')->whereNumber('photo')->name('listing.photos.destroy');

    // ⭐ D2 (18 Dec 2026) — অনলাইন অর্ডার; বদলের চাবি `commerce.order.manage` কন্ট্রোলারে
    Route::get('/orders', [OrderController::class, 'index'])->name('order.index');
    Route::get('/orders/pickup', [OrderController::class, 'pickup'])->name('order.pickup');
    // ⭐ গ্যাপ ১৮ — একসাথে তোলার তালিকা আর প্যাকিং স্লিপ ({order}-এর আগে)
    Route::get('/orders/pick-list', [PickListController::class, 'index'])->name('order.pick_list');
    Route::get('/orders/pick-list/print', [PickListController::class, 'print'])->middleware('throttle:20,1,commerce.order.pick_list.print')->name('order.pick_list.print');
    // ⭐ গ্যাপ ১৯ — অনলাইন অর্ডার CSV-তে ({order}-এর আগে)
    Route::get('/orders/export', [OrderExportController::class, 'form'])->name('order.export');
    Route::get('/orders/export.csv', [OrderExportController::class, 'csv'])->middleware('throttle:10,1,commerce.order.export.csv')->name('order.export.csv');
    Route::get('/orders/delivery', [OrderController::class, 'delivery'])->name('order.delivery');
    Route::get('/orders/create', [OrderController::class, 'create'])->name('order.create');
    Route::get('/orders/aisle', [OrderController::class, 'aisle'])->name('aisle.create');
    Route::post('/orders', [OrderController::class, 'store'])->name('order.store');
    Route::post('/orders/bulk', [OrderBulkController::class, 'apply'])->middleware('throttle:20,1,commerce.order.bulk')->name('order.bulk');
    // ⭐ গ্যাপ ৭৫ — কুরিয়ারের ট্র্যাকিং CSV তুলে অনেক অর্ডার একসাথে পাঠানো
    Route::post('/orders/tracking-import', [OrderTrackingImportController::class, 'store'])->middleware('throttle:10,1,commerce.order.tracking_import')->name('order.tracking_import');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('order.show');
    // ⭐ E7 — উপহারের রসিদ, দাম ছাড়া ([[GiftReceiptController]])
    Route::get('/orders/{order}/gift-receipt', [GiftReceiptController::class, 'show'])->name('order.gift_receipt');
    Route::post('/orders/{order}/ready', [OrderController::class, 'ready'])->name('order.ready');
    // ⓘ গ্যাপ ৩২-এর রিভিউ — কোড আন্দাজ আর নতুন-কোডের SMS ঠেকাতে মিনিটে ২০
    Route::post('/orders/{order}/hand-over', [OrderController::class, 'handOver'])->middleware('throttle:20,1,commerce.order.hand_over')->name('order.hand_over');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('order.cancel');
    // ⭐ গ্যাপ ১২ — পাঠানোর আগে অর্ডার বদল (পরিমাণ কমানো / লাইন বাদ)
    Route::get('/orders/{order}/edit-lines', [OrderEditController::class, 'edit'])->name('order.edit_lines');
    // ⭐ গ্যাপ ২৬ — কর্মীর ভেতরের নোট
    Route::post('/orders/{order}/notes', [OrderNoteController::class, 'store'])->middleware('throttle:60,1,commerce.order.notes.store')->name('order.notes.store');
    Route::post('/orders/{order}/hold', [OrderHoldController::class, 'hold'])->middleware('throttle:30,1,commerce.order.hold')->name('order.hold');
    Route::post('/orders/{order}/release', [OrderHoldController::class, 'release'])->middleware('throttle:30,1,commerce.order.release')->name('order.release');
    // ⭐ গ্যাপ ৪৪ — কর্মীর অর্ডার-ট্যাগ
    Route::put('/orders/{order}/tags', [\App\Modules\Commerce\Http\Controllers\OrderTagController::class, 'update'])->middleware('throttle:30,1,commerce.order.tags')->name('order.tags');
    // ⭐ গ্যাপ ৫০ — অর্ডার কর্মীকে দেওয়া
    Route::put('/orders/{order}/assign', [\App\Modules\Commerce\Http\Controllers\OrderAssignController::class, 'update'])->middleware('throttle:30,1,commerce.order.assign')->name('order.assign');
    Route::post('/orders/{order}/lines/{line}/cut', [OrderEditController::class, 'cut'])->whereNumber('line')->middleware('throttle:30,1,commerce.order.lines.cut')->name('order.lines.cut');
    Route::post('/orders/{order}/pay-link', [OrderController::class, 'payLink'])->name('order.pay_link');

    // ⭐ D3 (19 Dec 2026) — পেমেন্ট গেটওয়ে (চাবি `commerce.shop.manage` কন্ট্রোলারে) আর খাতায় আবার তোলা
    Route::get('/gateways', [GatewayController::class, 'index'])->name('gateway.index');
    Route::put('/gateways/{gateway}', [GatewayController::class, 'save'])->whereIn('gateway', OnlinePayments::DRIVERS)->name('gateway.save');
    Route::post('/payments/{payment}/book', [OrderController::class, 'bookPayment'])->name('payment.book');
    Route::post('/payments/{payment}/refund', [OrderController::class, 'refund'])->name('payment.refund');
    Route::post('/refunds/{refund}/ref', [OrderController::class, 'refundRef'])->name('refund.ref');
    // ⭐ D5ঘ — বাতিল অর্ডারের কার্ডের টাকা কার্ডে ফেরত (চাবি `commerce.payment.refund` কন্ট্রোলারে)
    Route::post('/order-gift-cards/{orderGiftCard}/restore', [OrderController::class, 'restoreGift'])->name('order.gift_restore');
    // ⭐ D3-২ — অনলাইনে নেওয়া টাকার তালিকা আর গেটওয়ের settlement মিলানো; চাবি কন্ট্রোলারে
    Route::get('/payments', [PaymentController::class, 'index'])->name('payment.index');
    Route::get('/payments/settle', [PaymentController::class, 'settle'])->name('payment.settle');
    Route::post('/payments/settle/compare', [PaymentController::class, 'compare'])->name('payment.compare');
    Route::post('/payments/settle', [PaymentController::class, 'submit'])->name('payment.submit');

    Route::post('/gateways/{gateway}/check', [GatewayController::class, 'check'])->whereIn('gateway', OnlinePayments::DRIVERS)
        ->middleware('throttle:10,1,commerce.gateway.check')->name('gateway.check');

    // ⭐ D4 (20 Dec 2026) — কুরিয়ার আর জোন (চাবি `commerce.shop.manage`), পার্সেল (চাবি `commerce.shipment.manage`) কন্ট্রোলারে
    Route::get('/couriers', [CourierController::class, 'index'])->name('courier.index');
    Route::put('/couriers/{courier}', [CourierController::class, 'save'])->whereIn('courier', CourierAccount::COURIERS)->name('courier.save');
    Route::post('/couriers/{courier}/check', [CourierController::class, 'check'])->whereIn('courier', CourierAccount::OUTSIDE)
        ->middleware('throttle:10,1,commerce.courier.check')->name('courier.check');
    Route::get('/couriers/{courier}/places', [CourierController::class, 'places'])->whereIn('courier', CourierAccount::OUTSIDE)
        ->middleware('throttle:60,1,commerce.courier.places')->name('courier.places');
    // Gap 80: a shop's own keys at a courier
    Route::put('/couriers/{courier}/shops/{storefront}', [CourierController::class, 'saveShopKeys'])->whereIn('courier', CourierAccount::OUTSIDE)
        ->whereNumber('storefront')->name('courier.shop_keys');
    Route::post('/zones', [CourierController::class, 'saveZone'])->name('zone.store');
    Route::put('/zones/{zone}', [CourierController::class, 'saveZone'])->name('zone.update');
    Route::get('/shipments', [ShipmentController::class, 'index'])->name('shipment.index');
    Route::get('/shipments/labels', [ShipmentController::class, 'labels'])->middleware('throttle:20,1,commerce.shipment.labels')->name('shipment.labels.print');
    Route::post('/orders/{order}/ship', [ShipmentController::class, 'book'])->name('shipment.book');
    Route::post('/orders/{order}/ship/record', [ShipmentController::class, 'record'])->name('shipment.record');
    Route::post('/shipments/{shipment}/cancel', [ShipmentController::class, 'cancel'])->name('shipment.cancel');
    Route::post('/shipments/{shipment}/take-back', [ShipmentController::class, 'takeBack'])->name('shipment.take_back');
    Route::post('/shipments/{shipment}/check', [ShipmentController::class, 'refresh'])->name('shipment.check');
    Route::post('/shipments/{shipment}/collected', [ShipmentController::class, 'collected'])->name('shipment.collected');
    Route::post('/shipments/{shipment}/book', [ShipmentController::class, 'bookCod'])->name('shipment.book_cod');

    // ⭐ D5ক (21 Dec 2026) — অনলাইন ফেরত (RMA); বদলের চাবি `commerce.return.manage` কন্ট্রোলারে
    Route::get('/returns', [ReturnController::class, 'index'])->name('return.index');
    // ⭐ D5ছ (25 Dec 2026) — রেফারাল (কেবল দেখা)
    Route::get('/referrals', [ReferralController::class, 'index'])->name('referral.index');
    // ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেল; চাবি কন্ট্রোলারে
    Route::get('/flash-sales', [FlashSaleController::class, 'index'])->name('flash.index');
    Route::get('/flash-sales/create', [FlashSaleController::class, 'create'])->name('flash.create');
    Route::post('/flash-sales', [FlashSaleController::class, 'store'])->name('flash.store');
    Route::get('/flash-sales/{flashSale}/edit', [FlashSaleController::class, 'edit'])->name('flash.edit');
    Route::put('/flash-sales/{flashSale}', [FlashSaleController::class, 'update'])->name('flash.update');
    Route::post('/flash-sales/{flashSale}/submit', [FlashSaleController::class, 'submit'])->name('flash.submit');
    Route::post('/flash-sales/{flashSale}/stop', [FlashSaleController::class, 'stop'])->name('flash.stop');
    // ⭐ গ্যাপ ৪৯ — ছেড়ে যাওয়া চেকআউট, কেবল দেখা
    Route::get('/abandoned-checkouts', [\App\Modules\Commerce\Http\Controllers\AbandonedCartController::class, 'index'])->name('abandoned.index');
    // ⭐ ফ্রি ডেলিভারির নিয়ম ([[FreeDelivery]])
    Route::get('/free-delivery', [\App\Modules\Commerce\Http\Controllers\FreeDeliveryController::class, 'index'])->name('free_delivery.index');
    Route::post('/free-delivery', [\App\Modules\Commerce\Http\Controllers\FreeDeliveryController::class, 'store'])->middleware('throttle:20,1,commerce.free_delivery.store')->name('free_delivery.store');
    Route::post('/free-delivery/{rule}/stop', [\App\Modules\Commerce\Http\Controllers\FreeDeliveryController::class, 'stop'])->name('free_delivery.stop');
    // ⭐ D5ঙ (24 Dec 2026) — সাবস্ক্রিপশন; চাবি কন্ট্রোলারে
    // ⭐ D6ঘ — Daraz/Shopify/WooCommerce জোড়া
    Route::get('/marketplaces', [MarketplaceController::class, 'index'])->name('marketplace.index');
    Route::post('/marketplaces', [MarketplaceController::class, 'save'])->name('marketplace.save');
    // ⭐ D6 A/B — দোকানের পাতার দুই রূপ (চাবি কন্ট্রোলারে)
    Route::get('/experiments', [ExperimentController::class, 'index'])->name('experiment.index');
    Route::post('/experiments', [ExperimentController::class, 'store'])->name('experiment.store');
    Route::post('/experiments/{experiment}/{action}', [ExperimentController::class, 'act'])->whereIn('action', ['start', 'stop'])->name('experiment.act');
    // ⭐ D6 Flow — স্বয়ংক্রিয় নিয়ম (চাবি কন্ট্রোলারে)
    Route::get('/flows', [FlowController::class, 'index'])->name('flow.index');
    Route::get('/flows/create', [FlowController::class, 'create'])->name('flow.create');
    Route::get('/flows/{flow}/edit', [FlowController::class, 'edit'])->name('flow.edit');
    Route::post('/flows/{flow?}', [FlowController::class, 'save'])->name('flow.save');
    // ⭐ D7 — কুইক কমার্স: তোলার সারি, রাইডার, হাব, পাওনা (চাবি কন্ট্রোলারে)
    Route::get('/quick', [QuickController::class, 'index'])->name('quick.index');
    Route::post('/quick/orders/{order}/pick-start', [QuickController::class, 'pickStart'])->name('quick.pick_start');
    Route::post('/quick/orders/{order}/pick-done', [QuickController::class, 'pickDone'])->name('quick.pick_done');
    Route::post('/quick/orders/{order}/dispatch', [QuickController::class, 'dispatch'])->name('quick.dispatch');
    Route::post('/quick/runs/{run}/step', [QuickController::class, 'step'])->name('quick.step');
    Route::get('/quick/setup', [QuickController::class, 'setup'])->name('quick.setup');
    Route::post('/quick/hubs/{hub?}', [QuickController::class, 'saveHub'])->name('quick.hub.save');
    Route::post('/quick/riders/{rider?}', [QuickController::class, 'saveRider'])->name('quick.rider.save');
    Route::get('/quick/pay', [QuickController::class, 'pay'])->name('quick.pay');
    Route::post('/quick/riders/{rider}/settle', [QuickController::class, 'settle'])->name('quick.settle');
    // ⭐ E2 — দোকান থেকে চাওয়া দর (উদ্ধৃতি বিক্রয়ের পর্দায়)
    Route::get('/quotes', [QuoteController::class, 'index'])->name('quote.index');
    // ⭐ E3 — কিট (চাবি কন্ট্রোলারে)
    Route::get('/bundles', [BundleController::class, 'index'])->name('bundle.index');
    Route::post('/bundles/{bundle?}', [BundleController::class, 'save'])->whereNumber('bundle')->name('bundle.save');
    Route::delete('/bundles/{bundle}', [BundleController::class, 'destroy'])->whereNumber('bundle')->name('bundle.destroy');
    // ⭐ D6ঙ — রিপোর্ট আর লাইভ ভিউ
    Route::get('/reports', [ReportController::class, 'index'])->name('report.index');
    // ⭐ D6ক — রিভিউয়ের সারি
    Route::get('/reviews', [ReviewController::class, 'index'])->name('review.index');
    Route::post('/reviews/{review}/decide', [ReviewController::class, 'decide'])->name('review.decide');
    // ⭐ দোকানের নিজের পাতা (ছোট CMS)
    Route::get('/pages', [ContentPageController::class, 'index'])->name('content.index');
    Route::post('/pages/{page?}', [ContentPageController::class, 'save'])->whereNumber('page')->name('content.save');
    Route::delete('/pages/{page}', [ContentPageController::class, 'destroy'])->whereNumber('page')->name('content.destroy');
    // ⭐ E8 — পণ্যের প্রশ্নের সারি
    // ⭐ গ্যাপ ৫ — B2B প্রতিষ্ঠানের লোক
    Route::get('/trade-people', [TradeMemberController::class, 'index'])->name('trade.index');
    Route::post('/trade-people/{member?}', [TradeMemberController::class, 'save'])->whereNumber('member')->name('trade.save');
    Route::delete('/trade-people/{member}', [TradeMemberController::class, 'destroy'])->whereNumber('member')->name('trade.destroy');
    // ⭐ গ্যাপ ১৩ — প্রতিষ্ঠানের নিজের ক্যাটালগ (দামের তালিকা আর বাছা পণ্য)
    Route::get('/trade-catalogs', [TradeCatalogController::class, 'index'])->name('trade_catalog.index');
    Route::post('/trade-catalogs', [TradeCatalogController::class, 'store'])->name('trade_catalog.store');
    Route::delete('/trade-catalogs/{catalog}', [TradeCatalogController::class, 'destroy'])->whereNumber('catalog')->name('trade_catalog.destroy');
    // ⭐ গ্যাপ ১৫ — খোঁজের সমার্থক শব্দ
    Route::get('/search-words', [SearchWordController::class, 'index'])->name('search_word.index');
    Route::post('/search-words', [SearchWordController::class, 'store'])->middleware('throttle:30,1,commerce.search_word.store')->name('search_word.store');
    Route::delete('/search-words/{word}', [SearchWordController::class, 'destroy'])->whereNumber('word')->name('search_word.destroy');
    // ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ
    Route::get('/shop-pauses', [ShopPauseController::class, 'index'])->name('shop_pause.index');
    Route::post('/shop-pauses', [ShopPauseController::class, 'store'])->middleware('throttle:30,1,commerce.shop_pause.store')->name('shop_pause.store');
    Route::delete('/shop-pauses/{pause}', [ShopPauseController::class, 'destroy'])->whereNumber('pause')->name('shop_pause.destroy');
    // ⭐ গ্যাপ ২৩ — দোকানের ঘোষণার পট্টি
    Route::get('/shop-notices', [ShopNoticeController::class, 'index'])->name('shop_notice.index');
    Route::post('/shop-notices', [ShopNoticeController::class, 'store'])->middleware('throttle:30,1,commerce.shop_notice.store')->name('shop_notice.store');
    Route::delete('/shop-notices/{notice}', [ShopNoticeController::class, 'destroy'])->whereNumber('notice')->name('shop_notice.destroy');
    // ⭐ গ্যাপ ২১ — ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ
    Route::get('/cod-blocks', [CodBlockController::class, 'index'])->name('cod_block.index');
    Route::post('/cod-blocks', [CodBlockController::class, 'store'])->middleware('throttle:30,1,commerce.cod_block.store')->name('cod_block.store');
    Route::delete('/cod-blocks/{block}', [CodBlockController::class, 'destroy'])->whereNumber('block')->name('cod_block.destroy');
    Route::get('/questions', [QuestionController::class, 'index'])->name('question.index');
    Route::post('/questions/{question}/decide', [QuestionController::class, 'decide'])->whereNumber('question')->name('question.decide');
    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscription.index');
    Route::post('/subscriptions/{subscription}/{action}', [SubscriptionController::class, 'act'])->whereIn('action', ['pause', 'resume', 'cancel'])
        ->name('subscription.act');
    Route::post('/orders/{order}/returns', [ReturnController::class, 'store'])->name('return.store');
    Route::post('/returns/{return}/decide', [ReturnController::class, 'decide'])->name('return.decide');
    Route::post('/returns/{return}/receive', [ReturnController::class, 'receive'])->name('return.receive');
    Route::post('/returns/{return}/refund', [ReturnController::class, 'refund'])->name('return.refund');
});

/*
 * ⭐ D2-২ (18 Dec 2026) — খোলা দোকান আর পেমেন্ট লিংক, লগইন ছাড়া।
 * ⓘ কোম্পানি আসে ঠিকানা থেকে ([[OpensTheShopDoor]]); দোকান খোলা না থাকলে বা কমার্স বন্ধ থাকলে 404।
 * ⛔ চেকআউটে আলাদা হার-সীমা (`commerce-checkout`: ফোন আর IP ধরে); পাতা দেখায় IP-তে মিনিটে ১২০।
 */
// ⓘ `picks_its_company` — অতিথির কোম্পানি ঠিকানা থেকে; স্থগিত/বন্ধ কোম্পানির দোকান 404 ([[RefuseSwitchedOffScreens::PICKS_ITS_COMPANY]], abos-64)
// ⭐ গ্যাপ ২৫ — দোকানের robots.txt: দরজার বাইরে (খসড়া/বন্ধ দোকানেও "Disallow: /"), কোম্পানি `picks_its_company`-এর পাহারায়
Route::group(['middleware' => ['throttle:60,1,commerce.robots'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/store/{shop}/robots.txt', [\App\Modules\Commerce\Http\Controllers\ShopRobotsController::class, 'show'])->name('storefront.robots');
});

// ⛔ throttle-এ সবসময় তৃতীয় ঘর (নিজের নাম): নাম ছাড়া Laravel একই IP/ব্যবহারকারীর সব `throttle:N,M` একই গোনায় রাখে — দোকানের
//    দলের ১২০-এর প্রতিটা পাতা লগইন-কোডের ৫-এর গোনাও খেত, পাঁচ পাতা ঘুরলেই ক্রেতা কোড পেতেন না (rel-19 লাল; CommerceThrottlesCountAloneTest)
Route::group(['middleware' => [OpensTheShopDoor::class, 'throttle:120,1,commerce.shop'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/store/{shop}', [StorefrontController::class, 'show'])->name('storefront.show');
    // ⭐ D1 — দোকান ক্রেতার ফোনে অ্যাপের মতো (PWA): manifest, আইকন, worker (scope /store/{shop}), অফলাইন পাতা — দোকানের দরজার পেছনেই
    Route::get('/store/{shop}/manifest.webmanifest', [ShopAppController::class, 'manifest'])->middleware('throttle:60,1,commerce.storefront.app.manifest')->name('storefront.app.manifest');
    Route::get('/store/{shop}/icon.svg', [ShopAppController::class, 'icon'])->middleware('throttle:120,1,commerce.storefront.app.icon')->name('storefront.app.icon');
    Route::get('/store/{shop}/sw.js', [ShopAppController::class, 'worker'])->middleware('throttle:60,1,commerce.storefront.app.worker')->name('storefront.app.worker');
    Route::get('/store/{shop}/offline', [ShopAppController::class, 'offline'])->middleware('throttle:60,1,commerce.storefront.app.offline')->name('storefront.app.offline');
    // Gap 79: browse / search page (read only, paginated)
    Route::get('/store/{shop}/browse', [StorefrontController::class, 'browse'])->middleware('throttle:120,1,commerce.storefront.browse')->name('storefront.browse');
    Route::post('/store/{shop}/checkout', [StorefrontController::class, 'checkout'])->middleware('throttle:commerce-checkout')->name('storefront.checkout');
    Route::get('/pay/{token}', [StorefrontController::class, 'pay'])->middleware(TokenDoor::for(PayLinkDoor::class))->name('pay.show');
    // ⭐ D5খ (22 Dec 2026) — ক্রেতার অ্যাকাউন্ট: ফোনে কোড, নিজের অর্ডার, ঠিকানা; ⓘ সব পাতা সেশনের নিজের গ্রাহকের ([[BuyerAccountController]])
    Route::get('/store/{shop}/login', [BuyerAccountController::class, 'loginForm'])->name('account.login');
    Route::post('/store/{shop}/login/code', [BuyerAccountController::class, 'sendCode'])->middleware('throttle:5,1,commerce.account.code')->name('account.code');
    Route::post('/store/{shop}/login', [BuyerAccountController::class, 'logIn'])->middleware('throttle:10,1,commerce.account.enter')->name('account.enter');
    Route::get('/store/{shop}/account', [BuyerAccountController::class, 'show'])->middleware(RequiresTheShopsBuyer::class.':login')->name('account.show');
    Route::post('/store/{shop}/account/addresses', [BuyerAccountController::class, 'saveAddress'])->middleware('throttle:20,1,commerce.account.address.store')->middleware(RequiresTheShopsBuyer::class)->name('account.address.store');
    Route::delete('/store/{shop}/account/addresses/{address}', [BuyerAccountController::class, 'deleteAddress'])->whereNumber('address')
        ->middleware('throttle:20,1,commerce.account.address.destroy')->middleware(RequiresTheShopsBuyer::class)->name('account.address.destroy');
    Route::post('/store/{shop}/logout', [BuyerAccountController::class, 'logOut'])->middleware(RequiresTheShopsBuyer::class.':login')->name('account.logout');
    // ⭐ গ্যাপ ২৪ — নিজের বিলের PDF (ক্রেতা সেশন থেকে, বিল নিজের অর্ডারের হতে হবে)
    Route::get('/store/{shop}/account/bills/{bill}', [BuyerAccountController::class, 'bill'])->whereUuid('bill')->middleware('throttle:20,1,commerce.account.bill')->middleware(RequiresTheShopsBuyer::class)->name('account.bill');
    // ⭐ D5ঙ — নিজের সাবস্ক্রিপশন থামানো, চালু, একবার বাদ, বন্ধ
    Route::post('/store/{shop}/account/subscriptions/{subscription}/{action}', [BuyerAccountController::class, 'subscription'])
        ->whereNumber('subscription')->whereIn('action', ['pause', 'resume', 'skip', 'cancel'])->middleware('throttle:20,1,commerce.account.subscription')->middleware(RequiresTheShopsBuyer::class)->name('account.subscription');
    // ⭐ D6খ — পণ্যের ফিড (Google/Facebook/TikTok) আর পণ্যের ছবি
    Route::get('/store/{shop}/feed/{token}.xml', [ProductFeedController::class, 'feed'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:30,1,commerce.storefront.feed')->name('storefront.feed');
    // ⭐ গ্যাপ ৬৭ — একই ফিড CSV-তে (একই গোপন চাবি)
    Route::get('/store/{shop}/feed/{token}.csv', [ProductFeedController::class, 'feedCsv'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:30,1,commerce.storefront.feed_csv')->name('storefront.feed_csv');
    Route::get('/store/{shop}/image/{product}', [ProductFeedController::class, 'image'])->whereNumber('product')
        ->middleware('throttle:300,1,commerce.storefront.image')->name('storefront.image');
    // ⭐ গ্যাপ ১১ — পণ্যের পাতার বাড়তি ছবি
    Route::get('/store/{shop}/photo/{product}/{photo}', [ProductFeedController::class, 'photo'])->whereNumber('product')->whereNumber('photo')
        ->middleware('throttle:300,1,commerce.storefront.photo')->name('storefront.photo');
    // ⭐ গ্যাপ ৭৪ — দোকানের লোগো আর ব্যানার
    Route::get('/store/{shop}/brand/{kind}', [ProductFeedController::class, 'brand'])->whereIn('kind', ['logo', 'banner'])
        ->middleware('throttle:300,1,commerce.storefront.brand')->name('storefront.brand');
    // ⭐ E1 — পণ্যের নিজের পাতা (পুরনো ঠিকানা হলে 301) আর sitemap.xml
    Route::get('/store/{shop}/p/{slug}', [StorefrontController::class, 'product'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('storefront.product');
    // ⭐ দোকানের নিজের পাতা
    Route::get('/store/{shop}/page/{slug}', [StorefrontController::class, 'page'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('storefront.page');
    // ⭐ E10 — পিকআপের জায়গা আর কোম্পানির অন্য দোকান
    Route::get('/store/{shop}/pickup-points', [StorefrontController::class, 'pickups'])->name('storefront.pickups');
    // ⭐ গ্যাপ ৯ — পণ্য তুলনা (ক্রেতার সেশনে কেবল)
    Route::get('/store/{shop}/compare', [StorefrontController::class, 'compare'])->name('storefront.compare');
    Route::post('/store/{shop}/compare/{product}', [StorefrontController::class, 'compareToggle'])->whereNumber('product')
        ->middleware('throttle:30,1,commerce.storefront.compare.toggle')->name('storefront.compare.toggle');
    Route::get('/store/{shop}/sitemap.xml', [ProductFeedController::class, 'sitemap'])->middleware('throttle:30,1,commerce.storefront.sitemap')->name('storefront.sitemap');
    // ⭐ D6ক — একটা পণ্যের প্রকাশিত রিভিউ; নিজের কেনা পণ্যের রিভিউ লেখা
    Route::get('/store/{shop}/reviews/{product}', [StorefrontController::class, 'reviews'])->whereNumber('product')->name('storefront.reviews');
    Route::post('/store/{shop}/account/reviews/{product}', [BuyerAccountController::class, 'review'])->whereNumber('product')
        ->middleware('throttle:10,1,commerce.account.review')->middleware(RequiresTheShopsBuyer::class)->name('account.review');
    // ⭐ E8 — লগইন করা ক্রেতার প্রশ্ন
    Route::post('/store/{shop}/account/questions/{product}', [BuyerAccountController::class, 'ask'])->whereNumber('product')
        ->middleware('throttle:10,1,commerce.account.ask')->middleware(RequiresTheShopsBuyer::class)->name('account.ask');
    // ⭐ E2 — প্রাতিষ্ঠানিক ক্রেতার দর চাওয়া আর পাঠানো দরে উত্তর
    Route::post('/store/{shop}/quote', [StorefrontController::class, 'quote'])->middleware('throttle:10,1,commerce.storefront.quote')->name('storefront.quote');
    Route::post('/store/{shop}/account/quotes/{quote}/{answer}', [BuyerAccountController::class, 'quoteAnswer'])->whereNumber('quote')
        ->whereIn('answer', ['accept', 'reject'])->middleware('throttle:10,1,commerce.account.quote')->middleware(RequiresTheShopsBuyer::class)->name('account.quote');
    // ⭐ D5ঝ — পছন্দের তালিকায় রাখা/সরানো
    // ⭐ গ্যাপ ৫ — প্রতিষ্ঠানের লোকের সীমার বেশি অর্ডারে হ্যাঁ/না
    Route::post('/store/{shop}/account/trade/{ask}/{answer}', [BuyerAccountController::class, 'trade'])->whereNumber('ask')
        ->whereIn('answer', ['approve', 'refuse'])->middleware('throttle:20,1,commerce.account.trade')->middleware(RequiresTheShopsBuyer::class)->name('account.trade');
    Route::post('/store/{shop}/account/wishlist/{product}', [BuyerAccountController::class, 'wish'])->whereNumber('product')
        ->middleware('throttle:30,1,commerce.account.wish')->middleware(RequiresTheShopsBuyer::class)->name('account.wish');
    // ⭐ রিভিউ (গ্যাপ ৪৭) — দাম কমার SMS-এ ক্রেতার আলাদা সম্মতি
    Route::post('/store/{shop}/account/wishlist-price-alerts', [BuyerAccountController::class, 'priceAlerts'])
        ->middleware('throttle:10,1,commerce.account.wish.price_alerts')->middleware(RequiresTheShopsBuyer::class)->name('account.wish.price_alerts');
    // ⭐ E5 — সংরক্ষিত কার্ট (নিজের; রাখা, খোলা, নাম বদল, মোছা) আর পছন্দের তালিকার শেয়ার-লিংক ([[SavedCartController]])
    Route::post('/store/{shop}/account/carts', [SavedCartController::class, 'store'])->middleware('throttle:20,1,commerce.saved.store')->middleware(RequiresTheShopsBuyer::class)->name('saved.store');
    Route::get('/store/{shop}/account/carts/{cart}/open', [SavedCartController::class, 'open'])->whereNumber('cart')->middleware(RequiresTheShopsBuyer::class)->name('saved.open');
    Route::post('/store/{shop}/account/carts/{cart}/rename', [SavedCartController::class, 'rename'])->whereNumber('cart')
        ->middleware('throttle:20,1,commerce.saved.rename')->middleware(RequiresTheShopsBuyer::class)->name('saved.rename');
    Route::delete('/store/{shop}/account/carts/{cart}', [SavedCartController::class, 'destroy'])->whereNumber('cart')
        ->middleware('throttle:20,1,commerce.saved.destroy')->middleware(RequiresTheShopsBuyer::class)->name('saved.destroy');
    Route::post('/store/{shop}/account/wishlist-share', [SavedCartController::class, 'share'])->middleware('throttle:10,1,commerce.wishlist.share')->middleware(RequiresTheShopsBuyer::class)->name('wishlist.share');
    Route::post('/store/{shop}/account/wishlist-share/stop', [SavedCartController::class, 'stopShare'])->middleware('throttle:10,1,commerce.wishlist.unshare')->middleware(RequiresTheShopsBuyer::class)->name('wishlist.unshare');
    Route::get('/store/{shop}/wishlist/{token}', [SavedCartController::class, 'shared'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:60,1,commerce.wishlist.shared')->middleware(TokenDoor::for(WishlistShareDoor::class))->name('wishlist.shared');
    // ⭐ গ্যাপ ১৪ — উপহারের তালিকা থেকে "উপহার দিন": সেশনে তালিকাটা মনে রেখে দোকানে
    Route::get('/store/{shop}/wishlist/{token}/give', [SavedCartController::class, 'give'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:60,1,commerce.wishlist.give')->middleware(TokenDoor::for(WishlistShareDoor::class))->name('wishlist.give');
    // ⭐ D5জ — ফেলে যাওয়া কার্টের মনে করানো থামানো (লিংকের টোকেনে)
    Route::post('/store/{shop}/cart/{token}/stop', [StorefrontController::class, 'stopCart'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:10,1,commerce.cart.stop')->middleware(TokenDoor::for(CartLinkDoor::class))->name('cart.stop');
    // ⭐ D6 কনসেন্ট — বিজ্ঞাপনের মাপে হ্যাঁ/না (সেশনে), আর লগইন করা ক্রেতার অফারের হ্যাঁ/না (CRM-এর খাতায়)
    Route::post('/store/{shop}/ads-consent', [StorefrontController::class, 'adsConsent'])->middleware('throttle:20,1,commerce.storefront.ads_consent')->name('storefront.ads_consent');
    Route::post('/store/{shop}/account/offers', [BuyerAccountController::class, 'offers'])->middleware('throttle:10,1,commerce.account.offers')->middleware(RequiresTheShopsBuyer::class)->name('account.offers');
    // ⭐ D3 — গেটওয়েতে পাঠানো (SSLCommerz, bKash); ⓘ প্রতিটা ক্লিকে নতুন চেষ্টার সারি, তাই কড়া সীমা
    Route::post('/pay/{token}/{gateway}', [StorefrontController::class, 'payWith'])->whereIn('gateway', OnlinePayments::DRIVERS)
        ->middleware('throttle:10,1,commerce.pay.start')->middleware(TokenDoor::for(PayLinkDoor::class))->name('pay.start');
    // ⭐ D5ক — ক্রেতার ফেরত চাওয়া; ⓘ চাবি লিংকের টোকেন, সীমা আর পরিমাণ সার্ভারে
    Route::post('/pay/{token}/return', [StorefrontController::class, 'askReturn'])->middleware('throttle:5,1,commerce.return.request')->middleware(TokenDoor::for(PayLinkDoor::class))->name('return.request');
    // ⭐ D5ঘ — গিফট কার্ড / স্টোর ক্রেডিটে পরিশোধ (কার্ড নম্বর 16 অঙ্ক; ভুল আন্দাজ ঠেকাতে মিনিটে 5)
    Route::post('/pay/{token}/gift-card', [StorefrontController::class, 'payGift'])->middleware('throttle:5,1,commerce.pay.gift')->middleware(TokenDoor::for(PayLinkDoor::class))->name('pay.gift');
    // ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে বাতিল (লিংকের টোকেন বা অ্যাকাউন্ট); নিয়ম [[BuyerCancels]]-এ, দোকানের সুইচে
    Route::post('/pay/{token}/cancel', [StorefrontController::class, 'buyerCancel'])->middleware('throttle:5,1,commerce.pay.cancel')->middleware(TokenDoor::for(PayLinkDoor::class))->name('pay.cancel');
    // ⭐ গ্যাপ ৪৬ — ক্রেতা পাঠানোর আগে ঠিকানা ঠিক করেন ([[BuyerAddressFix]])
    Route::put('/pay/{token}/address', [StorefrontController::class, 'fixAddress'])->middleware('throttle:5,1,commerce.pay.address')->middleware(TokenDoor::for(PayLinkDoor::class))->name('pay.address');
    // ⭐ গ্যাপ ৩৬ — ক্রেতা নিজের তথ্য নামান (কেবল নিজের, এই দোকানের; ভেতরের ঘর নয় — [[BuyerData]])
    Route::get('/store/{shop}/account/my-data', [BuyerAccountController::class, 'myData'])->middleware('throttle:3,1,commerce.account.data')->middleware(RequiresTheShopsBuyer::class)->name('account.data');
    Route::post('/store/{shop}/account/orders/{order}/cancel', [BuyerAccountController::class, 'cancelOrder'])->whereUuid('order')
        ->middleware('throttle:5,1,commerce.account.order.cancel')->middleware(RequiresTheShopsBuyer::class)->name('account.order.cancel');
    Route::put('/store/{shop}/account/orders/{order}/address', [BuyerAccountController::class, 'fixAddress'])->whereUuid('order')
        ->middleware('throttle:5,1,commerce.account.order.address')->middleware(RequiresTheShopsBuyer::class)->name('account.order.address');
});
