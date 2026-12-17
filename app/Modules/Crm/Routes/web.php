<?php

declare(strict_types=1);

use App\Modules\Crm\Http\Controllers\ContractTermsController;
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

    /* ⓘ লিডের পাতার CRM অংশ — `{lead}` রাখা, `{other}` মিশে যায় বা "আলাদা" */
    Route::post('/leads/{lead}/merge/{other}', [LeadCrmController::class, 'merge'])->whereNumber(['lead', 'other'])->name('lead.merge');
    Route::post('/leads/{lead}/dismiss/{other}', [LeadCrmController::class, 'dismiss'])->whereNumber(['lead', 'other'])->name('lead.dismiss');

    /* ⓘ সেবা-চুক্তির CRM শর্ত — `{contract}` Service-এর চুক্তির id */
    Route::get('/contracts/{contract}/terms', [ContractTermsController::class, 'edit'])->whereNumber('contract')->name('contract.terms');
    Route::post('/contracts/{contract}/terms', [ContractTermsController::class, 'update'])->whereNumber('contract')->name('contract.terms.update');
});
