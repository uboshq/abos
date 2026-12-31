<?php

declare(strict_types=1);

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
    // ⭐ পাতা খোলার পরে নতুন/বদলানো পণ্য — অন্য ট্যাবে বানানো পণ্য রিফ্রেশ ছাড়া খোঁজায় (মালিক, ২১ ডিসেম্বর ২০২৬)
    Route::get('/purchase/fresh', [DirectPurchaseController::class, 'counterFresh'])
        ->middleware('throttle:60,1,pos-purchase-fresh')->name('purchase.fresh');
    // ⓘ কেবল পড়া (একটা IMEI/সিরিয়াল খালি কি না) — তাই GET; POST-এ ছিল আর শাখার-ছাপের ছাড় লাগত (ছাড় কমানো, CO ২০ ডিসেম্বর ২০২৬)
    Route::get('/purchase/piece', [DirectPurchaseController::class, 'checkPiece'])
        ->middleware('throttle:240,1,pos-purchase-piece')->name('purchase.piece');
    // ⓘ সাপ্লায়ারের IMEI-তালিকা সরাসরি Excel (.xlsx) — কেবল পড়া, কিছু রাখা হয় না ([[SupplierPieceFile]])
    Route::post('/purchase/pieces-file', [DirectPurchaseController::class, 'piecesFromFile'])
        ->middleware('throttle:30,1,pos-purchase-pieces-file')->name('purchase.pieces_file');
});

// ⭐ বিলে বেচা গিফট কার্ডের স্লিপ — কাউন্টারের ক্যাশিয়ারের (sales.pos), রিটেইল ম্যানেজমেন্টের চাবি ছাড়াই ([[GiftCardController::billSlip()]])
Route::middleware(['auth', 'can:sales.pos', 'throttle:30,1,pos-gift-slip'])->prefix('pos-counter')->group(function () {
    Route::get('/gift-cards/bill/{invoice}', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'billSlip'])
        ->where('invoice', '[0-9a-fA-F-]{36}')->name('gift_cards.bill_slip');
});

/*
 * ⭐ কার্ড ও বিকাশের টাকা মেলানো — কাউন্টারের কার্ড/MFS রসিদ clearing থেকে ব্যাংকে (CO, ২১ ডিসেম্বর ২০২৬; [[CardSettleController]])।
 * ⓘ নিজের চাবি `pos.card_settle` — কমার্সের চাবি বা মডিউল লাগে না। ⚠️ `{page}`-এর আগে।
 */
Route::middleware(['auth', 'can:pos.card_settle'])->prefix('pos-counter')->group(function () {
    Route::get('/card-settlement', [\App\Modules\Pos\Http\Controllers\CardSettleController::class, 'index'])->name('card_settle');
    Route::post('/card-settlement/compare', [\App\Modules\Pos\Http\Controllers\CardSettleController::class, 'compare'])
        ->middleware('throttle:30,1,pos-card-settle-compare')->name('card_settle.compare');
    Route::post('/card-settlement', [\App\Modules\Pos\Http\Controllers\CardSettleController::class, 'submit'])
        ->middleware('throttle:30,1,pos-card-settle-submit')->name('card_settle.submit');
});

Route::middleware(['auth', 'can:pos.view'])->prefix('pos-counter')->group(function () {
    // ⭐ রিটেইল ড্যাশবোর্ড — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২); ⓘ `{page}`-এর আগে, নাহলে "শীঘ্রই" পাতা ধরে নিত
    Route::get('/dashboard', \App\Modules\Pos\Http\Controllers\RetailDashboardController::class)->name('dashboard');
    Route::get('/reports', \App\Modules\Pos\Http\Controllers\RetailReportsController::class)->name('reports');
    // ⭐ রিটেইল সেটিং — প্রিন্টার, রসিদ, ড্রয়ার, ওজনের মেশিন (নমুনা ২, পর্দা ৬); চাবি pos.settings.manage কন্ট্রোলারে
    Route::get('/settings', [\App\Modules\Pos\Http\Controllers\RetailSettingsController::class, 'edit'])->name('settings');
    Route::put('/settings', [\App\Modules\Pos\Http\Controllers\RetailSettingsController::class, 'update'])->name('settings.update');
    // ⭐ ক্রেতার দিকের ডিসপ্লে (নমুনা "ওকে", ১২ ডিসেম্বর ২০২৬) — পাতা, পড়া, আর কাউন্টারের পাঠানো; ⓘ পাঠানো প্রতি মিনিটে ২৪০ পর্যন্ত
    Route::get('/display', [\App\Modules\Pos\Http\Controllers\CustomerDisplayController::class, 'show'])->name('display');
    Route::get('/display/state', [\App\Modules\Pos\Http\Controllers\CustomerDisplayController::class, 'state'])->name('display.state');
    Route::post('/display/state', [\App\Modules\Pos\Http\Controllers\CustomerDisplayController::class, 'push'])
        ->middleware('throttle:240,1,pos-display-push')->name('display.push');
    // ⭐ রিটেইলের খাতা-দেখার পাতা — "শীঘ্রই" থেকে আসল (মালিক, ১৭ ডিসেম্বর ২০২৬); ⚠️ `{page}`-এর আগে
    Route::get('/receipts', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'receipts'])->name('receipts');
    // ⭐ গিফট কার্ড ও স্টোর ক্রেডিট (১৮ ডিসেম্বর ২০২৬; [[GiftCardService]])
    Route::get('/gift-cards', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'index'])->name('gift_cards');
    Route::post('/gift-cards', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'sell'])->middleware(['can:sales.pos', 'throttle:30,1,pos-gift-sell'])->name('gift_cards.sell');
    // ⭐ গিফট কার্ডের পুরো জীবন (CO/মালিক, ২০ ডিসেম্বর ২০২৬) — নতুন কার্ডের পাতা, দায়ের হিসাব, আর প্রতিটা কার্ডের পাতা ও কাজ;
    //   ⚠️ `/new` আর `/liability` `{card}`-এর আগে। ⓘ গতির সীমায় নিজের নাম — খালি throttle সব পথে এক গোনা ভাগ করে
    Route::get('/gift-cards/new', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'create'])->name('gift_cards.create');
    Route::get('/gift-cards/liability', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'liability'])->name('gift_cards.liability');
    Route::post('/gift-cards/breakage', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'breakage'])
        ->middleware(['can:pos.settings.manage', 'throttle:6,1,pos-gift-breakage'])->name('gift_cards.breakage');
    Route::get('/gift-cards/{card}', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'show'])->name('gift_cards.show');
    Route::get('/gift-cards/{card}/print', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'print'])->name('gift_cards.print');
    Route::post('/gift-cards/{card}/reload', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'reload'])
        ->middleware(['can:sales.pos', 'throttle:30,1,pos-gift-reload'])->name('gift_cards.reload');
    Route::post('/gift-cards/{card}/resend', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'resend'])
        ->middleware(['can:sales.pos', 'throttle:10,1,pos-gift-resend'])->name('gift_cards.resend');
    Route::post('/gift-cards/{card}/block', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'block'])
        ->middleware(['can:pos.settings.manage', 'throttle:30,1,pos-gift-manage'])->name('gift_cards.block');
    Route::post('/gift-cards/{card}/unblock', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'unblock'])
        ->middleware(['can:pos.settings.manage', 'throttle:30,1,pos-gift-manage'])->name('gift_cards.unblock');
    Route::post('/gift-cards/{card}/close', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'close'])
        ->middleware(['can:pos.settings.manage', 'throttle:30,1,pos-gift-manage'])->name('gift_cards.close');
    Route::post('/gift-cards/{card}/pin', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'pin'])
        ->middleware(['can:pos.settings.manage', 'throttle:10,1,pos-gift-pin'])->name('gift_cards.pin');
    Route::post('/gift-cards/{card}/transfer', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'transfer'])
        ->middleware(['can:pos.settings.manage', 'throttle:30,1,pos-gift-manage'])->name('gift_cards.transfer');
    Route::get('/store-credit', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'credits'])->name('store_credit');
    Route::get('/store-credit/new', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'createCredit'])->middleware('can:pos.settings.manage')->name('store_credit.create');
    Route::post('/store-credit', [\App\Modules\Pos\Http\Controllers\GiftCardController::class, 'credit'])->middleware('throttle:30,1,pos-store-credit')->name('store_credit.give');
    Route::get('/feedback', [\App\Modules\Pos\Http\Controllers\FeedbackController::class, 'index'])->name('feedback');
    Route::post('/feedback', [\App\Modules\Pos\Http\Controllers\FeedbackController::class, 'store'])->middleware('throttle:60,1,pos-feedback')->name('feedback.store');
    Route::get('/tax-free', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'taxFree'])->name('tax_free');
    Route::get('/installments', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'installments'])->name('installments');
    Route::get('/layaway', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'layaway'])->name('layaway');
    Route::get('/preorders', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'preorders'])->name('preorders');
    Route::get('/e-receipts', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'eReceipts'])->name('e_receipts');
    Route::get('/held-bills', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'held'])->name('held_bills');
    // ⛔ abos-64 (fc20) — নিয়ন্ত্রণের পাঁচ পাতা (বাতিল, ম্যানেজারের ছাড়, ক্যাশের গরমিল, ক্ষতি ঠেকানো, ক্যাশিয়ারের হিসাব) মেনুর মতোই
    //   কেবল POS সেটিংয়ের চাবিতে; আগে pos.view-ওয়ালা ক্যাশিয়ার ঠিকানা লিখে খুলতে পারতেন
    Route::get('/void-audit', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'voids'])->middleware('can:pos.settings.manage')->name('void_audit');
    Route::get('/cash-variance', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'variance'])->middleware('can:pos.settings.manage')->name('cash_variance');
    Route::get('/cash-in-out', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'moves'])->name('cash_in_out');
    Route::get('/cashiers', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'cashiers'])->middleware('can:pos.settings.manage')->name('cashiers');
    Route::get('/registers', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'registers'])->name('registers');
    Route::get('/reorder', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'reorder'])->name('reorder');
    Route::get('/warranty', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'warranty'])->name('warranty');
    Route::get('/manager-override', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'overrides'])->middleware('can:pos.settings.manage')->name('manager_override');
    Route::get('/loss-prevention', [\App\Modules\Pos\Http\Controllers\RetailBooksController::class, 'loss'])->middleware('can:pos.settings.manage')->name('loss_prevention');
    // ⭐ প্রমোশনের চার পাতা — প্রমোশন মডিউলের অফারের ছাঁকা তালিকা ([[RetailPromosController]])
    Route::get('/bundles', [\App\Modules\Pos\Http\Controllers\RetailPromosController::class, 'bundles'])->name('bundles');
    Route::get('/happy-hours', [\App\Modules\Pos\Http\Controllers\RetailPromosController::class, 'happyHours'])->name('happy_hours');
    Route::get('/special-discounts', [\App\Modules\Pos\Http\Controllers\RetailPromosController::class, 'specialDiscounts'])->name('special_discounts');
    Route::get('/markdowns', [\App\Modules\Pos\Http\Controllers\RetailPromosController::class, 'markdowns'])->name('markdowns');
    // ⭐ লয়্যালটি — ক্যাশব্যাক (প্রমোশনের অফার, সইয়ের পথে)
    Route::get('/cashback', [\App\Modules\Pos\Http\Controllers\RetailPromosController::class, 'cashback'])->name('cashback');
    Route::get('/stamp-cards', [\App\Modules\Pos\Http\Controllers\RetailPromosController::class, 'stampCards'])->name('stamp_cards');
    Route::get('/referrals', [\App\Modules\Pos\Http\Controllers\RetailPromosController::class, 'referrals'])->name('referrals');
    Route::get('/birthday-rewards', [\App\Modules\Pos\Http\Controllers\RetailPromosController::class, 'birthdayRewards'])->name('birthday_rewards');
    // ⭐ মূসক-৬.৩ কর চালানপত্র (NBR) — পাকা বিলের আরেক ছাপা
    Route::get('/mushak-63', [\App\Modules\Pos\Http\Controllers\MushakController::class, 'index'])->name('mushak_63');
    Route::get('/mushak-63/{invoice}', [\App\Modules\Pos\Http\Controllers\MushakController::class, 'show'])->whereNumber('invoice')->name('mushak_63.show');
    // ⭐ ব্যবসার ধরন (মালিক, ১৭ ডিসেম্বর ২০২৬) — চাবি pos.settings.manage কন্ট্রোলারে; ⚠️ `{page}`-এর আগে
    Route::get('/kinds', [\App\Modules\Pos\Http\Controllers\BusinessKindController::class, 'edit'])->name('kinds');
    Route::put('/kinds', [\App\Modules\Pos\Http\Controllers\BusinessKindController::class, 'update'])->name('kinds.update');
    // ⭐ EMI প্ল্যান (মালিক, ১৭ ডিসেম্বর ২০২৬) — চাবি pos.settings.manage কন্ট্রোলারে; ⚠️ `{page}`-এর আগে
    Route::get('/emi-plans', [\App\Modules\Pos\Http\Controllers\EmiPlanController::class, 'index'])->name('emi_plans');
    Route::post('/emi-plans', [\App\Modules\Pos\Http\Controllers\EmiPlanController::class, 'store'])->name('emi_plans.store');
    Route::put('/emi-plans/{plan}', [\App\Modules\Pos\Http\Controllers\EmiPlanController::class, 'update'])->whereNumber('plan')->name('emi_plans.update');
    Route::get('/emi-plans/{plan}/edit', [\App\Modules\Pos\Http\Controllers\EmiPlanController::class, 'edit'])->whereNumber('plan')->name('emi_plans.edit');
    Route::post('/emi-plans/{plan}/toggle', [\App\Modules\Pos\Http\Controllers\EmiPlanController::class, 'toggle'])->whereNumber('plan')
        ->middleware('throttle:30,1,pos-emi-toggle')->name('emi_plans.toggle');
    // ⭐ সদস্যপদ ও স্তর, EFD/SDC সংযোগ — "শীঘ্রই" থেকে আসল পাতা (মালিক, ১৭ ডিসেম্বর ২০২৬)
    Route::get('/memberships', [\App\Modules\Pos\Http\Controllers\MembershipController::class, 'index'])->name('memberships');
    Route::post('/memberships/tiers', [\App\Modules\Pos\Http\Controllers\MembershipController::class, 'saveTier'])->name('memberships.tiers');
    Route::post('/memberships/recalculate', [\App\Modules\Pos\Http\Controllers\MembershipController::class, 'recalculate'])->name('memberships.recalculate');
    Route::post('/memberships/change', [\App\Modules\Pos\Http\Controllers\MembershipController::class, 'change'])->name('memberships.change');
    Route::get('/efd-link', [\App\Modules\Pos\Http\Controllers\EfdController::class, 'index'])->name('efd_link');
    Route::post('/efd-link/devices', [\App\Modules\Pos\Http\Controllers\EfdController::class, 'storeDevice'])->name('efd_link.devices.store');
    Route::post('/efd-link/devices/{device}/toggle', [\App\Modules\Pos\Http\Controllers\EfdController::class, 'toggle'])->whereNumber('device')->name('efd_link.toggle');
    Route::post('/efd-link/sends/{send}/retry', [\App\Modules\Pos\Http\Controllers\EfdController::class, 'retry'])->whereNumber('send')->name('efd_link.retry');
    Route::post('/efd-link/sends/{send}/record', [\App\Modules\Pos\Http\Controllers\EfdController::class, 'record'])->whereNumber('send')->name('efd_link.record');
    // ⭐ কার্ড মেশিন (ECR) — চাবি pos.settings.manage কন্ট্রোলারে (মালিক, ৩১ ডিসেম্বর ২০২৬)
    Route::get('/card-machines', [\App\Modules\Pos\Http\Controllers\CardMachineController::class, 'index'])->name('card_machines');
    Route::post('/card-machines', [\App\Modules\Pos\Http\Controllers\CardMachineController::class, 'store'])->name('card_machines.store');
    Route::get('/card-machines/{machine}/edit', [\App\Modules\Pos\Http\Controllers\CardMachineController::class, 'edit'])->whereNumber('machine')->name('card_machines.edit');
    Route::put('/card-machines/{machine}', [\App\Modules\Pos\Http\Controllers\CardMachineController::class, 'update'])->whereNumber('machine')->name('card_machines.update');
    Route::post('/card-machines/{machine}/toggle', [\App\Modules\Pos\Http\Controllers\CardMachineController::class, 'toggle'])->whereNumber('machine')
        ->middleware('throttle:30,1,pos-machine-toggle')->name('card_machines.toggle');
});
