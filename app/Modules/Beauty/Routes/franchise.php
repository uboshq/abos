<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\Franchise\AgreementController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি — ফ্র্যাঞ্চাইজ, কমিশন, রোস্টার, একাডেমি (Service Mgt-এর ভাগ); নামের আগে "beauty." ModuleServiceProvider বসায়।
 */
Route::middleware('auth')->prefix('beauty/franchise')->name('franchise.')->group(function () {
    Route::get('/', [AgreementController::class, 'index'])->name('index');
    Route::get('/create', [AgreementController::class, 'create'])->name('create');
    Route::post('/', [AgreementController::class, 'store'])->name('store');
    Route::get('/{agreement}', [AgreementController::class, 'show'])->whereNumber('agreement')->name('show');
    Route::post('/{agreement}/disclose', [AgreementController::class, 'disclose'])->whereNumber('agreement')->name('disclose');
    Route::post('/{agreement}/disclosures/{disclosure}/acknowledge', [AgreementController::class, 'acknowledge'])->whereNumber(['agreement', 'disclosure'])->name('acknowledge');
    Route::post('/{agreement}/sign', [AgreementController::class, 'sign'])->whereNumber('agreement')->name('sign');
    Route::post('/{agreement}/end', [AgreementController::class, 'end'])->whereNumber('agreement')->name('end');
    Route::post('/{agreement}/royalty', [AgreementController::class, 'run'])->whereNumber('agreement')->name('run');
    Route::post('/{agreement}/royalty/{run}/approve', [AgreementController::class, 'approve'])->whereNumber(['agreement', 'run'])->name('approve');
    Route::post('/{agreement}/royalty/{run}/invoice', [AgreementController::class, 'invoice'])->whereNumber(['agreement', 'run'])->name('invoice');
    // ⭐ ক্রস-রিডেম্পশন, মান-পরিদর্শন, রয়্যালটির বিবরণী ([[FranchiseOpsController]])
    $o = \App\Modules\Beauty\Http\Controllers\Franchise\FranchiseOpsController::class;
    Route::get('/{agreement}/royalty/{run}/statement', [$o, 'royaltyStatement'])->whereNumber(['agreement', 'run'])->name('royalty.statement');
    Route::get('/redemptions', [$o, 'redemptions'])->name('redemptions');
    Route::post('/redemptions', [$o, 'redeem'])->name('redemptions.store');
    Route::post('/redemptions/settle', [$o, 'settle'])->name('redemptions.settle');
    Route::get('/redemptions/statements/{statement}', [$o, 'redemptionStatement'])->where('statement', 'XR-[0-9]{6}-[0-9]+-[0-9]+')->name('redemptions.statement');
    Route::get('/inspections', [$o, 'inspectionsIndex'])->name('inspections');
    Route::post('/inspections/checklists', [$o, 'storeChecklist'])->name('checklists.store');
    Route::post('/inspections/checklists/{checklist}/toggle', [$o, 'toggleChecklist'])->whereNumber('checklist')->name('checklists.toggle');
    Route::get('/inspections/new', [$o, 'createInspection'])->name('inspections.create');
    Route::post('/inspections', [$o, 'storeInspection'])->name('inspections.store');
    Route::get('/inspections/{inspection}', [$o, 'inspection'])->whereNumber('inspection')->name('inspection');
});

/*
 * ⭐ বিউটি — কমিশন: মাসের সারাংশ, মাস বন্ধ, অনুমোদন, কর্মীর বিবরণী (view_own নিজের), ফ্রিল্যান্সের নিষ্পত্তি, পরিকল্পনা ও হার।
 */
Route::middleware('auth')->prefix('beauty/commission')->name('commission.')->group(function () {
    $c = \App\Modules\Beauty\Http\Controllers\Commission\CommissionController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::post('/close', [$c, 'close'])->name('close');
    Route::post('/approve', [$c, 'approve'])->name('approve');
    Route::get('/people/{professional}', [$c, 'statement'])->whereNumber('professional')->name('statement');
    Route::post('/people/{professional}/settle', [$c, 'settle'])->whereNumber('professional')->name('settle');
    Route::post('/people/{professional}/rent', [$c, 'collectRent'])->whereNumber('professional')->name('rent');
    Route::get('/plans', [$c, 'plans'])->name('plans');
    Route::post('/plans', [$c, 'storePlan'])->name('plans.store');
    Route::post('/plans/{plan}', [$c, 'updatePlan'])->whereNumber('plan')->name('plans.update');
    Route::post('/terms', [$c, 'storeTerms'])->name('terms');
});

/*
 * ⭐ বিউটি — রোস্টার: শাখার সপ্তাহ, শিফট বসানো/তোলা, বদলি, আগের সপ্তাহ নকল ([[RotaEngine]])।
 */
Route::middleware('auth')->prefix('beauty/rota')->name('rota.')->group(function () {
    $c = \App\Modules\Beauty\Http\Controllers\Rota\RotaController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::post('/shift', [$c, 'save'])->name('save');
    Route::post('/shift/remove', [$c, 'remove'])->name('remove');
    Route::post('/copy', [$c, 'copy'])->name('copy');
    // ⭐ রোস্টার বনাম HR-এর হাজিরা (§13-58)
    Route::get('/attendance', \App\Modules\Beauty\Http\Controllers\Rota\RotaAttendanceController::class)->name('attendance');
});

/*
 * ⭐ বিউটি — একাডেমি: ব্যাচ, কোর্স, ভর্তি, কিস্তি, হাজিরা, সার্টিফিকেট ([[EnrolmentEngine]])।
 */
Route::middleware('auth')->prefix('beauty/academy')->name('academy.')->group(function () {
    $c = \App\Modules\Beauty\Http\Controllers\Academy\AcademyController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::get('/courses', [$c, 'courses'])->name('courses');
    Route::post('/courses', [$c, 'storeCourse'])->name('courses.store');
    Route::post('/batches', [$c, 'storeBatch'])->name('batches.store');
    Route::get('/batches/{batch:public_id}', [$c, 'batch'])->name('batch');
    Route::post('/batches/{batch:public_id}/enrol', [$c, 'enrol'])->name('enrol');
    Route::post('/batches/{batch:public_id}/attendance', [$c, 'attendance'])->name('attendance');
    Route::post('/batches/{batch:public_id}/start', [$c, 'start'])->name('start');
    Route::post('/batches/{batch:public_id}/close', [$c, 'close'])->name('close');
    Route::post('/batches/{batch:public_id}/enrolments/{enrolment:public_id}/pay', [$c, 'pay'])->name('pay');
    Route::post('/batches/{batch:public_id}/enrolments/{enrolment:public_id}/certify', [$c, 'certify'])->name('certify');
    Route::post('/batches/{batch:public_id}/enrolments/{enrolment:public_id}/drop', [$c, 'drop'])->name('drop');
    Route::post('/batches/{batch:public_id}/enrolments/{enrolment:public_id}/refund', [$c, 'refund'])->name('refund');
    Route::post('/batches/{batch:public_id}/enrolments/{enrolment:public_id}/forfeit', [$c, 'forfeit'])->name('forfeit');
    Route::get('/batches/{batch:public_id}/enrolments/{enrolment:public_id}/certificate', [$c, 'certificate'])->name('certificate');
});
