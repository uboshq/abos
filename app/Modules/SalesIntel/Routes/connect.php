<?php

declare(strict_types=1);

use App\Modules\SalesIntel\Http\Controllers\Connect\AbosLinkController;
use App\Modules\SalesIntel\Http\Controllers\Connect\ApiKeyController;
use App\Modules\SalesIntel\Http\Controllers\Connect\MasterImportController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ সংযোগের ওয়েব পাতা — নমুনা v4-এর পর্দা ১৯ (API), ২০ (ABOS সংযোগ), ২১ (Excel আমদানি); মালিক, ৫ ডিসেম্বর ২০২৬।
 *
 * ⓘ web.php-এর দলের ভিতরে, `{page}`-এর ("শীঘ্রই আসছে") আগে লোড হয় — তাই মেনুর একই ঠিকানা (`/sales-intel/api` …) এখন আসল পাতা খোলে।
 * ⓘ চাবি controller-এ: API আর সংযোগ `sales_intel.settings.manage`, আমদানি `sales_intel.master.manage`।
 */
Route::get('/api', [ApiKeyController::class, 'index'])->name('connect.keys');
Route::get('/api/keys/create', [ApiKeyController::class, 'create'])->name('connect.keys.create');
Route::post('/api/keys', [ApiKeyController::class, 'store'])->name('connect.keys.store');
Route::post('/api/keys/{key}/revoke', [ApiKeyController::class, 'revoke'])->whereNumber('key')->name('connect.keys.revoke');

Route::get('/abos-link', [AbosLinkController::class, 'index'])->name('connect.link');
Route::post('/abos-link/pick/{drop}', [AbosLinkController::class, 'pick'])->whereNumber('drop')->name('connect.link.pick');

Route::get('/import', [MasterImportController::class, 'create'])->name('connect.import');
Route::get('/import/template/{kind}', [MasterImportController::class, 'template'])->whereIn('kind', array_keys(MasterImportController::KINDS))->name('connect.import.template');
Route::post('/import/check', [MasterImportController::class, 'check'])->name('connect.import.check');
Route::post('/import', [MasterImportController::class, 'store'])->name('connect.import.store');
Route::post('/import/reset', [MasterImportController::class, 'reset'])->name('connect.import.reset');
