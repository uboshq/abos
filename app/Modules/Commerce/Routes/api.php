<?php

declare(strict_types=1);

use App\Modules\Commerce\Http\Controllers\Api\PaymentReturnController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ ডিজিটাল কমার্স D3 (19 Dec 2026) — গেটওয়ে থেকে ফেরা আর IPN। নাম `api.commerce.*`, ঠিকানা `/api/commerce/...`।
 * ⓘ CSRF আর সেশন নেই (গেটওয়ে অন্য সাইট থেকে POST করে); প্রমাণ গেটওয়ের সার্ভার আর সই/হ্যাশে ([[OnlinePayments::complete()]])।
 */
Route::match(['get', 'post'], 'commerce/pay/{tran}/return', [PaymentReturnController::class, 'back'])
    ->where('tran', 'C[0-9]{6}[A-Z0-9]{14}')->middleware('throttle:60,1')->name('pay.return');
Route::post('commerce/ipn', [PaymentReturnController::class, 'ipn'])->middleware('throttle:600,1')->name('pay.ipn');
