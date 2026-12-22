<?php

declare(strict_types=1);

use App\Modules\Production\Http\Controllers\BomController;
use App\Modules\Production\Http\Controllers\CapacityController;
use App\Modules\Production\Http\Controllers\CostController;
use App\Modules\Production\Http\Controllers\JobWorkController;
use App\Modules\Production\Http\Controllers\LotTraceController;
use App\Modules\Production\Http\Controllers\MaterialPlanController;
use App\Modules\Production\Http\Controllers\ProductionInspectionController;
use App\Modules\Production\Http\Controllers\ProductionOrderController;
use App\Modules\Production\Http\Controllers\ProductionReportController;
use App\Modules\Production\Http\Controllers\ShopFloorController;
use App\Modules\Production\Http\Controllers\WorkCenterController;
use Illuminate\Support\Facades\Route;

/*
 * উৎপাদনের রুট — ModuleServiceProvider নিজে নিবন্ধন করে; নামের উপসর্গ "production." আপনাআপনি বসে।
 *
 * ⭐ ধাপ ২ (২২ ডিসেম্বর ২০২৬): তিন চাবি রুটেই যাচাই — দেখা `production.view`, BOM সাজানো `production.bom.manage`,
 *   আদেশের প্রতিটা ধাপ `production.order.manage`। ⓘ লেখার কাজ ছোট throttle-এ, নিজের নাম দিয়ে (খালি throttle:N,M সব রুটে এক গুনতি)।
 */
Route::middleware('auth')->prefix('production')->group(function () {
    // ⭐ রিপোর্ট সেন্টারের পাঁচ রিপোর্ট — নাম `*.report.show`, যাতে রিপোর্টের দুই পাহারা দরজাটা চেনে
    // ⭐ মান যাচাই আর বাইরে কাজের তালিকা (মেনুর দুই সারি, নিয়ম ক)
    Route::get('/inspections', [ProductionInspectionController::class, 'index'])->middleware('can:production.view')->name('qc.index');
    Route::get('/job-work', [JobWorkController::class, 'index'])->middleware('can:production.view')->name('jobwork.index');

    Route::get('/reports/{slug}', [ProductionReportController::class, 'show'])->middleware('can:production.report')->name('report.show');
    // ⭐ লটের বংশলতিকা (দ্বিতীয় ভাগ, কাজ ২) — রিপোর্ট সেন্টারে; ?batch= লট
    Route::get('/lots/trace', [LotTraceController::class, 'show'])->middleware('can:production.report')->name('lot.trace');

    Route::prefix('boms')->name('bom.')->group(function () {
        Route::get('/', [BomController::class, 'index'])->middleware('can:production.view')->name('index');
        Route::get('/create', [BomController::class, 'create'])->middleware('can:production.bom.manage')->name('create');
        Route::post('/', [BomController::class, 'store'])->middleware(['can:production.bom.manage', 'throttle:60,1,production-bom'])->name('store');
        Route::get('/{bom}', [BomController::class, 'show'])->whereNumber('bom')->middleware('can:production.view')->name('show');
        Route::get('/{bom}/edit', [BomController::class, 'edit'])->whereNumber('bom')->middleware('can:production.bom.manage')->name('edit');
        Route::put('/{bom}', [BomController::class, 'update'])->whereNumber('bom')->middleware(['can:production.bom.manage', 'throttle:60,1,production-bom'])->name('update');
        Route::post('/{bom}/version', [BomController::class, 'newVersion'])->whereNumber('bom')->middleware(['can:production.bom.manage', 'throttle:30,1,production-bom'])->name('version');
        // ⭐ ভেঙে আলাদা করা (দ্বিতীয় ভাগ) — আদেশ চালানোর চাবিতে
        Route::post('/{bom}/unbuild', [BomController::class, 'unbuild'])->whereNumber('bom')->middleware(['can:production.order.manage', 'throttle:30,1,production-unbuild'])->name('unbuild');
        // ⭐ বদলের প্রস্তাব (ECO) — পাঠানো আর বাতিল, BOM সাজানোর চাবিতে
        Route::post('/changes/{change}/submit', [BomController::class, 'submitChange'])->whereNumber('change')->middleware(['can:production.bom.manage', 'throttle:30,1,production-bom'])->name('eco_submit');
        Route::post('/changes/{change}/cancel', [BomController::class, 'cancelChange'])->whereNumber('change')->middleware(['can:production.bom.manage', 'throttle:30,1,production-bom'])->name('eco_cancel');
        // ⭐ আগাম খরচ (দ্বিতীয় ভাগ) — টাকার পাতা, তাই খরচ দেখার চাবিও ([[CostController]])
        Route::get('/{bom}/cost', [CostController::class, 'bom'])->whereNumber('bom')
            ->middleware(['can:production.view', 'can:inventory.cost.view'])->name('cost');
        Route::post('/{bom}/toggle', [BomController::class, 'toggle'])->whereNumber('bom')->middleware(['can:production.bom.manage', 'throttle:30,1,production-bom'])->name('toggle');
    });

    // ⭐ মাপকাঠির ছক (প্রক্রিয়ার মাঝে পরিদর্শন) — দেখা `production.view`, সাজানো BOM-এর চাবিতে
    Route::prefix('qc-specs')->name('qcspec.')->group(function () {
        Route::get('/', [\App\Modules\Production\Http\Controllers\QcSpecController::class, 'index'])->middleware('can:production.view')->name('index');
        Route::get('/create', [\App\Modules\Production\Http\Controllers\QcSpecController::class, 'create'])->middleware('can:production.bom.manage')->name('create');
        Route::post('/', [\App\Modules\Production\Http\Controllers\QcSpecController::class, 'store'])->middleware(['can:production.bom.manage', 'throttle:60,1,production-qcspec'])->name('store');
        Route::get('/{spec}/edit', [\App\Modules\Production\Http\Controllers\QcSpecController::class, 'edit'])->whereNumber('spec')->middleware('can:production.bom.manage')->name('edit');
        Route::put('/{spec}', [\App\Modules\Production\Http\Controllers\QcSpecController::class, 'update'])->whereNumber('spec')->middleware(['can:production.bom.manage', 'throttle:60,1,production-qcspec'])->name('update');
        Route::post('/{spec}/toggle', [\App\Modules\Production\Http\Controllers\QcSpecController::class, 'toggle'])->whereNumber('spec')->middleware(['can:production.bom.manage', 'throttle:30,1,production-qcspec'])->name('toggle');
    });

    // ⭐ রক্ষণাবেক্ষণ আর OEE — দেখা `production.view`; বিকল/সারানো মেঝের চাবিতে, ছক আর সার্ভিস কাজের জায়গার চাবিতে
    Route::prefix('maintenance')->name('maintenance.')->group(function () {
        Route::get('/', [\App\Modules\Production\Http\Controllers\MaintenanceController::class, 'index'])->middleware('can:production.view')->name('index');
        Route::get('/oee', [\App\Modules\Production\Http\Controllers\MaintenanceController::class, 'oee'])->middleware(['can:production.view', 'throttle:60,1,production-oee'])->name('oee');
        Route::post('/plans', [\App\Modules\Production\Http\Controllers\MaintenanceController::class, 'storePlan'])->middleware(['can:production.bom.manage', 'throttle:30,1,production-mp'])->name('plan_store');
        Route::post('/plans/{plan}/toggle', [\App\Modules\Production\Http\Controllers\MaintenanceController::class, 'togglePlan'])->whereNumber('plan')->middleware(['can:production.bom.manage', 'throttle:30,1,production-mp'])->name('plan_toggle');
        Route::post('/plans/{plan}/service', [\App\Modules\Production\Http\Controllers\MaintenanceController::class, 'service'])->whereNumber('plan')->middleware(['can:production.bom.manage', 'throttle:30,1,production-mp'])->name('service');
        Route::post('/breakdown', [\App\Modules\Production\Http\Controllers\MaintenanceController::class, 'breakdown'])->middleware(['can:production.order.manage', 'throttle:30,1,production-down'])->name('breakdown');
        Route::post('/downtime/{downtime}/repaired', [\App\Modules\Production\Http\Controllers\MaintenanceController::class, 'repaired'])->whereNumber('downtime')->middleware(['can:production.order.manage', 'throttle:30,1,production-down'])->name('repaired');
    });

    // ⭐ কাজের জায়গা (ধাপ ৪) — দেখা `production.view`, সাজানো BOM-এর চাবিতে (ধাপ আর হার একই লোক বসান)
    Route::prefix('work-centers')->name('workcenter.')->group(function () {
        Route::get('/', [WorkCenterController::class, 'index'])->middleware('can:production.view')->name('index');
        Route::get('/create', [WorkCenterController::class, 'create'])->middleware('can:production.bom.manage')->name('create');
        Route::post('/', [WorkCenterController::class, 'store'])->middleware(['can:production.bom.manage', 'throttle:60,1,production-wc'])->name('store');
        Route::get('/{center}/edit', [WorkCenterController::class, 'edit'])->whereNumber('center')->middleware('can:production.bom.manage')->name('edit');
        Route::put('/{center}', [WorkCenterController::class, 'update'])->whereNumber('center')->middleware(['can:production.bom.manage', 'throttle:60,1,production-wc'])->name('update');
        Route::post('/{center}/toggle', [WorkCenterController::class, 'toggle'])->whereNumber('center')->middleware(['can:production.bom.manage', 'throttle:30,1,production-wc'])->name('toggle');
    });

    // ⭐ ধারণক্ষমতার ক্যালেন্ডার (দ্বিতীয় ভাগ, কাজ ৩) — দেখা আর "কবে শেষ" `production.view`; বন্ধের দিন কাজের জায়গার চাবিতে
    Route::prefix('capacity')->name('capacity.')->group(function () {
        Route::get('/', [CapacityController::class, 'index'])->middleware('can:production.view')->name('index');
        Route::get('/schedule', [CapacityController::class, 'schedule'])->middleware('can:production.view')->name('schedule');
        Route::get('/estimate', [CapacityController::class, 'estimate'])->middleware(['can:production.view', 'throttle:120,1,production-cap-est'])->name('estimate');
        Route::post('/closed', [CapacityController::class, 'close'])->middleware(['can:production.bom.manage', 'throttle:30,1,production-cap'])->name('close');
        Route::delete('/closed/{closure}', [CapacityController::class, 'reopen'])->whereNumber('closure')->middleware(['can:production.bom.manage', 'throttle:30,1,production-cap'])->name('reopen');
    });

    // ⭐ দাম বদলালে কী হয় (দ্বিতীয় ভাগ) — কিছু লেখে না, GET; টাকার পাতা ([[CostController::whatIf()]])
    Route::get('/cost-what-if', [CostController::class, 'whatIf'])
        ->middleware(['can:production.view', 'can:inventory.cost.view', 'throttle:60,1,production-whatif'])->name('cost.whatif');

    // ⭐ MRP — কী কিনতে/বানাতে হবে (ধাপ ৩): দেখা `production.view`; এক চাপে বানানো আদেশের চাবিতে, কেনা ক্রয়ের চাবিতেও ([[PurchaseProposals::available()]])
    Route::prefix('mrp')->name('mrp.')->group(function () {
        Route::get('/', [MaterialPlanController::class, 'index'])->middleware('can:production.view')->name('index');
        Route::post('/make', [MaterialPlanController::class, 'make'])->middleware(['can:production.order.manage', 'throttle:10,1,production-mrp'])->name('make');
        Route::post('/buy', [MaterialPlanController::class, 'buy'])->middleware(['can:production.order.manage', 'throttle:10,1,production-mrp'])->name('buy');
    });

    // ⭐ মেঝের পর্দা (দ্বিতীয় ভাগ, কাজ ১) — লাইনের কর্মীর চাবি `production.floor`; প্রতিটা চাপ ছোট throttle-এ নিজের নামে
    Route::prefix('floor')->name('floor.')->middleware('can:production.floor')->group(function () {
        Route::get('/', [ShopFloorController::class, 'index'])->name('index');
        Route::get('/{center}', [ShopFloorController::class, 'show'])->whereNumber('center')->name('show');
        Route::middleware('throttle:120,1,production-floor')->group(function () {
            Route::post('/{center}/orders/{order}/start', [ShopFloorController::class, 'start'])->whereNumber(['center', 'order'])->name('start');
            Route::post('/{center}/orders/{order}/stop', [ShopFloorController::class, 'stop'])->whereNumber(['center', 'order'])->name('stop');
            Route::post('/{center}/orders/{order}/scan', [ShopFloorController::class, 'scan'])->whereNumber(['center', 'order'])->name('scan');
            Route::post('/{center}/orders/{order}/made', [ShopFloorController::class, 'made'])->whereNumber(['center', 'order'])->name('made');
            Route::post('/{center}/orders/{order}/scrap', [ShopFloorController::class, 'scrap'])->whereNumber(['center', 'order'])->name('scrap');
        });
    });

    Route::prefix('orders')->name('order.')->group(function () {
        Route::get('/', [ProductionOrderController::class, 'index'])->middleware('can:production.view')->name('index');
        Route::get('/create', [ProductionOrderController::class, 'create'])->middleware('can:production.order.manage')->name('create');
        Route::post('/', [ProductionOrderController::class, 'store'])->middleware(['can:production.order.manage', 'throttle:60,1,production-order'])->name('store');
        Route::get('/{order}', [ProductionOrderController::class, 'show'])->whereNumber('order')->middleware('can:production.view')->name('show');
        Route::get('/{order}/print', [ProductionOrderController::class, 'print'])->whereNumber('order')->middleware('can:production.view')->name('print');

        Route::middleware(['can:production.order.manage', 'throttle:60,1,production-order-step'])->group(function () {
            Route::post('/{order}/release', [ProductionOrderController::class, 'release'])->whereNumber('order')->name('release');
            Route::post('/{order}/issue', [ProductionOrderController::class, 'issue'])->whereNumber('order')->name('issue');
            Route::post('/{order}/time', [ProductionOrderController::class, 'time'])->whereNumber('order')->name('time');
            Route::post('/{order}/check', [ProductionOrderController::class, 'check'])->whereNumber('order')->name('check');
            Route::post('/{order}/scrap', [ProductionOrderController::class, 'scrap'])->whereNumber('order')->name('scrap');
            Route::post('/{order}/job-out', [ProductionOrderController::class, 'jobOut'])->whereNumber('order')->name('jobout');
            Route::post('/{order}/job/{job}/back', [ProductionOrderController::class, 'jobBack'])->whereNumber(['order', 'job'])->name('jobback');
            Route::post('/{order}/receive', [ProductionOrderController::class, 'receive'])->whereNumber('order')->name('receive');
            Route::post('/{order}/co-receive', [ProductionOrderController::class, 'coReceive'])->whereNumber('order')->name('coreceive');
            Route::post('/{order}/close', [ProductionOrderController::class, 'close'])->whereNumber('order')->name('close');
            Route::post('/{order}/cancel', [ProductionOrderController::class, 'cancel'])->whereNumber('order')->name('cancel');
        });
    });
});
