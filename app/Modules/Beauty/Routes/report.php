<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি B5 — রিপোর্ট; `Routes/web.php` এটা `require` করে, উপসর্গ "beauty."।
 * ⓘ Excel/CSV/ছাপা একই ঠিকানায় `?export=` দিয়ে (কেন্দ্রীয় ExportListing) — আলাদা রুট নয়।
 */
Route::middleware(['auth', 'can:beauty.view'])->prefix('beauty')->group(function () {
    Route::get('/reports', ReportController::class)->middleware('can:beauty.report.view')->name('report.index');
});
