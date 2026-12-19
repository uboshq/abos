<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Modules\Beauty\Http\Controllers\CheckoutController;
use App\Modules\Beauty\Http\Controllers\ConsentController;
use App\Modules\Beauty\Http\Controllers\ConsentFillController;
use App\Modules\Beauty\Http\Controllers\FrontDeskController;
use App\Modules\Beauty\Http\Controllers\GroupBookingController;
use App\Modules\Beauty\Http\Controllers\KioskController;
use App\Modules\Beauty\Http\Controllers\MyDayController;
use App\Modules\Beauty\Http\Controllers\QueueController;
use App\Modules\Beauty\Http\Controllers\QuoteController;
use App\Modules\Beauty\Http\Controllers\ReceiptController;
use App\Modules\Beauty\Http\Controllers\VisitRecordController;
use App\Modules\Beauty\Http\Controllers\QueueScreenController;
use App\Modules\Beauty\Http\Controllers\WaitlistController;
use App\Http\Middleware\TokenDoor;
use App\Modules\Beauty\TokenDoors\BeautyConsentLinkDoor;
use App\Modules\Beauty\TokenDoors\BeautyKioskDoor;
use App\Modules\Beauty\TokenDoors\BeautyQueueScreenDoor;
use App\Modules\Beauty\TokenDoors\BeautyQueueTicketDoor;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি — সামনের ডেস্ক (abos-64-এর ভাগ; B0 নকশা 5)। ⓘ CO-র `Routes/web.php` এটা `require` করে —
 * ModuleServiceProvider কেবল web.php পড়ে, তাই নামের উপসর্গ "beauty." সেখান থেকেই বসে।
 */
Route::middleware(['auth', 'can:beauty.queue.manage'])->prefix('beauty/queue')->name('queue.')->group(function () {
    Route::get('/', [QueueController::class, 'index'])->name('index');
    Route::post('/', [QueueController::class, 'store'])->middleware('throttle:60,1,beauty-queue-issue')->name('store');
    Route::get('/screen/{what?}', [QueueController::class, 'screen'])->whereIn('what', ['tv', 'join'])->name('screen');
    Route::post('/{ticket:public_id}/call', [QueueController::class, 'call'])->whereUuid('ticket')->name('call');
    Route::post('/{ticket:public_id}/serve', [QueueController::class, 'serve'])->whereUuid('ticket')->name('serve');
    Route::post('/{ticket:public_id}/finish', [QueueController::class, 'finish'])->whereUuid('ticket')->name('finish');
    Route::post('/{ticket:public_id}/leave', [QueueController::class, 'leave'])->whereUuid('ticket')->name('leave');
});

// ⭐ সেবা শেষে বিল (নমুনা ট্যাব 5) — কাউন্টারে ধরে রাখা বিল + টিপ
Route::middleware(['auth', 'can:beauty.checkout'])->prefix('beauty/checkout')->name('checkout.')->group(function () {
    Route::get('/queue/{ticket:public_id}', [CheckoutController::class, 'create'])->whereUuid('ticket')->name('create');
    Route::post('/queue/{ticket:public_id}', [CheckoutController::class, 'store'])->whereUuid('ticket')->middleware('throttle:30,1,beauty-checkout')->name('store');
    Route::get('/booking/{appointment:public_id}', [CheckoutController::class, 'createBooking'])->whereUuid('appointment')->name('booking');
    Route::get('/receipt/{invoice}', [ReceiptController::class, 'show'])->whereNumber('invoice')->name('receipt');
    // ⭐ নিশ্চিত বিলে আটকে থাকা প্যাকেজ কাটা / টিপের ভাউচার — আবার চালাও
    Route::post('/settle/{invoice}', [CheckoutController::class, 'settleAgain'])->whereNumber('invoice')->middleware('throttle:20,1,beauty-settle-again')->name('settle');
    // ⭐ দুই কর্মী এক সেবায় — কার কত ভাগ (কমিশন এখান থেকে পড়ে)
    // ⛔ withoutScopedBindings: দুটো public_id চাবি পেলে Laravel সারিটা Appointment::lines() দিয়ে খুঁজত — সে সম্পর্ক নেই (500); মিল কন্ট্রোলার নিজে দেখে
    Route::post('/booking/{appointment:public_id}/line/{line:public_id}/shares', [CheckoutController::class, 'saveShares'])->whereUuid('appointment')->whereUuid('line')->withoutScopedBindings()->middleware('throttle:30,1,beauty-checkout-shares')->name('booking.shares');
    Route::post('/booking/{appointment:public_id}', [CheckoutController::class, 'storeBooking'])->whereUuid('appointment')->middleware('throttle:30,1,beauty-checkout-booking')->name('booking.store');
});

// ⭐ রিসেপশনের আজকের দিন — চেক-ইন, সেবা শুরু, আসেননি/বাতিল, দিনের তালিকা ছাপা (অবস্থা কেবল BookingFlow দিয়ে)
Route::middleware(['auth', 'can:beauty.appointment.update'])->prefix('beauty/today')->group(function () {
    Route::get('/', [FrontDeskController::class, 'today'])->name('today');
    Route::get('/print', [FrontDeskController::class, 'print'])->name('today.print');
    Route::post('/{appointment}/late', [FrontDeskController::class, 'late'])->whereNumber('appointment')->middleware('throttle:20,1,beauty-today-late')->name('today.late');
    Route::post('/{appointment}/move', [FrontDeskController::class, 'move'])->whereNumber('appointment')->middleware('throttle:60,1,beauty-today-move')->name('today.move');
});

// ⭐ সম্মতি ফর্ম (নমুনা ট্যাব 8) — পাঠানো লাইনের ডেস্ক থেকে; ছাঁচ বদল আর গোপন উত্তর দেখা নিজের চাবিতে (কন্ট্রোলারে)
Route::middleware(['auth', 'can:beauty.queue.manage'])->prefix('beauty/consent')->name('consent.')->group(function () {
    Route::get('/', [ConsentController::class, 'index'])->name('index');
    Route::post('/forms', [ConsentController::class, 'saveForm'])->name('form.save');
    Route::post('/send', [ConsentController::class, 'send'])->middleware('throttle:30,1,beauty-consent-send')->name('send');
    Route::get('/{consent}', [ConsentController::class, 'show'])->whereNumber('consent')->name('show');
});

// ⭐ কর্মীর ফোন "আমার দিন" — নিজের বুকিং আর টিপ; কর্মী কে তা bw_professionals.user_id থেকে
Route::middleware(['auth', 'can:beauty.commission.view_own'])->prefix('beauty/my-day')->name('my_day')->group(function () {
    Route::get('/', [MyDayController::class, 'show']);
    Route::post('/{appointment}/start', [MyDayController::class, 'start'])->whereNumber('appointment')->middleware('throttle:30,1,beauty-my-day')->name('.start');
    Route::post('/{appointment}/finish', [MyDayController::class, 'finish'])->whereNumber('appointment')->middleware('throttle:30,1,beauty-my-day-finish')->name('.finish');
});

// ⭐ গ্রাহকের ফোনে পূরণ — লগইন ছাড়া, চাবির লিংক
Route::group(['prefix' => 'salon/consent', 'as' => 'consent.', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/{company}/{token}', [ConsentFillController::class, 'show'])->middleware(['throttle:30,1,beauty-public-consent-view', TokenDoor::for(BeautyConsentLinkDoor::class)])->name('fill');
    Route::post('/{company}/{token}', [ConsentFillController::class, 'store'])->middleware(['throttle:10,1,beauty-public-consent', TokenDoor::for(BeautyConsentLinkDoor::class)])->name('fill.store');
});

// ⭐ লগইন ছাড়া — টিভি, দরজার QR, নিজের টোকেন। ⛔ throttle-এ নিজের নাম (খালি throttle:N,M সব রুটে এক গুনতি)
Route::group(['prefix' => 'salon/queue', 'as' => 'queue.', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/{company}/{branch}/{token}', [QueueScreenController::class, 'tv'])->whereNumber('branch')->middleware(['throttle:20,1,beauty-public-tv', TokenDoor::for(BeautyQueueScreenDoor::class)])->name('tv');
    Route::get('/{company}/{branch}/{token}/join', [QueueScreenController::class, 'joinForm'])->whereNumber('branch')->middleware(['throttle:30,1,beauty-public-join-view', TokenDoor::for(BeautyQueueScreenDoor::class)])->name('join');
    Route::post('/{company}/{branch}/{token}/join', [QueueScreenController::class, 'join'])->whereNumber('branch')->middleware(['throttle:5,1,beauty-public-join', TokenDoor::for(BeautyQueueScreenDoor::class)])->name('join.store');
    Route::get('/{company}/mine/{ticket}', [QueueScreenController::class, 'mine'])->middleware(['throttle:30,1,beauty-public-mine', TokenDoor::for(BeautyQueueTicketDoor::class)])->name('mine');
});

// ⭐ B2 — অপেক্ষার তালিকা (abos-64): যোগ, এক ক্লিকে বুকিং, বাদ; ঠিকানায় public_id
Route::middleware(['auth', 'can:beauty.appointment.create'])->prefix('beauty/waitlist')->name('waitlist.')->group(function () {
    Route::get('/', [WaitlistController::class, 'index'])->name('index');
    Route::post('/', [WaitlistController::class, 'store'])->middleware('throttle:60,1,beauty-waitlist-add')->name('store');
    Route::post('/{entry:public_id}/book', [WaitlistController::class, 'book'])->middleware('throttle:60,1,beauty-waitlist-book')->name('book');
    Route::post('/{entry:public_id}/cancel', [WaitlistController::class, 'cancel'])->name('cancel');
});

// ⭐ দলের বুকিং — বিয়ে/অনুষ্ঠান (abos-64): কয়েকজন অতিথি এক বুকিংয়ে, একসাথে বা পরপর; বুক কেবল BookingEngine দিয়ে
Route::middleware(['auth', 'can:beauty.appointment.create'])->prefix('beauty/group')->name('group.')->group(function () {
    Route::get('/', [GroupBookingController::class, 'index'])->name('index');
    Route::post('/', [GroupBookingController::class, 'store'])->middleware('throttle:30,1,beauty-group-book')->name('store');
});

// ⭐ ব্রাইডাল কোটেশন আর কিস্তির সূচি (abos-64, সারি 52): বুকিং থেকে দামের কাগজ, রাজি হলে কিস্তি ধরে পে-লিংক
Route::middleware(['auth', 'can:beauty.quote.manage'])->prefix('beauty')->name('quote.')->group(function () {
    Route::get('/bookings/{appointment:public_id}/quote', [QuoteController::class, 'create'])->name('create');
    Route::post('/bookings/{appointment:public_id}/quote', [QuoteController::class, 'store'])->middleware('throttle:30,1,beauty-quote-make')->name('store');
    Route::get('/quotes/{quote:public_id}', [QuoteController::class, 'show'])->name('show');
    Route::get('/quotes/{quote:public_id}/paper', [QuoteController::class, 'paper'])->name('paper');
    Route::post('/quotes/{quote:public_id}/accept', [QuoteController::class, 'accept'])->name('accept');
    Route::post('/quotes/{quote:public_id}/installments/{seq}/send', [QuoteController::class, 'send'])->whereNumber('seq')
        ->middleware('throttle:30,1,beauty-quote-link')->name('send');
    Route::post('/quotes/{quote:public_id}/installments/{seq}/desk', [QuoteController::class, 'desk'])->whereNumber('seq')
        ->middleware('throttle:30,1,beauty-quote-desk')->name('desk');
});

// ⭐ শাখার ট্যাবলেটে নিজে চেক-ইন (abos-64): ডেস্ক নতুন চাবি দেয়; ট্যাবলেটের পাতা টোকেন-দরজার পেছনে (শাখার চাবি, রাখা কেবল sha256;
//   কোম্পানি চালু, শাখা চালু, বিউটি চালু, লাইসেন্স — সব না-উত্তর 404)
Route::middleware(['auth', 'can:beauty.queue.manage'])->post('/beauty/kiosk/key', [KioskController::class, 'key'])
    ->middleware('throttle:10,1,beauty-kiosk-key')->name('kiosk.key');
Route::group(['prefix' => 'salon/kiosk', 'as' => 'kiosk.', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/{token}', [KioskController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(['throttle:60,1,beauty-public-kiosk-view', TokenDoor::for(BeautyKioskDoor::class)])->name('show');
    Route::post('/{token}', [KioskController::class, 'checkIn'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(['throttle:20,1,beauty-public-kiosk', TokenDoor::for(BeautyKioskDoor::class)])->name('check_in');
    // ⓘ ধাপ 2 — তালিকা থেকে "হ্যাঁ, আমি", বা ওয়াক-ইন টোকেন; ফোন আর বুকিং সেশনে (পাতায় নয়)
    Route::post('/{token}/pick', [KioskController::class, 'pick'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(['throttle:20,1,beauty-public-kiosk-pick', TokenDoor::for(BeautyKioskDoor::class)])->name('pick');
    Route::post('/{token}/walk-in', [KioskController::class, 'walkIn'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(['throttle:10,1,beauty-public-kiosk-walk-in', TokenDoor::for(BeautyKioskDoor::class)])->name('walk_in');
});

// ⭐ সেবার পরের নোট আর আগে/পরের ছবি (abos-64, B3): লেখা — রিসেপশন বা লাইনের নিজের কর্মী (নিয়ন্ত্রকে); ছবি private disk থেকে
Route::middleware(['auth', 'can:beauty.appointment.view'])->prefix('beauty/visit')->name('visit.')->group(function () {
    Route::post('/{line:public_id}/note', [VisitRecordController::class, 'note'])->middleware('throttle:60,1,beauty-visit-note')->name('note');
    Route::post('/{line:public_id}/photo', [VisitRecordController::class, 'photo'])->middleware('throttle:30,1,beauty-visit-photo')->name('photo');
    Route::post('/{line:public_id}/chart', [VisitRecordController::class, 'chart'])->middleware('throttle:30,1,beauty-visit-chart')->name('chart');
    Route::get('/photo/{attachment:public_id}', [VisitRecordController::class, 'show'])->whereUuid('attachment')->name('photo.show');
});

/*
 * ⭐ বিউটি — স্পা-দিনের যাত্রাপথ (§13-94): অতিথির "আজকের পথ" আর ডেস্কের "এখন কোথায়" — কেবল পড়া।
 */
Route::middleware(['auth', 'can:beauty.view'])->prefix('beauty')->group(function () {
    Route::get('/journey', [\App\Modules\Beauty\Http\Controllers\JourneyController::class, 'desk'])->name('journey.desk');
    Route::get('/journey/{appointment:public_id}', [\App\Modules\Beauty\Http\Controllers\JourneyController::class, 'show'])->name('journey.show');
});
