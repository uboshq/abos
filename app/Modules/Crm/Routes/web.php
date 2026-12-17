<?php

declare(strict_types=1);

use App\Modules\Crm\Http\Controllers\CannedReplyController;
use App\Modules\Crm\Http\Controllers\ContractTermsController;
use App\Modules\Crm\Http\Controllers\ForecastController;
use App\Modules\Crm\Http\Controllers\InboxController;
use App\Modules\Crm\Http\Controllers\LeadCrmController;
use App\Modules\Crm\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

/*
 * CRM-এর পর্দা — নাম `crm.` উপসর্গে ([[ModuleServiceProvider]])।
 * ⚠️ `{ticket}` সংখ্যা — কন্ট্রোলার নিজে খোঁজে, মডেলের দেয়াল দিয়ে।
 */
Route::middleware('auth')->prefix('crm')->group(function (): void {
    Route::prefix('tickets')->name('ticket.')->group(function (): void {
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::get('/create', [TicketController::class, 'create'])->name('create');
        Route::post('/', [TicketController::class, 'store'])->name('store');
        Route::get('/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('show');
        Route::post('/{ticket}/reply', [TicketController::class, 'reply'])->whereNumber('ticket')->name('reply');
        Route::post('/{ticket}/change', [TicketController::class, 'change'])->whereNumber('ticket')->name('change');
        Route::post('/{ticket}/assign', [TicketController::class, 'assign'])->whereNumber('ticket')->name('assign');
    });

    /* ⭐ C4 — এক ইনবক্স; `{conversation}` সংখ্যা, কন্ট্রোলার মডেলের শাখার দেয়াল দিয়ে খোঁজে */
    Route::prefix('inbox')->name('inbox.')->group(function (): void {
        Route::get('/', [InboxController::class, 'index'])->name('index');
        Route::get('/{conversation}', [InboxController::class, 'show'])->whereNumber('conversation')->name('show');
        Route::post('/{conversation}/reply', [InboxController::class, 'reply'])->whereNumber('conversation')
            ->middleware('throttle:60,1')->name('reply');
        Route::post('/{conversation}/note', [InboxController::class, 'note'])->whereNumber('conversation')->name('note');
        Route::post('/{conversation}/assign', [InboxController::class, 'assign'])->whereNumber('conversation')->name('assign');
        Route::post('/{conversation}/status', [InboxController::class, 'status'])->whereNumber('conversation')->name('status');
        Route::post('/{conversation}/ticket', [InboxController::class, 'ticket'])->whereNumber('conversation')->name('ticket');
    });

    /* ⭐ C6 — বিক্রির পূর্বাভাস: মাস, অনুমান, তালা, ধাপের শ্রেণি */
    Route::prefix('forecast')->name('forecast.')->group(function (): void {
        Route::get('/', [ForecastController::class, 'index'])->name('index');
        Route::post('/call', [ForecastController::class, 'call'])->name('call');
        Route::post('/lock', [ForecastController::class, 'lock'])->name('lock');
        Route::get('/categories', [ForecastController::class, 'categories'])->name('categories');
        Route::post('/categories', [ForecastController::class, 'saveCategories'])->name('categories.save');
    });

    /* ⓘ তৈরি উত্তর — ইনবক্সে ছোট নামে ডাকা */
    Route::prefix('saved-replies')->name('canned.')->group(function (): void {
        Route::get('/', [CannedReplyController::class, 'index'])->name('index');
        Route::get('/create', [CannedReplyController::class, 'create'])->name('create');
        Route::post('/', [CannedReplyController::class, 'store'])->name('store');
        Route::get('/{reply}/edit', [CannedReplyController::class, 'edit'])->whereNumber('reply')->name('edit');
        Route::post('/{reply}', [CannedReplyController::class, 'update'])->whereNumber('reply')->name('update');
    });

    /* ⓘ লিডের পাতার CRM অংশ — `{lead}` রাখা, `{other}` মিশে যায় বা "আলাদা" */
    Route::post('/leads/{lead}/merge/{other}', [LeadCrmController::class, 'merge'])->whereNumber(['lead', 'other'])->name('lead.merge');
    Route::post('/leads/{lead}/dismiss/{other}', [LeadCrmController::class, 'dismiss'])->whereNumber(['lead', 'other'])->name('lead.dismiss');

    /* ⓘ সেবা-চুক্তির CRM শর্ত — `{contract}` Service-এর চুক্তির id */
    Route::get('/contracts/{contract}/terms', [ContractTermsController::class, 'edit'])->whereNumber('contract')->name('contract.terms');
    Route::post('/contracts/{contract}/terms', [ContractTermsController::class, 'update'])->whereNumber('contract')->name('contract.terms.update');
});
