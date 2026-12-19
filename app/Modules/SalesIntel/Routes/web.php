<?php

declare(strict_types=1);

use App\Modules\SalesIntel\Http\Controllers\CollectionController;
use App\Modules\SalesIntel\Http\Controllers\DistributorController;
use App\Modules\SalesIntel\Http\Controllers\DepotBoardController;
use App\Modules\SalesIntel\Http\Controllers\DepotStockController;
use App\Modules\SalesIntel\Http\Controllers\DistributorSummaryController;
use App\Modules\SalesIntel\Http\Controllers\DistributorViewController;
use App\Modules\SalesIntel\Http\Controllers\EntryController;
use App\Modules\SalesIntel\Http\Controllers\EntryViewController;
use App\Modules\SalesIntel\Http\Controllers\ForecastController;
use App\Modules\SalesIntel\Http\Controllers\IncentiveController;
use App\Modules\SalesIntel\Http\Controllers\GeoUnitController;
use App\Modules\SalesIntel\Http\Controllers\OutletController;
use App\Modules\SalesIntel\Http\Controllers\ProductController;
use App\Modules\SalesIntel\Http\Controllers\ReviewController;
use App\Modules\SalesIntel\Http\Controllers\SalesIntelReportController;
use App\Modules\SalesIntel\Http\Controllers\SettingsPageController;
use App\Modules\SalesIntel\Http\Controllers\SalesRouteController;
use App\Modules\SalesIntel\Http\Controllers\SoonController;
use App\Modules\SalesIntel\Http\Controllers\TodayController;
use App\Modules\SalesIntel\Http\Controllers\ReconcileController;
use App\Modules\SalesIntel\Http\Controllers\SubmittedController;
use App\Modules\SalesIntel\Http\Controllers\TargetController;
use App\Modules\SalesIntel\Http\Controllers\TeamMemberController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ সেলস ইন্টেলিজেন্স (মালিক, ২৮ নভেম্বর ২০২৬; কাজ শুরু ১ ডিসেম্বর, নমুনা v2 "ok")।
 * ⓘ তৈরি পাতাগুলো আগে, তারপর বাকিগুলোর "শীঘ্রই আসছে" পাতা — নইলে `{page}` তৈরি পাতাকেও ধরে ফেলত।
 * ⓘ `{page}` কেবল জানা পাতাগুলোর একটা ([[SoonController::PAGES]]) — অজানা হলে 404।
 */
Route::middleware(['auth', 'can:sales_intel.view'])->prefix('sales-intel')->group(function () {
    // ⭐ ধাপ ২ — ডিস্ট্রিবিউটর (অনুমতি controller-এ: দেখা master.view, বদল master.manage)
    Route::get('/distributors', [DistributorController::class, 'index'])->name('distributors.index');
    Route::get('/distributors/create', [DistributorController::class, 'create'])->name('distributors.create');
    Route::post('/distributors', [DistributorController::class, 'store'])->name('distributors.store');
    Route::get('/distributors/{distributor}/edit', [DistributorController::class, 'edit'])->name('distributors.edit');
    Route::put('/distributors/{distributor}', [DistributorController::class, 'update'])->name('distributors.update');
    // ⓘ কেবল দেখা — রিপোর্টের "শুরুর বকেয়া"-র উৎস; দেখার চাবিই যথেষ্ট ([[DistributorViewController]])
    Route::get('/distributors/{distributor}', [DistributorViewController::class, 'show'])->whereNumber('distributor')->name('distributors.show');

    // ⭐ ধাপ ২ — রুট আর দোকান
    Route::get('/routes', [SalesRouteController::class, 'index'])->name('routes.index');
    Route::get('/routes/create', [SalesRouteController::class, 'create'])->name('routes.create');
    Route::post('/routes', [SalesRouteController::class, 'store'])->name('routes.store');
    Route::get('/routes/{salesRoute}/edit', [SalesRouteController::class, 'edit'])->name('routes.edit');
    Route::put('/routes/{salesRoute}', [SalesRouteController::class, 'update'])->name('routes.update');

    Route::get('/outlets', [OutletController::class, 'index'])->name('outlets.index');
    Route::get('/outlets/create', [OutletController::class, 'create'])->name('outlets.create');
    Route::post('/outlets', [OutletController::class, 'store'])->name('outlets.store');
    Route::get('/outlets/{outlet}/edit', [OutletController::class, 'edit'])->name('outlets.edit');
    Route::put('/outlets/{outlet}', [OutletController::class, 'update'])->name('outlets.update');

    // ⭐ ধাপ ৩ — সেকেন্ডারি আর প্রাইমারি এন্ট্রি (অনুমতি controller-এ: sales_intel.entry.create)
    Route::get('/entries/{kind}/create', [EntryController::class, 'create'])->whereIn('kind', EntryController::SCREEN_KINDS)->name('entries.create');
    Route::post('/entries/{kind}', [EntryController::class, 'store'])->whereIn('kind', EntryController::SCREEN_KINDS)->name('entries.store');
    Route::get('/entries/{entry}/edit', [EntryController::class, 'edit'])->whereNumber('entry')->name('entries.edit');
    Route::put('/entries/{entry}', [EntryController::class, 'update'])->whereNumber('entry')->name('entries.update');
    // ⓘ কেবল দেখা — রিপোর্টের অঙ্কের উৎস; দেখার চাবিই যথেষ্ট (রুটের দল), লেখার চাবি লাগে না ([[EntryViewController]])
    Route::get('/entries/{entry}', [EntryViewController::class, 'show'])->whereNumber('entry')->name('entries.show');

    // ⭐ ধাপ ৩ — Area Manager-এর দৈনিক যাচাই (অনুমতি controller-এ: sales_intel.entry.approve)
    Route::get('/review', [ReviewController::class, 'index'])->name('review.index');
    Route::post('/review/approve-many', [ReviewController::class, 'approveMany'])->name('review.approve_many');
    Route::post('/review/{entry}', [ReviewController::class, 'decide'])->whereNumber('entry')->name('review.decide');

    // ⭐ আদায় ও জমা — নমুনা v3-এর পর্দা ৯ (অনুমতি controller-এ: দেখা view, লেখা entry.create, মেলানো collection.match)
    Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
    Route::post('/collections', [CollectionController::class, 'store'])->name('collections.store');
    Route::post('/collections/{entry}/match', [CollectionController::class, 'match'])->whereNumber('entry')->name('collections.match');

    // ⭐ রিপোর্ট — নমুনা v3-এর পর্দা ১২ (ABOS-এর রিপোর্ট ইঞ্জিন; চাবি sales_intel.report, controller-এ)
    Route::get('/reports/{slug}', [SalesIntelReportController::class, 'show'])->name('report.show');

    // ⭐ সেটিংস — নমুনা v2-এর পর্দা ৬ (চাবি sales_intel.settings.manage, controller-এ)
    Route::get('/settings', [SettingsPageController::class, 'edit'])->name('settings');
    Route::put('/settings', [SettingsPageController::class, 'update'])->name('settings.update');

    // ⭐ নমুনা v3-এর পর্দা ১০ — লক্ষ্য ও বাজেট (abos-82; দেখা sales_intel.view, লেখা target.manage, সিদ্ধান্ত target.approve — সেবায়)
    Route::get('/targets', [TargetController::class, 'index'])->name('targets.index');
    Route::post('/targets/versions', [TargetController::class, 'newVersion'])->name('targets.versions.store');
    Route::get('/targets/{plan}/edit', [TargetController::class, 'edit'])->whereNumber('plan')->name('targets.edit');
    Route::put('/targets/{plan}', [TargetController::class, 'save'])->whereNumber('plan')->name('targets.update');
    Route::post('/targets/{plan}/import', [TargetController::class, 'import'])->whereNumber('plan')->name('targets.import');
    Route::post('/targets/{plan}/submit', [TargetController::class, 'submit'])->whereNumber('plan')->name('targets.submit');
    Route::post('/targets/{plan}/decide', [TargetController::class, 'decide'])->whereNumber('plan')->name('targets.decide');

    // ⭐ নমুনা v3-এর পর্দা ১১ — ইনসেনটিভের নিয়ম আর হিসাব (abos-82; লেখা আর হিসাব চালানো incentive.manage)
    Route::get('/incentives', [IncentiveController::class, 'index'])->name('incentives.index');
    Route::get('/incentives/create', [IncentiveController::class, 'create'])->name('incentives.create');
    Route::post('/incentives', [IncentiveController::class, 'store'])->name('incentives.store');
    Route::get('/incentives/{rule}/edit', [IncentiveController::class, 'edit'])->whereNumber('rule')->name('incentives.edit');
    Route::put('/incentives/{rule}', [IncentiveController::class, 'update'])->whereNumber('rule')->name('incentives.update');
    Route::post('/incentives/calculate', [IncentiveController::class, 'calculate'])->name('incentives.calculations.store');
    // ⭐ ধাপ ২ — ভূগোল ও এলাকা, বিক্রয় দল (abos-82; নমুনা "এলাকা ও দল", মালিক "ok", ১ ডিসেম্বর ২০২৬)
    Route::get('/geography', [GeoUnitController::class, 'index'])->name('geography.index');
    Route::get('/geography/create', [GeoUnitController::class, 'create'])->name('geography.create');
    Route::post('/geography', [GeoUnitController::class, 'store'])->name('geography.store');
    Route::get('/geography/{geoUnit}/edit', [GeoUnitController::class, 'edit'])->name('geography.edit');
    Route::put('/geography/{geoUnit}', [GeoUnitController::class, 'update'])->name('geography.update');

    Route::get('/team', [TeamMemberController::class, 'index'])->name('team.index');
    Route::get('/team/create', [TeamMemberController::class, 'create'])->name('team.create');
    Route::post('/team', [TeamMemberController::class, 'store'])->name('team.store');
    Route::get('/team/{teamMember}/edit', [TeamMemberController::class, 'edit'])->name('team.edit');
    Route::put('/team/{teamMember}', [TeamMemberController::class, 'update'])->name('team.update');

    // ⭐ নমুনা v4-এর পর্দা ১৪ — পণ্য ও SKU (দেখা master.view, দর বসানো master.manage — controller-এ)
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import');
    // ⭐ নমুনা v7 — নতুন পণ্য এখান থেকেই, একই পণ্যের টেবিলে (চাবি: master.manage + inventory.product.create — controller-এ)
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}', [ProductController::class, 'edit'])->whereNumber('product')->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('products.update');

    // ⭐ নমুনা v4-এর পর্দা ১৫ — ডিস্ট্রিবিউটর সারাংশ (অনুমতি sales_intel.report — controller-এ)
    Route::get('/distributor-summary', [DistributorSummaryController::class, 'index'])->name('summary.index');

    // ⭐ ডিপোর মজুদ — পরিকল্পনার গ-৫ (নমুনা v6-এর পর্দা ২৪; অনুমতি sales_intel.report — controller-এ)
    Route::get('/stock', [DepotStockController::class, 'index'])->name('stock.index');
    // ⭐ ডিপো ও SR-এর মাসের চিত্র — নমুনা v6-এর পর্দা ২৮ (অনুমতি sales_intel.report — controller-এ)
    Route::get('/board', [DepotBoardController::class, 'index'])->name('board.index');

    // ⭐ নমুনা v4-এর পর্দা ১৭ — পূর্বাভাস (অনুমতি sales_intel.report — controller-এ)
    Route::get('/forecast', [ForecastController::class, 'index'])->name('forecast.index');

    // ⭐ নমুনা v4-এর পর্দা ১৮ — জমা দেওয়া রিপোর্ট (অনুমতি controller-এ)
    Route::get('/submitted', [SubmittedController::class, 'index'])->name('submitted.index');

    // ⭐ নমুনা v4-এর পর্দা ১৬ — জমা ব্যাংকের সাথে মেলানো (অনুমতি controller-এ)
    Route::get('/reconcile', [ReconcileController::class, 'index'])->name('reconcile.index');
    Route::post('/reconcile/import', [ReconcileController::class, 'import'])->name('reconcile.import');
    Route::post('/reconcile/confirm-all', [ReconcileController::class, 'confirmAll'])->name('reconcile.confirm_all');
    Route::post('/reconcile/{line}/confirm', [ReconcileController::class, 'confirm'])->whereNumber('line')->name('reconcile.confirm');
    Route::post('/reconcile/{line}/ours', [ReconcileController::class, 'ours'])->whereNumber('line')->name('reconcile.ours');

    // ⭐ নমুনা v4-এর পর্দা ১৩ — আজকের কাজ (অনুমতি controller-এ)
    Route::get('/today', [TodayController::class, 'index'])->name('today.index');

    // ⭐ সংযোগ — API চাবি, ABOS সংযোগ, Excel আমদানি (নমুনা v4-এর পর্দা ১৯–২১; সমন্বয়কের অংশ, ৫ ডিসেম্বর ২০২৬) — `{page}`-এর আগে
    if (is_file(__DIR__.'/connect.php')) {
        require __DIR__.'/connect.php';
    }

    Route::get('/{page}', SoonController::class)->where('page', '[a-z0-9-]+')->name('soon');
});

/*
 * ⭐ ডিপোর সম্মতি — লগইন ছাড়া পাতা (নমুনা v6-এর পর্দা ২৪; মালিক, ৭ ডিসেম্বর ২০২৬; পরিকল্পনার গ-৩)।
 * ⓘ খোলেন ডিপোর মালিক — তাঁর এই কোম্পানিতে লগইন নেই আর লাগবেও না। চাবি = ৪৮ অক্ষরের টোকেন (ডাটাবেজে কেবল sha256),
 *   রুটেই আকার বাঁধা; GET কেবল দেখায়, POST কেবল ঐ একটা চাবির সম্মতি বদলায় ("হ্যাঁ" বা বন্ধ) — আর কিছু নয়।
 */
// ⓘ 20 Dec 2026 — TokenDoor (DepotConsentDoor): চাবি মিলল, কোম্পানি খোলা, Sales Intel চালু ও লাইসেন্সে; না হলে ৪০৪
Route::prefix('sales-intel/consent')->middleware(['throttle:30,1,si-consent', \App\Http\Middleware\TokenDoor::for(\App\Modules\SalesIntel\TokenDoors\DepotConsentDoor::class)])->group(function () {
    Route::get('/{token}', [\App\Modules\SalesIntel\Http\Controllers\Connect\ConsentController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{48}')->name('consent.show');
    Route::post('/{token}', [\App\Modules\SalesIntel\Http\Controllers\Connect\ConsentController::class, 'answer'])
        ->where('token', '[A-Za-z0-9]{48}')->name('consent.answer');
});
