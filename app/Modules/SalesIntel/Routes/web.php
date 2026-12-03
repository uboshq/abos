<?php

declare(strict_types=1);

use App\Modules\SalesIntel\Http\Controllers\CollectionController;
use App\Modules\SalesIntel\Http\Controllers\DistributorController;
use App\Modules\SalesIntel\Http\Controllers\EntryController;
use App\Modules\SalesIntel\Http\Controllers\GeoUnitController;
use App\Modules\SalesIntel\Http\Controllers\OutletController;
use App\Modules\SalesIntel\Http\Controllers\ReviewController;
use App\Modules\SalesIntel\Http\Controllers\SalesIntelReportController;
use App\Modules\SalesIntel\Http\Controllers\SettingsPageController;
use App\Modules\SalesIntel\Http\Controllers\SalesRouteController;
use App\Modules\SalesIntel\Http\Controllers\SoonController;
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

    Route::get('/{page}', SoonController::class)->where('page', '[a-z0-9-]+')->name('soon');
});
