<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\CalendarController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ ক্যালেন্ডার (CO) — রিসেপশনের দিনের ছবি; বুকিং বানানো/সরানো পরের ধাপে, সবই বুকিং ইঞ্জিন দিয়ে।
 */
Route::middleware('auth')->prefix('beauty')->group(function () {
    Route::get('/calendar', CalendarController::class)->name('calendar');
});
