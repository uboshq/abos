<?php

declare(strict_types=1);

use App\Modules\Restaurant\Http\Controllers\AnalyticsController;
use App\Modules\Restaurant\Http\Controllers\EquipmentController;
use App\Modules\Restaurant\Http\Controllers\GuestController;
use App\Modules\Restaurant\Http\Controllers\HygieneController;
use App\Modules\Restaurant\Http\Controllers\KitchenBoardController;
use App\Modules\Restaurant\Http\Controllers\OnlineChannelController;
use App\Modules\Restaurant\Http\Controllers\RestaurantSettingsController;
use App\Modules\Restaurant\Http\Controllers\ProductionController;
use App\Modules\Restaurant\Http\Controllers\RecipeController;
use App\Modules\Restaurant\Http\Controllers\RestaurantReportController;
use Illuminate\Support\Facades\Route;

/*
 * রেস্টুরেন্ট মডিউলের রুট — ModuleServiceProvider নিজে নিবন্ধন করে
 * (সেকশন ১৯.৩)। নামের উপসর্গ "restaurant." আপনাআপনি বসে।
 *
 * ── আজ কেবল রান্নাঘর ─────────────────────────────────────────────────
 * বাকি উনিশটা পর্দা `module.php`-তে `planned => true` হিসেবে ঘোষিত,
 * তাই তাদের কোনো রুট নেই — আর সেটাই ঠিক। রুট বানিয়ে রেখে দিলে
 * `EveryRouteIsGuardedTest`-কে উনিশটা ফাঁকা দরজার জন্য ছাড় লিখতে হত,
 * আর একদিন কেউ ওই ছাড়গুলো দেখে ভাবতেন পর্দাগুলো আছে।
 */
Route::middleware('auth')->prefix('restaurant')->group(function () {

    /*
     * রান্নাঘরের বোর্ড ও টিকিট — মজুদ থেকে এখানে আনা, কোড অপরিবর্তিত।
     *
     * `advance` একটাই ঠিকানা, গন্তব্যটা অনুরোধে আসে: চারটা অবস্থার
     * জন্য চারটা রুট বানালে ধাপের নিয়মটা রুটের তালিকায় ছড়িয়ে যেত,
     * আর ওটা এক জায়গায় থাকা দরকার।
     */
    Route::prefix('kitchen')->name('kitchen.')->group(function () {
        Route::get('/', [KitchenBoardController::class, 'index'])->name('index');
        Route::get('/refresh', [KitchenBoardController::class, 'refresh'])->name('refresh');

        Route::get('/tickets', [KitchenBoardController::class, 'tickets'])->name('tickets');
        Route::get('/tickets/feed', [KitchenBoardController::class, 'ticketFeed'])->name('feed');

        Route::post('/tickets/{ticket}/advance', [KitchenBoardController::class, 'advance'])
            ->whereNumber('ticket')->name('advance');
    });

    /*
     * রেসিপি — কোন খাবার কী দিয়ে তৈরি। মজুদ থেকে এখানে আনা,
     * ১৫ সেপ্টেম্বর ২০২৬, মালিকের সিদ্ধান্তে।
     *
     * ⭐ রান্নার ঠিক আগে, আর ক্রমটা ইচ্ছাকৃত: রেসিপি একটা **নিয়ম**
     * (বছরে দুইবার বদলায়), রান্না একটা **ঘটনা** (রোজ সকালে ঘটে)।
     * নিয়ম আগে, ঘটনা পরে।
     *
     * `whereNumber` — নাহলে `/recipes/create`-কে একটা id ভেবে
     * বাইন্ডিং ৪০৪ দিত।
     */
    Route::prefix('recipes')->name('recipe.')->group(function () {
        Route::get('/', [RecipeController::class, 'index'])->name('index');
        Route::get('/create', [RecipeController::class, 'create'])->name('create');
        Route::post('/', [RecipeController::class, 'store'])->name('store');
        Route::get('/{recipe}/edit', [RecipeController::class, 'edit'])
            ->whereNumber('recipe')->name('edit');
        Route::put('/{recipe}', [RecipeController::class, 'update'])
            ->whereNumber('recipe')->name('update');
        Route::delete('/{recipe}', [RecipeController::class, 'destroy'])
            ->whereNumber('recipe')->name('destroy');
        Route::post('/{recipe}/activate', [RecipeController::class, 'activate'])
            ->whereNumber('recipe')->name('activate');
    });

    /*
     * রান্না — হাঁড়ির উৎপাদন। মজুদ থেকে এখানে আনা, ১৫ সেপ্টেম্বর ২০২৬।
     *
     * `confirm` আলাদা একটা POST, কারণ ওটাই আসল ঘটনা: খসড়া লেখা নিরীহ,
     * নিশ্চিত করা মানে গুদাম থেকে মাল বেরিয়ে যাওয়া।
     *
     * ⚠️ URL-এর অংশটা `cookings`-ই রাখা হলো, মজুদে যা ছিল হুবহু তাই —
     * কেবল উপসর্গ বদলেছে (`/inventory/cookings` → `/restaurant/cookings`)।
     * ⓘ পুরনো বুকমার্ক তবু ভাঙবে, আর সেটা এড়ানোর উপায় নেই: রুটের নাম
     * ও ঠিকানা দুইটাই মডিউল থেকে আসে।
     */
    Route::prefix('cookings')->name('production.')->group(function () {
        Route::get('/', [ProductionController::class, 'index'])->name('index');
        Route::get('/create', [ProductionController::class, 'create'])->name('create');
        Route::post('/', [ProductionController::class, 'store'])->name('store');
        Route::get('/{production}', [ProductionController::class, 'show'])
            ->whereNumber('production')->name('show');
        Route::post('/{production}/confirm', [ProductionController::class, 'confirm'])
            ->whereNumber('production')->name('confirm');
        Route::delete('/{production}', [ProductionController::class, 'destroy'])
            ->whereNumber('production')->name('destroy');
    });

    /*
     * খাদ্য-খরচের রিপোর্ট — এটাও মালিকের দাগানো, একই দিনে।
     *
     * ⓘ ঠিকানাটা প্রতিটা মডিউলের নিজের (`/reports/{slug}`), তাই রিপোর্টটা
     * সরানো মানে রেস্তোরাঁর নিজের একটা রিপোর্ট-দরজা লাগে।
     */
    Route::get('/reports/{slug}', [RestaurantReportController::class, 'show'])->name('report.show');

    /*
     * ⭐ "শীঘ্রই" থেকে আসল (মালিক, ১৭ ডিসেম্বর ২০২৬) — যন্ত্রপাতি, স্বাস্থ্যবিধি, অতিথি, অনলাইন চ্যানেল, বিশ্লেষণ, সেটিংস।
     * ⓘ কম্বো আর লয়্যালটি নিজের রুট পায়নি — মেনু POS-এর বান্ডেল আর প্রোমোশনের পয়েন্টে যায় (এক ইঞ্জিন)।
     */
    Route::prefix('equipment')->name('equipment.')->group(function () {
        Route::get('/', [EquipmentController::class, 'index'])->name('index');
        Route::get('/create', [EquipmentController::class, 'create'])->name('create');
        Route::post('/', [EquipmentController::class, 'store'])->name('store');
        Route::get('/{equipment}/edit', [EquipmentController::class, 'edit'])->whereNumber('equipment')->name('edit');
        Route::put('/{equipment}', [EquipmentController::class, 'update'])->whereNumber('equipment')->name('update');
        Route::post('/{equipment}/serviced', [EquipmentController::class, 'serviced'])->whereNumber('equipment')->name('serviced');
    });

    Route::get('/hygiene', [HygieneController::class, 'index'])->name('hygiene.index');
    Route::post('/hygiene', [HygieneController::class, 'store'])->name('hygiene.store');

    Route::prefix('guests')->name('guest.')->group(function () {
        Route::get('/', [GuestController::class, 'index'])->name('index');
        Route::get('/create', [GuestController::class, 'create'])->name('create');
        Route::post('/', [GuestController::class, 'store'])->name('store');
        Route::get('/{guest}/edit', [GuestController::class, 'edit'])->whereNumber('guest')->name('edit');
        Route::put('/{guest}', [GuestController::class, 'update'])->whereNumber('guest')->name('update');
    });

    Route::prefix('online')->name('online.')->group(function () {
        Route::get('/', [OnlineChannelController::class, 'index'])->name('index');
        Route::get('/create', [OnlineChannelController::class, 'create'])->name('create');
        Route::post('/', [OnlineChannelController::class, 'store'])->name('store');
        Route::get('/{channel}/edit', [OnlineChannelController::class, 'edit'])->whereNumber('channel')->name('edit');
        Route::put('/{channel}', [OnlineChannelController::class, 'update'])->whereNumber('channel')->name('update');
    });

    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');

    Route::get('/settings', [RestaurantSettingsController::class, 'edit'])->name('settings');
    Route::put('/settings', [RestaurantSettingsController::class, 'update'])->name('settings.update');

    // ⭐ টেবিল ও মেঝে, মেনু কার্ড — "শীঘ্রই" থেকে আসল পর্দা (মালিক, ১৭ ডিসেম্বর ২০২৬)
    Route::prefix('tables')->name('table.')->group(function () {
        Route::get('/', [\App\Modules\Restaurant\Http\Controllers\TableController::class, 'index'])->name('index');
        Route::get('/create', [\App\Modules\Restaurant\Http\Controllers\TableController::class, 'create'])->name('create');
        Route::post('/', [\App\Modules\Restaurant\Http\Controllers\TableController::class, 'store'])->name('store');
        Route::get('/{table}/edit', [\App\Modules\Restaurant\Http\Controllers\TableController::class, 'edit'])->whereNumber('table')->name('edit');
        Route::post('/{table}/active', [\App\Modules\Restaurant\Http\Controllers\TableController::class, 'toggle'])->whereNumber('table')->name('toggle');
        Route::put('/{table}', [\App\Modules\Restaurant\Http\Controllers\TableController::class, 'update'])->whereNumber('table')->name('update');
        Route::post('/{table}/cleaned', [\App\Modules\Restaurant\Http\Controllers\TableController::class, 'cleaned'])->whereNumber('table')->name('cleaned');
    });

    Route::prefix('menu-cards')->name('card.')->group(function () {
        Route::get('/', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'index'])->name('index');
        Route::get('/create', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'create'])->name('create');
        Route::post('/', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'store'])->name('store');
        Route::get('/{card}/edit', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'edit'])->whereNumber('card')->name('edit');
        Route::post('/{card}/active', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'toggle'])->whereNumber('card')->name('toggle');
        Route::get('/{card}', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'show'])->whereNumber('card')->name('show');
        Route::put('/{card}', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'update'])->whereNumber('card')->name('update');
        Route::post('/{card}/items', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'addItem'])->whereNumber('card')->name('item.add');
        Route::get('/items/{item}/edit', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'editItem'])->whereNumber('item')->name('item.edit');
        Route::put('/items/{item}', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'updateItem'])->whereNumber('item')->name('item.update');
        Route::delete('/items/{item}', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'removeItem'])->whereNumber('item')->name('item.remove');
        Route::post('/items/{item}/availability', [\App\Modules\Restaurant\Http\Controllers\MenuCardController::class, 'availability'])->whereNumber('item')->name('item.availability');
    });

    // ⭐ অর্ডার আর সার্ভিস (মালিক, ১৭ ডিসেম্বর ২০২৬; [[RestaurantOrders]])
    Route::prefix('orders')->name('order.')->group(function () {
        Route::get('/', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'index'])->name('index');
        Route::post('/', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'store'])->name('store');
        Route::get('/{order}', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'show'])->whereNumber('order')->name('show');
        Route::post('/{order}/lines', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'addLine'])->whereNumber('order')->name('line.add');
        Route::post('/lines/{line}/void', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'voidLine'])->whereNumber('line')->name('line.void');
        Route::post('/{order}/fire', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'fire'])->whereNumber('order')->name('fire');
        Route::post('/{order}/move', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'move'])->whereNumber('order')->name('move');
        Route::post('/{order}/bill', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'bill'])->whereNumber('order')->name('bill');
        Route::post('/{order}/split', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'split'])->whereNumber('order')->name('split');
        Route::post('/{order}/tip', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'tip'])->whereNumber('order')->name('tip');
        Route::post('/{order}/cancel', [\App\Modules\Restaurant\Http\Controllers\OrderController::class, 'cancel'])->whereNumber('order')->name('cancel');
    });

    Route::get('/service', [\App\Modules\Restaurant\Http\Controllers\ServiceController::class, 'index'])->name('service.index');
    Route::post('/service/tickets/{ticket}/served', [\App\Modules\Restaurant\Http\Controllers\ServiceController::class, 'served'])->whereNumber('ticket')->name('service.served');

    // ⭐ ডেলিভারি ও নিয়ে যাওয়া, বুকিং (মালিক, ১৭ ডিসেম্বর ২০২৬)
    Route::get('/delivery', [\App\Modules\Restaurant\Http\Controllers\DeliveryController::class, 'index'])->name('delivery.index');
    Route::post('/delivery/{order}/next', [\App\Modules\Restaurant\Http\Controllers\DeliveryController::class, 'advance'])->whereNumber('order')->name('delivery.advance');

    Route::prefix('reservations')->name('reservation.')->group(function () {
        Route::get('/', [\App\Modules\Restaurant\Http\Controllers\ReservationController::class, 'index'])->name('index');
        Route::post('/', [\App\Modules\Restaurant\Http\Controllers\ReservationController::class, 'store'])->name('store');
        Route::post('/{booking}/table', [\App\Modules\Restaurant\Http\Controllers\ReservationController::class, 'assign'])->whereNumber('booking')->name('assign');
        Route::post('/{booking}/seat', [\App\Modules\Restaurant\Http\Controllers\ReservationController::class, 'seat'])->whereNumber('booking')->name('seat');
        Route::post('/{booking}/close', [\App\Modules\Restaurant\Http\Controllers\ReservationController::class, 'close'])->whereNumber('booking')->name('close');
    });

    // ⭐ পেমেন্ট (কেবল পড়া) আর অপচয় (মালিক, ১৭ ডিসেম্বর ২০২৬)
    Route::get('/payments', [\App\Modules\Restaurant\Http\Controllers\PaymentController::class, 'index'])->name('payment.index');
    Route::get('/wastage', [\App\Modules\Restaurant\Http\Controllers\WastageController::class, 'index'])->name('wastage.index');
    Route::get('/counter', [\App\Modules\Restaurant\Http\Controllers\CounterController::class, 'index'])->name('counter');
    Route::get('/market-list', [\App\Modules\Restaurant\Http\Controllers\MarketListController::class, 'index'])->name('market.index');
    Route::post('/wastage', [\App\Modules\Restaurant\Http\Controllers\WastageController::class, 'store'])->name('wastage.store');
});
