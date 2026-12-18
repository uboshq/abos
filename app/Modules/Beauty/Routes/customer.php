<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\CustomerController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটির গ্রাহক-পাতা (CRM-এর ভাগ) — CO-র `Routes/web.php` এটা `require` করে; নামের উপসর্গ "beauty." সেখান থেকে।
 * ⓘ গ্রাহক public_id দিয়ে; লেখার চাবি সার্ভিসে দেখা হয় ([[BeautyProfileCard]], [[CustomerProfiles]])।
 */
Route::middleware(['auth', 'can:beauty.view'])->prefix('beauty/customers')->name('customer.')->group(function () {
    Route::get('/', [CustomerController::class, 'index'])->name('index');
    Route::get('/{customer:public_id}', [CustomerController::class, 'show'])->name('show');
    Route::post('/{customer:public_id}/preferences', [CustomerController::class, 'preferences'])->name('preferences');
    Route::post('/{customer:public_id}/sensitive', [CustomerController::class, 'sensitive'])->name('sensitive');
    Route::post('/{customer:public_id}/formulas', [CustomerController::class, 'formula'])->name('formula');
    Route::post('/{customer:public_id}/family', [CustomerController::class, 'family'])->name('family');
    Route::delete('/{customer:public_id}/family/{member:public_id}', [CustomerController::class, 'unfamily'])->name('unfamily');
    Route::post('/{customer:public_id}/consents', [CustomerController::class, 'consent'])->name('consent');
});
