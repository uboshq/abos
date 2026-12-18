<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Middleware\RefuseModulesOffOnThePhone;
use App\Http\Middleware\RemembersAPhoneWrite;
use App\Http\Middleware\ResolveCompanyContext;
use App\Modules\SalesIntel\Http\Controllers\Connect\ExternalApiController;
use App\Modules\SalesIntel\Http\Controllers\Connect\PhoneEntryController;
use App\Modules\SalesIntel\Http\Middleware\AuthenticatesAnApiKey;
use Illuminate\Support\Facades\Route;

/*
 * সেলস ইন্টেলিজেন্সের দুই দরজা — নমুনা v4-এর পর্দা ১৯ আর ২২ (মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ১) ফোন — `/api/v1/sales-intel/…`: হিসাব/HR-এর ফোন-দরজার একই পাহারা (টোকেন, `abilities:app`, কোম্পানির প্রসঙ্গ, ফোনে মডিউল বন্ধ
 *    থাকলে ৪০৩ `module_off`)। লেখায় `Idempotency-Key` বাধ্যতামূলক — নেট এলে ফোন আবার পাঠালেও এন্ট্রি একটাই।
 * ২) বাইরের সফটওয়্যার — `/api/v1/sales-intel/ext/…`: লগইন নয়, চাবি ([[AuthenticatesAnApiKey]]); চাবিই কোম্পানি বলে।
 */
Route::prefix('v1/sales-intel')
    ->middleware([
        'auth:sanctum',
        'throttle:app',
        'abilities:'.AuthController::APP,
        ResolveCompanyContext::class,
        RefuseModulesOffOnThePhone::class.':sales_intel',
    ])
    ->group(function (): void {
        Route::get('/setup', [PhoneEntryController::class, 'setup'])->name('phone.setup');
        Route::get('/entries', [PhoneEntryController::class, 'index'])->name('phone.entries.index');
        Route::post('/entries', [PhoneEntryController::class, 'store'])->middleware(RemembersAPhoneWrite::class.':required')->name('phone.entries.store');
        Route::get('/entries/{id}', [PhoneEntryController::class, 'show'])->whereUuid('id')->name('phone.entries.show');
        Route::put('/entries/{id}', [PhoneEntryController::class, 'update'])->whereUuid('id')->name('phone.entries.update');
        Route::post('/entries/{id}/submit', [PhoneEntryController::class, 'submit'])->whereUuid('id')->middleware(RemembersAPhoneWrite::class.':required')->name('phone.entries.submit');
    });

// ⓘ `picks_its_company` — চাবি থেকে কোম্পানি; স্থগিত বা বন্ধ কোম্পানির চাবি ৪০৪ ([[\App\Http\Middleware\GuardsGuestApiRoutes]], ১৯ ডিসেম্বর ২০২৬)
Route::group([\App\Http\Middleware\RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::prefix('v1/sales-intel/ext')
        ->middleware(['throttle:120,1,si-ext', AuthenticatesAnApiKey::class])
        ->group(function (): void {
            Route::get('/products', [ExternalApiController::class, 'products'])->name('ext.products');
            Route::get('/distributors', [ExternalApiController::class, 'distributors'])->name('ext.distributors');
            Route::get('/outlets', [ExternalApiController::class, 'outlets'])->name('ext.outlets');
            Route::get('/team', [ExternalApiController::class, 'team'])->name('ext.team');
            Route::get('/results', [ExternalApiController::class, 'results'])->name('ext.results');
            Route::post('/entries', [ExternalApiController::class, 'store'])->middleware(RemembersAPhoneWrite::class.':required')->name('ext.entries.store');
            // ⭐ ডিপোর মজুদ (পরিকল্পনার গ-৫) — দিনশেষের ছবি
            Route::post('/stock', [ExternalApiController::class, 'stock'])->middleware(RemembersAPhoneWrite::class.':required')->name('ext.stock.store');
        });
});
