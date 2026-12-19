<?php

declare(strict_types=1);

use App\Http\Middleware\AuthenticatesCompanyKey;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use App\Modules\Crm\Http\Controllers\ChatPublicController;
use App\Modules\Crm\Http\Controllers\CrmOpenApiController;
use App\Modules\Crm\Http\Controllers\TrackPublicController;
use App\Modules\Crm\Http\Controllers\WebFormSubmitController;
use App\Modules\Crm\TokenDoors\ChatWidgetDoor;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ CRM C7 (১৭ ডিসেম্বর ২০২৬) — বাইরের দরজা। নাম: `api.crm.*` (মডিউল লোডারের উপসর্গ)।
 *
 * - খোলা API (কেবল পড়া): Platform-এর চাবি ও হারের সীমা ([[AuthenticatesCompanyKey]]) — `/api/open/v1/crm/*`।
 * - ওয়েবসাইটের ফর্ম: লগইন নেই, টোকেনই ফর্ম; IP ধরে মিনিটে ২০ বার (ফর্মের নিজের ঘণ্টার সীমা [[WebForms]]-এ)।
 */
// ⓘ `picks_its_company` — চাবির কোম্পানি স্থগিত বা বন্ধ হলে দরজা ৪০৪, Platform-এর খোলা API-র মতোই ([[GuardsGuestApiRoutes]])
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::prefix('open/v1/crm')->middleware(AuthenticatesCompanyKey::class.':read')->name('open.')->group(function (): void {
        Route::get('/leads', [CrmOpenApiController::class, 'leads'])->name('leads');
        Route::get('/tickets', [CrmOpenApiController::class, 'tickets'])->name('tickets');
        Route::get('/won-deals', [CrmOpenApiController::class, 'wonDeals'])->name('won_deals');
        Route::get('/surveys', [CrmOpenApiController::class, 'surveys'])->name('surveys');
        Route::get('/campaigns', [CrmOpenApiController::class, 'campaigns'])->name('campaigns');
    });
});

/* ⓘ অতিথির দরজা — কোম্পানি ফর্মের টোকেন থেকে; স্থগিত বা বন্ধ কোম্পানির ফর্ম ৪০৪ ([[RefuseSwitchedOffScreens::PICKS_ITS_COMPANY]]) */
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::post('v1/crm/forms/{token}', WebFormSubmitController::class)
        ->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:20,1,crm-web-form')
        ->middleware(TokenDoor::for(\App\Modules\Crm\TokenDoors\WebFormDoor::class))
        ->name('forms.submit');

    /* ⭐ দ্বিতীয় ফাঁক ৩ — ওয়েবসাইটের চ্যাট: দর্শকের বার্তা আনা (মিনিটে ৬০) আর পাঠানো (মিনিটে ২০), IP ধরে ([[LiveChat]]) */
    Route::get('v1/crm/chat/{token}/messages', [ChatPublicController::class, 'messages'])
        ->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:60,1,crm-chat-read')
        ->middleware(TokenDoor::for(ChatWidgetDoor::class))
        ->name('chat.messages');
    Route::post('v1/crm/chat/{token}/messages', [ChatPublicController::class, 'send'])
        ->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:20,1,crm-chat-send')
        ->middleware(TokenDoor::for(ChatWidgetDoor::class))
        ->name('chat.send');

    /* ⭐ তৃতীয় ফাঁক ১৮ — পাতা-দেখা, কেবল সম্মতিতে; উত্তর সবসময় ২০৪ (কিছু ফাঁস হয় না) ([[SiteTracker]]) */
    Route::post('v1/crm/track/{token}', [TrackPublicController::class, 'beat'])
        ->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:120,1,crm-track')
        ->name('track.beat');
    Route::post('v1/crm/track/{token}/forget', [TrackPublicController::class, 'forget'])
        ->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:20,1,crm-track-forget')
        ->name('track.forget');
});
