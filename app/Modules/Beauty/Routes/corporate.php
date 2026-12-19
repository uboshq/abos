<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\CorporateController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ কর্পোরেট বাকি (পরিকল্পনার সারি ৫৭) — `Routes/web.php` এটা `require` করে, উপসর্গ "beauty."।
 * ⛔ সব পাতা `beauty.corporate.manage`-এর পেছনে; বিল প্রতিষ্ঠানের নামে পাঠানো ডেস্কের বিলের পথেই (beauty.checkout)।
 */
Route::middleware(['auth', 'can:beauty.view', 'can:beauty.corporate.manage'])->prefix('beauty/corporate')->name('corporate.')->group(function () {
    Route::get('/', [CorporateController::class, 'index'])->name('index');
    Route::post('/', [CorporateController::class, 'store'])->middleware('throttle:30,1,beauty.corporate.open')->name('store');
    Route::get('/{account:public_id}', [CorporateController::class, 'show'])->name('show');
    Route::post('/{account:public_id}', [CorporateController::class, 'update'])->middleware('throttle:30,1,beauty.corporate.update')->name('update');
    Route::post('/{account:public_id}/members', [CorporateController::class, 'addMember'])->middleware('throttle:60,1,beauty.corporate.member')->name('member.add');
    Route::post('/{account:public_id}/members/{member:public_id}/remove', [CorporateController::class, 'removeMember'])->withoutScopedBindings()->middleware('throttle:60,1,beauty.corporate.member_remove')->name('member.remove');
});
