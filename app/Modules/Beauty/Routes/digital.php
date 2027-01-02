<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use App\Modules\Beauty\Http\Controllers\Digital\BookingPageController;
use App\Modules\Beauty\Http\Controllers\Digital\ClassPageController;
use App\Modules\Beauty\Http\Controllers\Digital\OffPeakController;
use App\Modules\Beauty\Http\Controllers\Digital\PayLinkSendController;
use App\Modules\Beauty\Http\Controllers\Digital\PayPageController;
use App\Modules\Beauty\Http\Controllers\Digital\PortalController;
use App\Modules\Beauty\Http\Controllers\Digital\PwaController;
use App\Modules\Beauty\Http\Controllers\Digital\RepliesController;
use App\Modules\Beauty\Http\Controllers\Digital\ShopController;
use App\Modules\Beauty\Http\Controllers\Digital\StaffAppController;
use App\Modules\Beauty\Http\Controllers\Digital\StaffCalendarController;
use App\Modules\Beauty\Http\Middleware\OpensTheBrandDoor;
use App\Modules\Beauty\Http\Middleware\RequiresTheProvedPhone;
use App\Modules\Beauty\TokenDoors\BeautyPayLinkDoor;
use App\Modules\Beauty\TokenDoors\BeautyPaymentTryDoor;
use App\Modules\Beauty\TokenDoors\BeautyStaffCalendarDoor;
use Illuminate\Support\Facades\Route;

/*
 * Beauty digital (Digital Commerce session, fe/beauty-digital) — a brand's public booking pages, widget and customer portal.
 * Every public route: the brand door ([[OpensTheBrandDoor]]) + a named throttle; the company comes from the brand.
 */
Route::group(['middleware' => [OpensTheBrandDoor::class, 'throttle:120,1,beauty.public.book'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/book/{brand}', [BookingPageController::class, 'brand'])->name('public.book');
    // D8 - the brand's app (PWA): manifest, icon, worker (scope /book/{brand}/), offline page, and the app's start page
    Route::get('/book/{brand}/app', [BookingPageController::class, 'brand'])->name('public.app');
    Route::get('/book/{brand}/manifest.webmanifest', [PwaController::class, 'manifest'])->name('public.pwa.manifest');
    Route::get('/book/{brand}/icon.svg', [PwaController::class, 'icon'])->name('public.pwa.icon');
    Route::get('/book/{brand}/sw.js', [PwaController::class, 'worker'])->name('public.pwa.worker');
    Route::get('/book/{brand}/offline', [PwaController::class, 'offline'])->name('public.pwa.offline');
    // D4 — the customer's own page (phone code sign-in); before /{branch} so "me" is never read as a branch
    Route::get('/book/{brand}/me/sign-in', [PortalController::class, 'signIn'])->name('public.me.sign_in');
    Route::post('/book/{brand}/me/sign-in', [PortalController::class, 'ask'])->middleware('throttle:5,1,beauty.public.me.ask')->name('public.me.ask');
    Route::post('/book/{brand}/me/sign-in/code', [PortalController::class, 'prove'])->middleware('throttle:10,1,beauty.public.me.prove')->name('public.me.prove');
    Route::middleware(RequiresTheProvedPhone::class)->group(function () {
        Route::get('/book/{brand}/me', [PortalController::class, 'home'])->name('public.me');
        Route::post('/book/{brand}/me/sign-out', [PortalController::class, 'signOut'])->name('public.me.sign_out');
        Route::post('/book/{brand}/me/bookings/{booking}/cancel', [PortalController::class, 'cancel'])->whereUuid('booking')
            ->middleware('throttle:10,1,beauty.public.me.cancel')->name('public.me.cancel');
        Route::get('/book/{brand}/me/bookings/{booking}/move', [PortalController::class, 'move'])->whereUuid('booking')->name('public.me.move');
        Route::post('/book/{brand}/me/bookings/{booking}/move', [PortalController::class, 'moveTo'])->whereUuid('booking')
            ->middleware('throttle:10,1,beauty.public.me.move_to')->name('public.me.move_to');
        // D5 - buy on the site (gift card; packages, memberships, wallet once the Prepaid engine issues them), paid by a pay link
        Route::get('/book/{brand}/me/shop', [ShopController::class, 'show'])->name('public.me.shop');
        Route::post('/book/{brand}/me/shop/gift-card', [ShopController::class, 'giftCard'])
            ->middleware('throttle:10,1,beauty.public.me.shop.gift_card')->name('public.me.shop.gift_card');
        Route::post('/book/{brand}/me/shop/buy', [ShopController::class, 'buy'])
            ->middleware('throttle:10,1,beauty.public.me.shop.buy')->name('public.me.shop.buy');
    });
    Route::get('/book/{brand}/{branch}', [BookingPageController::class, 'branch'])->name('public.book.branch');
    // D2 — free times (Core engine), hold + phone code, the booking in this browser
    Route::get('/book/{brand}/{branch}/times', [BookingPageController::class, 'times'])->name('public.book.times');
    Route::post('/book/{brand}/{branch}/hold', [BookingPageController::class, 'hold'])->middleware('throttle:20,1,beauty.public.hold')->name('public.book.hold');
    Route::get('/book/{brand}/{branch}/booking/{booking}', [BookingPageController::class, 'booking'])->name('public.book.booking');
    // plan row 10 online - a seat in a class (the seat only by ClassSeats::seat)
    Route::get('/book/{brand}/{branch}/class/{class}', [ClassPageController::class, 'show'])->name('public.class');
    Route::post('/book/{brand}/{branch}/class/{class}', [ClassPageController::class, 'ask'])->middleware('throttle:5,1,beauty.public.class.ask')->name('public.class.ask');
    Route::post('/book/{brand}/{branch}/class/{class}/code', [ClassPageController::class, 'prove'])->middleware('throttle:10,1,beauty.public.class.prove')->name('public.class.prove');
    Route::post('/book/{brand}/{branch}/booking/{booking}', [BookingPageController::class, 'prove'])->middleware('throttle:10,1,beauty.public.prove')->name('public.book.prove');
});

// D3 — a pay link (deposit or balance) behind the token door: the key is the link's random token (only its hash is kept), or
// our try's number for the result (TokenDoor: company open, branch on, Beauty on, licence; every refusal 404).
// /book-pay, not /pay: Commerce's order pay link owns /pay/{token}
Route::group(['middleware' => ['throttle:60,1,beauty.public.pay'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/book-pay/{token}', [PayPageController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(TokenDoor::for(BeautyPayLinkDoor::class))->name('public.pay');
    Route::post('/book-pay/{token}', [PayPageController::class, 'start'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(['throttle:10,1,beauty.public.pay.start', TokenDoor::for(BeautyPayLinkDoor::class)])->name('public.pay.start');
    Route::get('/book-pay/done/{tran}', [PayPageController::class, 'done'])->where('tran', 'B[0-9]{6}[A-Z0-9]{13,14}')
        ->middleware(TokenDoor::for(BeautyPaymentTryDoor::class))->name('public.pay.done');
});

// D3 — staff send a pay link to the booking's customer by SMS
Route::middleware(['auth', 'can:beauty.checkout'])->prefix('beauty')->group(function () {
    Route::post('/bookings/{appointment}/pay-link', PayLinkSendController::class)->whereNumber('appointment')->middleware('throttle:30,1,beauty.pay_link.send')->name('pay_link.send');
});

// plan row 18 - a professional's bookings in her own phone calendar: a read-only iCalendar feed behind the token door (only the
// token's hash is kept; no customer data in it), and her own page to make or remove the link (as on "My day")
Route::group(['middleware' => ['throttle:60,1,beauty.public.calendar'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/book-calendar/{token}.ics', [StaffCalendarController::class, 'feed'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(TokenDoor::for(BeautyStaffCalendarDoor::class))->name('public.calendar');
});
Route::middleware(['auth', 'can:beauty.commission.view_own'])->prefix('beauty/my-calendar')->name('my_calendar')->group(function () {
    Route::get('/', [StaffCalendarController::class, 'show']);
    Route::post('/link', [StaffCalendarController::class, 'issue'])->middleware('throttle:10,1,beauty.my_calendar.issue')->name('.issue');
    Route::post('/link/remove', [StaffCalendarController::class, 'revoke'])->middleware('throttle:10,1,beauty.my_calendar.revoke')->name('.revoke');
});

// plan row 36 - "My day" installs as the staff app (PWA): manifest, icon, worker and offline page under its own path,
// behind the same sign-in and permission as the page (the manifest link asks with credentials)
Route::middleware(['auth', 'can:beauty.commission.view_own', 'throttle:60,1,beauty.staff_app'])->prefix('beauty/my-day')->name('my_day.app.')->group(function () {
    Route::get('/manifest.webmanifest', [StaffAppController::class, 'manifest'])->name('manifest');
    Route::get('/icon.svg', [StaffAppController::class, 'icon'])->name('icon');
    Route::get('/sw.js', [StaffAppController::class, 'worker'])->name('worker');
    Route::get('/offline', [StaffAppController::class, 'offline'])->name('offline');
});

// plan row 51 - a branch's regular off-peak prices for online bookings (weekdays, hours, a percent)
Route::middleware(['auth', 'can:beauty.price.manage'])->prefix('beauty/off-peak')->name('off_peak')->group(function () {
    Route::get('/', [OffPeakController::class, 'edit']);
    Route::put('/{branch}', [OffPeakController::class, 'update'])->where('branch', '[0-9a-fA-F-]{36}')
        ->middleware('throttle:30,1,beauty.off_peak.update')->name('.update');
});

// plan rows 17/73 - the guests' "1" / "2" replies the desk must look at (and every reply, with what it did)
Route::middleware(['auth', 'can:beauty.appointment.view'])->prefix('beauty/replies')->name('replies.')->group(function () {
    Route::get('/', [RepliesController::class, 'index'])->name('index');
    Route::post('/{reply}/seen', [RepliesController::class, 'seen'])->whereNumber('reply')
        ->middleware(['can:beauty.appointment.update', 'throttle:60,1,beauty.replies.seen'])->name('seen');
});
