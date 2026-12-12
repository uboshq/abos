<?php

declare(strict_types=1);

use App\Modules\Pos\Http\Controllers\SoonController;
use App\Modules\Purchase\Http\Controllers\DirectPurchaseController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ POS কাউন্টার — আপাতত "শীঘ্রই আসছে" পাতা (মালিক, ৪ ডিসেম্বর ২০২৬; পরিকল্পনা ধাপ ১)। ⓘ ঠিকানা `pos-counter` —
 * বিক্রয়ের পুরনো কাউন্টার `/sales/pos`-এ আছে, নতুনটা তৈরি না হওয়া পর্যন্ত দুটো আলাদা।
 */
/*
 * ⭐ রিটেইল ক্রয় কাউন্টার — মালিকের ok করা নমুনার পর্দা ২ (১২ ডিসেম্বর ২০২৬)। ⓘ কন্ট্রোলার সরাসরি ক্রয়েরই, তাই তার নিজের
 * `can:purchase.bill.create`-ও লাগে; জমা আর সারাংশ যায় `purchase.direct.store` / `purchase.direct.overview`-এ। ⚠️ `{page}`-এর আগে।
 */
Route::middleware(['auth', 'can:pos.purchase'])->prefix('pos-counter')->group(function () {
    Route::get('/purchase', [DirectPurchaseController::class, 'counter'])->name('purchase');
    Route::post('/purchase/piece', [DirectPurchaseController::class, 'checkPiece'])
        ->middleware('throttle:240,1')->name('purchase.piece');
    // ⓘ সাপ্লায়ারের IMEI-তালিকা সরাসরি Excel (.xlsx) — কেবল পড়া, কিছু রাখা হয় না ([[SupplierPieceFile]])
    Route::post('/purchase/pieces-file', [DirectPurchaseController::class, 'piecesFromFile'])
        ->middleware('throttle:30,1')->name('purchase.pieces_file');
});

Route::middleware(['auth', 'can:pos.view'])->prefix('pos-counter')->group(function () {
    Route::get('/{page}', SoonController::class)->where('page', '[a-z0-9-]+')->name('soon');
});
