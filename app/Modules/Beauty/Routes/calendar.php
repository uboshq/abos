<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\CalendarController;
use App\Modules\Beauty\Http\Controllers\NewBookingController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ ক্যালেন্ডার (CO) — রিসেপশনের দিনের ছবি; বুকিং বানানো/সরানো পরের ধাপে, সবই বুকিং ইঞ্জিন দিয়ে।
 */
Route::middleware('auth')->prefix('beauty')->group(function () {
    Route::get('/calendar', CalendarController::class)->name('calendar');
    // ⭐ সপ্তাহ আর মাস (পরিকল্পনা §13 সারি ১)
    Route::get('/calendar/range', \App\Modules\Beauty\Http\Controllers\CalendarRangeController::class)->name('calendar.range');
    Route::get('/bookings/new', [NewBookingController::class, 'create'])->name('booking.create');
    Route::post('/bookings/{appointment}/move', \App\Modules\Beauty\Http\Controllers\AppointmentMoveController::class)->middleware('throttle:120,1,beauty-desk-move')->name('appointment.move');
    Route::post('/bookings', [NewBookingController::class, 'store'])->middleware('throttle:60,1,beauty-desk-book')->name('booking.store');
});

// ⭐ কর্মীর ব্যক্তিগত ব্লক সময় (পরিকল্পনা §13 সারি ১৩) — রোস্টার সামলান যিনি, তিনিই
Route::middleware(['auth', 'can:beauty.rota.manage'])->prefix('beauty/blocks')->group(function () {
    Route::get('/', [\App\Modules\Beauty\Http\Controllers\ProfessionalBlockController::class, 'index'])->name('blocks');
    Route::post('/', [\App\Modules\Beauty\Http\Controllers\ProfessionalBlockController::class, 'store'])->middleware('throttle:30,1,beauty-blocks')->name('blocks.store');
    Route::post('/{block:public_id}/remove', [\App\Modules\Beauty\Http\Controllers\ProfessionalBlockController::class, 'destroy'])->whereUuid('block')->middleware('throttle:30,1,beauty-blocks-remove')->name('blocks.destroy');
});

// ⭐ ক্লাস বুকিং (পরিকল্পনা §13 সারি ১০) — আসন সীমিত; প্রতিটা আসন অতিথির নিজের বুকিং
Route::middleware('auth')->prefix('beauty/classes')->group(function () {
    Route::get('/', [\App\Modules\Beauty\Http\Controllers\ClassController::class, 'index'])->middleware('can:beauty.appointment.view')->name('classes');
    Route::post('/', [\App\Modules\Beauty\Http\Controllers\ClassController::class, 'store'])->middleware(['can:beauty.appointment.create', 'throttle:30,1,beauty-class-new'])->name('classes.store');
    Route::post('/{class:public_id}/seat', [\App\Modules\Beauty\Http\Controllers\ClassController::class, 'seat'])->whereUuid('class')->middleware(['can:beauty.appointment.create', 'throttle:60,1,beauty-class-seat'])->name('classes.seat');
    Route::post('/{class:public_id}/seat/{seat}/release', [\App\Modules\Beauty\Http\Controllers\ClassController::class, 'release'])->whereUuid('class')->whereUuid('seat')->middleware(['can:beauty.appointment.cancel', 'throttle:60,1,beauty-class-release'])->name('classes.release');
    Route::post('/{class:public_id}/cancel', [\App\Modules\Beauty\Http\Controllers\ClassController::class, 'cancel'])->whereUuid('class')->middleware(['can:beauty.appointment.cancel', 'throttle:20,1,beauty-class-cancel'])->name('classes.cancel');
});
