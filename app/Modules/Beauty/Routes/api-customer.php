<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Middleware\RefuseModulesOffOnThePhone;
use App\Http\Middleware\RemembersAPhoneWrite;
use App\Http\Middleware\ResolveCompanyContext;
use App\Modules\Beauty\Http\Controllers\Api\CustomerProfileApiController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটির গ্রাহক-পাতার ফোন-দরজা — `/api/v1/beauty/customers/{public_id}` (CRM-এর অংশ; HR/বিক্রয়ের ফোন-দরজার হুবহু পাহারা):
 * টোকেন, `abilities:app`, কোম্পানির প্রসঙ্গ, ফোনে বিউটি বন্ধ হলে ৪০৩। চাবি দেখে সার্ভিস ([[BeautyProfileCard]], [[CustomerProfiles]])।
 */
Route::prefix('v1/beauty/customers/{customer:public_id}')
    ->middleware([
        'auth:sanctum',
        'throttle:app',
        'abilities:'.AuthController::APP,
        ResolveCompanyContext::class,
        RefuseModulesOffOnThePhone::class.':beauty',
        'can:beauty.view', // the same door key as the customer page on the screen; each write's own key is checked in the service
    ])
    ->name('customer.')
    ->group(function (): void {
        Route::get('/', [CustomerProfileApiController::class, 'show'])->name('show');
        Route::put('/preferences', [CustomerProfileApiController::class, 'preferences'])->middleware(RemembersAPhoneWrite::class)->name('preferences');
        Route::put('/sensitive', [CustomerProfileApiController::class, 'sensitive'])->middleware(RemembersAPhoneWrite::class)->name('sensitive');
        Route::post('/formulas', [CustomerProfileApiController::class, 'formula'])->middleware(RemembersAPhoneWrite::class)->name('formula');
        Route::post('/family', [CustomerProfileApiController::class, 'family'])->middleware(RemembersAPhoneWrite::class)->name('family');
        Route::delete('/family/{member}', [CustomerProfileApiController::class, 'unfamily'])->middleware(RemembersAPhoneWrite::class)->name('unfamily');
        Route::post('/consents', [CustomerProfileApiController::class, 'consent'])->middleware(RemembersAPhoneWrite::class)->name('consent');
        Route::post('/merge', [CustomerProfileApiController::class, 'merge'])->middleware(RemembersAPhoneWrite::class)->name('merge');
    });
