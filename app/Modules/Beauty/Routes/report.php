<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি B5 — রিপোর্ট; `Routes/web.php` এটা `require` করে, উপসর্গ "beauty."।
 * ⓘ Excel/CSV/ছাপা একই ঠিকানায় `?export=` দিয়ে (কেন্দ্রীয় ExportListing) — আলাদা রুট নয়।
 */
Route::middleware(['auth', 'can:beauty.view'])->prefix('beauty')->group(function () {
    // The key is picked by tab inside __invoke (beauty.report.view, or beauty.report.prepaid for liability/expiry).
    // Named as [class, '__invoke'] on purpose: a bare invokable class leaves no '@__invoke' in the route's action name,
    // so the menu-vs-route guard (TheMenuAsksWhatTheRouteAsksTest) could not open the method and read its keys.
    Route::get('/reports', [ReportController::class, '__invoke'])->name('report.index');
    // ⭐ মালিকের দিন-শেষ — এক শাখার এক দিন (CO ১৯ ডিসেম্বর)
    // ⭐ রিপোর্ট সেন্টারের তিনটা (বুকিং, আগাম বিক্রি, কমিশন) — সূচি করে ইমেইলে যায় ([[BeautyCenterReports]]); চাবি স্লাগের নিজের
    Route::get('/reports/{slug}', [\App\Modules\Beauty\Http\Controllers\BeautyReportCenterController::class, 'show'])->name('report.show');
    // ⭐ গ্রুপের এক পাতা — মালিকের সব কোম্পানি পাশাপাশি (পরিকল্পনা §13-82)
    Route::get('/reports-group', \App\Modules\Beauty\Http\Controllers\GroupReportController::class)->middleware('can:beauty.report.view')->name('report.group');
    Route::get('/day-end', \App\Modules\Beauty\Http\Controllers\DayEndController::class)->middleware('can:beauty.report.day_end')->name('report.day_end');
});
