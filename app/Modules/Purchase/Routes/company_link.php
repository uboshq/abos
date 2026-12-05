<?php

declare(strict_types=1);

use App\Modules\Purchase\Http\Controllers\CompanyLinkController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ কোম্পানির সাথে সংযোগ — নমুনা v5 পর্দা ২৩ (সংযোগ), ২৪ (পণ্য মেলানো), ২৫ (পাঠানোর খাতা); ৫ ডিসেম্বর ২০২৬।
 * ⓘ ক্রয়ের দলের ভিতরে (`/purchase/company-link…`, নাম `purchase.company_link.*`); চাবি controller-এ: `purchase.manage`।
 */
Route::prefix('company-link')->name('company_link.')->group(function () {
    Route::get('/', [CompanyLinkController::class, 'index'])->name('index');
    Route::post('/', [CompanyLinkController::class, 'store'])->name('store');
    Route::put('/{link}', [CompanyLinkController::class, 'update'])->whereNumber('link')->name('update');
    Route::post('/{link}/test', [CompanyLinkController::class, 'test'])->whereNumber('link')->name('test');
    Route::post('/{link}/stop', [CompanyLinkController::class, 'stop'])->whereNumber('link')->name('stop');
    Route::post('/{link}/send-today', [CompanyLinkController::class, 'sendToday'])->whereNumber('link')->name('send_today');

    Route::get('/{link}/products', [CompanyLinkController::class, 'products'])->whereNumber('link')->name('products');
    Route::post('/{link}/products/refresh', [CompanyLinkController::class, 'refreshProducts'])->whereNumber('link')->name('products.refresh');
    Route::put('/{link}/products', [CompanyLinkController::class, 'saveProducts'])->whereNumber('link')->name('products.save');

    Route::get('/{link}/log', [CompanyLinkController::class, 'log'])->whereNumber('link')->name('log');
    Route::post('/sends/{send}/resend', [CompanyLinkController::class, 'resend'])->whereNumber('send')->name('resend');
});
