<?php

declare(strict_types=1);

use App\Modules\Service\Http\Controllers\JobCardController;
use Illuminate\Support\Facades\Route;

/*
 * সার্ভিস ম্যানেজমেন্টের রুট — ModuleServiceProvider নিবন্ধন করে, নামের উপসর্গ "service." নিজে বসে।
 * ⓘ বাকি পর্দা module.php-তে `planned` — তাদের রুট নেই, আর থাকা উচিতও নয় ([[ModuleMenuTest]])।
 */
Route::middleware('auth')->prefix('service')->group(function () {
    Route::prefix('jobs')->name('job.')->group(function () {
        Route::get('/', [JobCardController::class, 'index'])->name('index');
        Route::get('/create', [JobCardController::class, 'create'])->name('create');
        Route::post('/', [JobCardController::class, 'store'])->name('store');
        Route::get('/{job}', [JobCardController::class, 'show'])->whereNumber('job')->name('show');
        Route::post('/{job}/passcode', [JobCardController::class, 'passcode'])->whereNumber('job')->name('passcode');
        Route::get('/{job}/slip', [JobCardController::class, 'slip'])->whereNumber('job')->name('slip');
        Route::get('/{job}/tag', [JobCardController::class, 'tag'])->whereNumber('job')->name('tag');
    });
});
