<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Modules\Commerce\Http\Controllers\Api\CommerceReadApiController;
use App\Modules\Commerce\Http\Controllers\Api\CourierHookController;
use App\Modules\Commerce\Http\Controllers\Api\MarketplaceHookController;
use App\Modules\Commerce\Http\Controllers\Api\PaymentReturnController;
use App\Modules\Commerce\Http\Controllers\Api\StorefrontApiController;
use App\Modules\Commerce\Http\Middleware\OpensTheShopDoor;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ ডিজিটাল কমার্স D3 (19 Dec 2026) — গেটওয়ে থেকে ফেরা আর IPN। নাম `api.commerce.*`, ঠিকানা `/api/commerce/...`।
 * ⓘ CSRF আর সেশন নেই (গেটওয়ে অন্য সাইট থেকে POST করে); প্রমাণ গেটওয়ের সার্ভার আর সই/হ্যাশে ([[OnlinePayments::complete()]])।
 */
// ⓘ `picks_its_company` — প্রতিটা দরজা নিজের কোম্পানি নিজে চেনে (গেটওয়ের লেনদেন, কুরিয়ার/মার্কেটপ্লেসের গোপন অংশ, দোকানের ঠিকানা),
//    তারপর api-র অতিথি পাহারা স্থগিত বা বন্ধ কোম্পানিকে ৪০৪ দেয় ([[RefuseSwitchedOffScreens::PICKS_ITS_COMPANY]], EveryGuestApiDoorIsGuardedTest)
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::match(['get', 'post'], 'commerce/pay/{tran}/return', [PaymentReturnController::class, 'back'])
        ->where('tran', 'C[0-9]{6}[A-Z0-9]{13,14}')->middleware('throttle:60,1,commerce.api.pay.return')->middleware(\App\Http\Middleware\TokenDoor::for(\App\Modules\Commerce\TokenDoors\PaymentReturnDoor::class))->name('pay.return');
    Route::post('commerce/ipn', [PaymentReturnController::class, 'ipn'])->middleware('throttle:600,1,commerce.api.pay.ipn')->name('pay.ipn');

    // ⭐ D4 (20 Dec 2026) — কুরিয়ারের খবর; ⓘ প্রমাণ ঠিকানার গোপন অংশ + চালকের সই, ধাপ আসে কুরিয়ারের সার্ভার থেকে ([[CourierHookController]])
    Route::post('commerce/courier/{courier}/{token}', CourierHookController::class)
        ->whereIn('courier', ['pathao', 'steadfast', 'redx'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:600,1,commerce.api.courier.hook')->middleware(\App\Http\Middleware\TokenDoor::for(\App\Modules\Commerce\TokenDoors\CourierHookDoor::class))->name('courier.hook');

    // ⭐ D6ঘ (28 Dec 2026) — Shopify/WooCommerce-এর নতুন অর্ডার; ⓘ প্রমাণ ঠিকানার গোপন অংশ + দেহের HMAC সই ([[MarketplaceHookController]])
    Route::post('commerce/marketplace/{token}', MarketplaceHookController::class)->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:600,1,commerce.api.marketplace.hook')->middleware(\App\Http\Middleware\TokenDoor::for(\App\Modules\Commerce\TokenDoors\MarketplaceHookDoor::class))->name('marketplace.hook');

    // ⭐ গ্যাপ ৬ — হেডলেস দোকান: শুধু-পড়ার JSON (অ্যাপ বা অন্য ফ্রন্টএন্ড); দোকান আর কোম্পানি ঠিকানা থেকে ([[OpensTheShopDoor]]),
    //    চাবি দোকানের নিজের, রুটেই ([[ChecksTheShopsOwnKey]], ক-২) আর নিয়ন্ত্রকেও ([[StorefrontApiController::open()]]); কেবল GET
    Route::middleware([OpensTheShopDoor::class, \App\Modules\Commerce\Http\Middleware\ChecksTheShopsOwnKey::class, 'throttle:60,1,commerce.api.shop'])->prefix('commerce/store/{shop}')->name('storefront.')->group(function () {
        Route::get('/', [StorefrontApiController::class, 'shop'])->name('shop');
        Route::get('/products', [StorefrontApiController::class, 'products'])->name('products');
        Route::get('/products/{slug}', [StorefrontApiController::class, 'product'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('product');
        Route::get('/pages/{slug}', [StorefrontApiController::class, 'page'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('page');
    });

    // Gap 62: read API for orders and shop stock. Door = the company's own key with the `commerce` scope
    //    ([[AuthenticatesCompanyKey]], company from the key, per-key limit) + this route's own named throttle; GET only.
    //    No {param} pattern here: the key door must answer first (401), see ACompanyKeyDoorRefusesWithoutItsKeyTest
    Route::middleware([\App\Http\Middleware\AuthenticatesCompanyKey::class.':commerce', 'throttle:120,1,commerce.api.v1'])
        ->prefix('commerce/v1')->name('read.')->group(function () {
            Route::get('/shops', [CommerceReadApiController::class, 'shops'])->name('shops');
            Route::get('/orders', [CommerceReadApiController::class, 'orders'])->name('orders');
            Route::get('/orders/{order}', [CommerceReadApiController::class, 'order'])->name('order');
            Route::get('/stock', [CommerceReadApiController::class, 'stock'])->name('stock');
        });
});
