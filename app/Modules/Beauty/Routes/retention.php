<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use App\Modules\Beauty\Http\Controllers\RenewalController;
use App\Modules\Beauty\Http\Controllers\Retention\OfferController;
use App\Modules\Beauty\Http\Controllers\Retention\RetentionController;
use App\Modules\Beauty\Http\Controllers\Retention\ReviewPageController;
use App\Modules\Beauty\TokenDoors\BeautyReviewDoor;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি B4 — গ্রাহক ধরে রাখা; `Routes/web.php` এটা `require` করে, উপসর্গ "beauty."।
 * ⓘ লগইন ছাড়া কেবল মতামতের লিংক — টোকেন-দরজার পেছনে (কোম্পানি চালু, শাখা, বিউটি চালু, লাইসেন্স; সব না-উত্তর ৪০৪), নামওয়ালা throttle।
 */
Route::middleware(['auth', 'can:beauty.view'])->prefix('beauty')->group(function () {
    Route::get('/reviews', [RetentionController::class, 'reviews'])->middleware('can:beauty.review.view')->name('review.index');
    Route::get('/lapsed', [RetentionController::class, 'lapsed'])->middleware('can:beauty.retention.manage')->name('lapsed.index');
    Route::post('/lapsed/call', [RetentionController::class, 'call'])->middleware(['can:beauty.retention.manage', 'throttle:6,1,beauty.lapsed.call'])->name('lapsed.call');
    // ⭐ অফার — জন্মদিন/বিবাহবার্ষিকী আর ফেরানো: ফলের পর্দা, আর হারানো তালিকা থেকে বাছা গ্রাহকদের অফার
    Route::get('/offers', [OfferController::class, 'index'])->middleware('can:beauty.offer.manage')->name('offer.index');
    // ⭐ সদস্যপদের নবায়ন — ডেস্কের তালিকা আর একজনকে এখনই পে-লিংক
    Route::get('/renewals', [RenewalController::class, 'index'])->middleware('can:beauty.membership.renewals')->name('renewal.index');
    Route::post('/renewals/{membership:public_id}/ask', [RenewalController::class, 'ask'])->middleware(['can:beauty.membership.renewals', 'throttle:30,1,beauty.renewal.ask'])->name('renewal.ask');
    Route::post('/lapsed/winback', [OfferController::class, 'winback'])->middleware(['can:beauty.offer.manage', 'throttle:6,1,beauty.lapsed.winback'])->name('offer.winback');
});

Route::group(['middleware' => ['throttle:30,1,beauty.public.review'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/review/{token}', [ReviewPageController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(TokenDoor::for(BeautyReviewDoor::class))->name('public.review');
    Route::post('/review/{token}', [ReviewPageController::class, 'answer'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(['throttle:5,1,beauty.public.review.answer', TokenDoor::for(BeautyReviewDoor::class)])->name('public.review.answer');
});
