<?php

declare(strict_types=1);

/*
 * ⭐ বিউটি B1 — মাস্টার পর্দা (abos-64; CO দিলেন ১৯ ডিসেম্বর): সেবা, কর্মী, চেয়ার/রুম/যন্ত্র, শাখার প্রোফাইল।
 * ⓘ ঠিকানায় public_id ({service:public_id}) — সংখ্যা নয়; ভেতরের টুকরো (রূপ, দাম, দক্ষতা…) মুছতে নিজের public_id।
 */

use App\Modules\Beauty\Http\Controllers\Masters\BookNowController;
use App\Modules\Beauty\Http\Controllers\Masters\BranchProfileController;
use App\Modules\Beauty\Http\Controllers\Masters\BrandController;
use App\Modules\Beauty\Http\Controllers\Masters\ProfessionalController;
use App\Modules\Beauty\Http\Controllers\Masters\ResourceController;
use App\Modules\Beauty\Http\Controllers\Masters\ServiceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('beauty')->group(function (): void {
    Route::middleware('can:beauty.service.view')->group(function (): void {
        Route::get('/services', [ServiceController::class, 'index'])->name('service.index');
        Route::get('/services/{service:public_id}/edit', [ServiceController::class, 'edit'])->name('service.edit');
    });
    Route::middleware('can:beauty.service.manage')->group(function (): void {
        Route::get('/services/create', [ServiceController::class, 'create'])->name('service.create');
        Route::post('/services', [ServiceController::class, 'store'])->name('service.store');
        Route::put('/services/{service:public_id}', [ServiceController::class, 'update'])->name('service.update');
        Route::post('/services/{service:public_id}/active', [ServiceController::class, 'toggle'])->name('service.active');
        Route::post('/services/{service:public_id}/parts/{kind}', [ServiceController::class, 'addPart'])
            ->whereIn('kind', ServiceController::PARTS)->name('service.part.store');
        Route::delete('/services/{service:public_id}/parts/{kind}/{part}', [ServiceController::class, 'dropPart'])
            ->whereIn('kind', ServiceController::PARTS)->whereUuid('part')->name('service.part.destroy');
    });

    Route::middleware('can:beauty.professional.view')->group(function (): void {
        Route::get('/professionals', [ProfessionalController::class, 'index'])->name('professional.index');
        Route::get('/professionals/{professional:public_id}/edit', [ProfessionalController::class, 'edit'])->name('professional.edit');
    });
    Route::middleware('can:beauty.professional.manage')->group(function (): void {
        Route::get('/professionals/create', [ProfessionalController::class, 'create'])->name('professional.create');
        Route::post('/professionals', [ProfessionalController::class, 'store'])->name('professional.store');
        Route::put('/professionals/{professional:public_id}', [ProfessionalController::class, 'update'])->name('professional.update');
        Route::post('/professionals/{professional:public_id}/active', [ProfessionalController::class, 'toggle'])->name('professional.active');
        Route::post('/professionals/{professional:public_id}/parts/{kind}', [ProfessionalController::class, 'addPart'])
            ->whereIn('kind', ProfessionalController::PARTS)->name('professional.part.store');
        Route::delete('/professionals/{professional:public_id}/parts/{kind}/{part}', [ProfessionalController::class, 'dropPart'])
            ->whereIn('kind', ProfessionalController::PARTS)->whereUuid('part')->name('professional.part.destroy');
    });

    Route::middleware('can:beauty.resource.manage')->group(function (): void {
        Route::get('/resources', [ResourceController::class, 'index'])->name('resource.index');
        Route::get('/resources/create', [ResourceController::class, 'create'])->name('resource.create');
        Route::post('/resources', [ResourceController::class, 'store'])->name('resource.store');
        Route::get('/resources/{resource:public_id}/edit', [ResourceController::class, 'edit'])->name('resource.edit');
        Route::put('/resources/{resource:public_id}', [ResourceController::class, 'update'])->name('resource.update');
        Route::post('/resources/{resource:public_id}/active', [ResourceController::class, 'toggle'])->name('resource.active');
        Route::post('/resource-types', [ResourceController::class, 'storeType'])->name('resource.type.store');
    });

    Route::middleware('can:beauty.settings')->group(function (): void {
        Route::get('/branches', [BranchProfileController::class, 'index'])->name('branch.index');
        // D6 - Book Now links (Facebook / Instagram / Google / WhatsApp / QR) and the website widget line
        Route::get('/book-now', [BookNowController::class, 'index'])->name('book_now');
        // the brands the online pages open under (/book/{slug}) - no screen made one before the 19 Dec demo walk
        Route::get('/brands', [BrandController::class, 'index'])->name('brand.index');
        Route::get('/brands/create', [BrandController::class, 'create'])->name('brand.create');
        Route::post('/brands', [BrandController::class, 'store'])->middleware('throttle:30,1,beauty-brand-store')->name('brand.store');
        Route::get('/brands/{brand:public_id}/edit', [BrandController::class, 'edit'])->name('brand.edit');
        Route::put('/brands/{brand:public_id}', [BrandController::class, 'update'])->middleware('throttle:30,1,beauty-brand-update')->name('brand.update');
        Route::post('/brands/{brand:public_id}/active', [BrandController::class, 'toggle'])->middleware('throttle:30,1,beauty-brand-active')->name('brand.active');
        Route::get('/branches/{branch:public_id}/edit', [BranchProfileController::class, 'edit'])->name('branch.edit');
        Route::put('/branches/{branch:public_id}', [BranchProfileController::class, 'update'])->name('branch.update');
        Route::post('/branches/{branch:public_id}/closures', [BranchProfileController::class, 'addClosure'])->name('branch.closure.store');
        Route::delete('/branches/{branch:public_id}/closures/{closure}', [BranchProfileController::class, 'dropClosure'])
            ->whereUuid('closure')->name('branch.closure.destroy');
    });
});
