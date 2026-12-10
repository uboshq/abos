<?php

declare(strict_types=1);

use App\Modules\SalesIntel\Http\Controllers\Connect\AbosLinkController;
use App\Modules\SalesIntel\Http\Controllers\Connect\ApiDocController;
use App\Modules\SalesIntel\Http\Controllers\Connect\ApiKeyController;
use App\Modules\SalesIntel\Http\Controllers\Connect\CodeMapController;
use App\Modules\SalesIntel\Http\Controllers\Connect\ConnectionHubController;
use App\Modules\SalesIntel\Http\Controllers\Connect\MasterImportController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ সংযোগের ওয়েব পাতা — নমুনা v4-এর পর্দা ১৯ (API), ২০ (ABOS সংযোগ), ২১ (Excel আমদানি); মালিক, ৫ ডিসেম্বর ২০২৬।
 *
 * ⓘ web.php-এর দলের ভিতরে, `{page}`-এর ("শীঘ্রই আসছে") আগে লোড হয় — তাই মেনুর একই ঠিকানা (`/sales-intel/api` …) এখন আসল পাতা খোলে।
 * ⓘ চাবি controller-এ: API আর সংযোগ `sales_intel.settings.manage`, আমদানি `sales_intel.master.manage`।
 */
// ⭐ সংযোগের ঘর — নমুনা v6-এর পর্দা ২৩ (১০ ডিসেম্বর ২০২৬); চাবি controller-এ `sales_intel.settings.manage`
Route::get('/connections', [ConnectionHubController::class, 'index'])->name('connect.hub');
// ⭐ API দলিল, বাংলা/English — নমুনা v6-এর পর্দা ২৭ (১০ ডিসেম্বর ২০২৬); চাবি controller-এ `sales_intel.settings.manage`
Route::get('/api/docs', [ApiDocController::class, 'show'])->name('connect.docs');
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

// ⭐ কোড মেলানো আর অপেক্ষার এন্ট্রি — নমুনা v6-এর পর্দা ২৫ (মালিক, ৭ ডিসেম্বর ২০২৬); চাবি controller-এ `sales_intel.settings.manage`
Route::get('/codes', [CodeMapController::class, 'index'])->name('connect.codes');
Route::post('/codes/{code}/map', [CodeMapController::class, 'map'])->whereNumber('code')->name('connect.codes.map');
Route::post('/codes/keys/{key}/accept', [CodeMapController::class, 'accept'])->whereNumber('key')->name('connect.codes.accept');
Route::post('/codes/waiting/{entry}/drop', [CodeMapController::class, 'drop'])->whereNumber('entry')->name('connect.codes.drop');
// ⭐ কোড Excel-এ মেলানো — নমুনা v6-এর পর্দা ২৫ (১০ ডিসেম্বর ২০২৬)
Route::get('/codes/keys/{key}/sheet/{kind}', [CodeMapController::class, 'sheet'])->whereNumber('key')->whereIn('kind', \App\Modules\SalesIntel\Models\Connect\CodeMap::KINDS)->name('connect.codes.sheet');
Route::post('/codes/keys/{key}/sheet', [CodeMapController::class, 'upload'])->whereNumber('key')->name('connect.codes.sheet.upload');

// ⭐ ডিপোর সম্মতির নতুন লিংক (নমুনা v6-এর পর্দা ২৪; মালিক, ৭ ডিসেম্বর ২০২৬) — কেবল অপেক্ষার চাবিতে
Route::post('/api/keys/{key}/consent-link', [ApiKeyController::class, 'consentLink'])->whereNumber('key')->name('connect.keys.consent_link');

// ⭐ বিক্রয়ের ফাইল তোলা (পরিকল্পনার গ-৬; মালিক, ৭ ডিসেম্বর ২০২৬) — চাবি controller-এ `sales_intel.entry.create`
Route::get('/import/sales', [\App\Modules\SalesIntel\Http\Controllers\Connect\SalesFileController::class, 'create'])->name('connect.sales_file');
Route::get('/import/sales/template', [\App\Modules\SalesIntel\Http\Controllers\Connect\SalesFileController::class, 'template'])->name('connect.sales_file.template');
Route::post('/import/sales/check', [\App\Modules\SalesIntel\Http\Controllers\Connect\SalesFileController::class, 'check'])->name('connect.sales_file.check');
Route::post('/import/sales/columns', [\App\Modules\SalesIntel\Http\Controllers\Connect\SalesFileController::class, 'columns'])->name('connect.sales_file.columns');
Route::post('/import/sales', [\App\Modules\SalesIntel\Http\Controllers\Connect\SalesFileController::class, 'store'])->name('connect.sales_file.store');
Route::post('/import/sales/reset', [\App\Modules\SalesIntel\Http\Controllers\Connect\SalesFileController::class, 'reset'])->name('connect.sales_file.reset');

// ⭐ Google Sheet এখনই টানা (মালিক, ৭ ডিসেম্বর ২০২৬) — চাবি controller-এ `sales_intel.settings.manage`
Route::post('/api/keys/{key}/sheet-sync', [ApiKeyController::class, 'syncSheet'])->whereNumber('key')->name('connect.keys.sheet_sync');
