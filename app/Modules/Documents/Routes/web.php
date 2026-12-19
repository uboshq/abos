<?php

declare(strict_types=1);

use App\Modules\Documents\Http\Controllers\DocumentAdminController;
use App\Modules\Documents\Http\Controllers\DocumentAuditController;
use App\Modules\Documents\Http\Controllers\DocumentBinController;
use App\Modules\Documents\Http\Controllers\DocumentController;
use App\Modules\Documents\Http\Controllers\DocumentFavouriteController;
use App\Modules\Documents\Http\Controllers\DocumentFileController;
use App\Modules\Documents\Http\Controllers\DocumentGrantController;
use App\Modules\Documents\Http\Controllers\DocumentInboxController;
use App\Modules\Documents\Http\Controllers\DocumentIntelligenceController;
use App\Modules\Documents\Http\Controllers\DocumentLinkController;
use App\Modules\Documents\Http\Controllers\DocumentReportController;
use App\Modules\Documents\Http\Controllers\DocumentScanController;
use App\Modules\Documents\Http\Controllers\DocumentShareController;
use App\Modules\Documents\Http\Controllers\DocumentSignatureController;
use App\Modules\Documents\Http\Controllers\DocumentTemplateController;
use App\Modules\Documents\Http\Controllers\DocumentVersionController;
use App\Modules\Documents\Http\Controllers\DocumentWorkflowController;
use App\Modules\Documents\Http\Controllers\PlanController;
use App\Modules\Documents\Services\DocumentAdministration;
use App\Modules\Documents\Support\DocumentPlan;
use Illuminate\Support\Facades\Route;

/*
 * ডকুমেন্ট ম্যানেজমেন্ট — প্রথম ধাপের আসল পর্দা, বাকিগুলো পরিকল্পনার পাতা।
 *
 * ⓘ রুটের নাম `documents.` দিয়ে শুরু — [[ModuleServiceProvider]] নিজেই বসায়।
 * ⓘ গোটা দলের দরজা `documents.view`; প্রতিটা কাজের নিজের চাবি তার রুটে — কাগজ ছাড়া
 * কাজে অনুমতির নাম (`can:documents.upload`), কাগজের উপর কাজে পলিসি
 * (`can:download,document` → [[DocumentPolicy]])।
 *
 * ⛔ `{document}` আসে তিন দেয়াল পেরিয়ে ([[Document::resolveRouteBinding()]]): অন্য
 * কোম্পানি, অন্য শাখা বা না-দেখার গোপনীয়তা — তিনটাই ৪০৪, একই রকম।
 *
 * ⚠️ `{screen}` সবার শেষে আর কেবল পরিকল্পনার নামগুলো চেনে ([[DocumentPlan::SCREENS]]);
 * আসল পর্দার ঠিকানা (center, mine, recent, upload) ঐ তালিকায় আর নেই।
 */
Route::middleware(['auth', 'can:documents.view'])->prefix('documents')->group(function () {
    Route::get('/', [PlanController::class, 'dashboard'])->name('dashboard');

    Route::get('/center', [DocumentController::class, 'index'])->name('index');
    Route::get('/mine', [DocumentController::class, 'mine'])->name('mine');
    Route::get('/recent', [DocumentController::class, 'recent'])->name('recent');

    // ⭐ ইনবক্স আর প্রিয় — শেষ দুই পরিকল্পনার পাতা, আসল হল (নমুনা, মালিক "ok", ১ ডিসেম্বর ২০২৬)
    Route::get('/inbox', [DocumentInboxController::class, 'index'])->name('inbox');
    Route::get('/favourite', [DocumentController::class, 'favourite'])->name('favourite');

    // ⭐ দ্বিতীয় ধাপ (৯ অক্টোবর ২০২৬) — আর্কাইভ, রিসাইকেল বিন, বিস্তারিত খোঁজ, প্রশাসন
    Route::get('/archive', [DocumentController::class, 'archived'])->name('archived');
    Route::get('/search', [DocumentController::class, 'search'])->name('search');

    Route::get('/recycle', [DocumentController::class, 'bin'])->name('bin');

    // ⭐ তৃতীয় ধাপ — অনুমোদনের সারি (ইনবক্সে) আর মেয়াদ ও নবায়ন (§১০, §১২)
    Route::get('/approval', [DocumentWorkflowController::class, 'queue'])->name('approval');
    Route::get('/expiry', [DocumentController::class, 'expiry'])->name('expiry');

    // ⭐ চতুর্থ ধাপ — শেয়ার করা কাগজ আর সই কেন্দ্র (§১১, §১৪)
    Route::get('/shared', [DocumentController::class, 'shared'])->name('shared');
    Route::get('/signatures', [DocumentSignatureController::class, 'center'])->name('signatures');
    // ⓘ মোছা কাগজ সাধারণ `{document}` চেনে না — নিজের দরজা, পলিসি কন্ট্রোলারে (`restore`, `forceDelete`)
    Route::post('/recycle/{document}/restore', [DocumentBinController::class, 'restore'])
        ->whereNumber('document')->middleware('can:documents.restore')->name('bin.restore');
    Route::delete('/recycle/{document}', [DocumentBinController::class, 'purge'])
        ->whereNumber('document')->middleware('can:documents.purge')->name('bin.purge');

    Route::middleware('can:documents.admin')->prefix('/admin')->group(function () {
        Route::get('/', [DocumentAdminController::class, 'show'])->name('admin');
        Route::post('/{kind}', [DocumentAdminController::class, 'store'])
            ->whereIn('kind', DocumentAdministration::KINDS)->name('admin.store');
        Route::post('/{kind}/{id}/toggle', [DocumentAdminController::class, 'toggle'])
            ->whereIn('kind', DocumentAdministration::KINDS)->whereNumber('id')->name('admin.toggle');
    });

    // ⭐ পঞ্চম ধাপ — স্ক্যান ও OCR (§৭); লেখা পড়া ব্রাউজারে, এখানে কেবল জমা আর তথ্যের প্রস্তাব
    Route::get('/scan', [DocumentScanController::class, 'create'])
        ->middleware('can:documents.upload')->name('scan');
    Route::post('/scan', [DocumentScanController::class, 'store'])
        ->middleware('can:documents.upload')->name('scan.store');
    // ⛔ গতির সীমা — প্রতিটা ডাকে গ্রাহক আর সরবরাহকারীর হাজারো সারি পড়া হয়; সীমা ছাড়া সার্ভার বসিয়ে দেওয়ার সহজ পথ (documents রিভিউ ⚠️৮)
    Route::post('/ocr/fields', [DocumentScanController::class, 'fields'])->middleware('throttle:30,1,documents.ocr.fields')->name('ocr.fields');

    // ⭐ সপ্তম ধাপ — ছাঁচ আর সম্পাদক (§২), অডিট ট্রেইল (§১৮)
    Route::get('/templates', [DocumentTemplateController::class, 'index'])->name('templates');
    Route::middleware('can:documents.templates')->group(function () {
        Route::get('/templates/new', [DocumentTemplateController::class, 'editor'])->name('templates.create');
        Route::post('/templates', [DocumentTemplateController::class, 'store'])->name('templates.store');
        Route::get('/templates/{template}/edit', [DocumentTemplateController::class, 'editor'])
            ->whereNumber('template')->name('templates.edit');
        Route::put('/templates/{template}', [DocumentTemplateController::class, 'update'])
            ->whereNumber('template')->name('templates.update');
    });
    Route::middleware('can:documents.upload')->group(function () {
        Route::get('/templates/{template}/fill', [DocumentTemplateController::class, 'fill'])
            ->whereNumber('template')->name('templates.fill');
        Route::post('/templates/{template}/generate', [DocumentTemplateController::class, 'generate'])
            ->whereNumber('template')->name('templates.generate');
    });
    Route::get('/audit', [DocumentAuditController::class, 'trail'])->name('audit');

    // ⭐ সপ্তম ধাপ — রিপোর্ট (§১৭); চাবি কন্ট্রোলারে (`documents.report`)
    Route::get('/reports', [DocumentReportController::class, 'center'])->name('reports');
    Route::get('/reports/{slug}', [DocumentReportController::class, 'show'])->name('report.show');

    // ⭐ ষষ্ঠ ধাপ — Document Intelligence (ABE), নিয়মে (§৮)
    Route::get('/intelligence', [DocumentIntelligenceController::class, 'workbench'])->name('intelligence');

    Route::get('/upload', [DocumentController::class, 'create'])
        ->middleware('can:documents.upload')->name('create');
    Route::post('/upload', [DocumentController::class, 'store'])
        ->middleware('can:documents.upload')->name('store');

    Route::prefix('/{document}')->whereNumber('document')->group(function () {
        Route::get('/', [DocumentController::class, 'show'])
            ->middleware('can:view,document')->name('show');
        // ⭐ ★ প্রিয়তে যোগ/বাদ — যিনি দেখতে পান কেবল তিনিই
        Route::post('/favourite', DocumentFavouriteController::class)
            ->middleware('can:view,document')->name('favourite.toggle');
        Route::get('/edit', [DocumentController::class, 'edit'])
            ->middleware('can:update,document')->name('edit');
        Route::put('/', [DocumentController::class, 'update'])
            ->middleware('can:update,document')->name('update');
        Route::delete('/', [DocumentController::class, 'destroy'])
            ->middleware('can:delete,document')->name('destroy');

        Route::post('/submit', [DocumentWorkflowController::class, 'submit'])
            ->middleware('can:submit,document')->name('submit');
        Route::post('/withdraw', [DocumentWorkflowController::class, 'withdraw'])
            ->middleware('can:submit,document')->name('withdraw');
        Route::post('/publish', [DocumentWorkflowController::class, 'publish'])
            ->middleware('can:publish,document')->name('publish');

        Route::post('/archive', [DocumentController::class, 'archive'])
            ->middleware('can:archive,document')->name('archive');
        Route::post('/unarchive', [DocumentController::class, 'unarchive'])
            ->middleware('can:unarchive,document')->name('unarchive');

        Route::get('/preview', [DocumentFileController::class, 'preview'])
            ->middleware('can:view,document')->name('preview');
        Route::get('/download', [DocumentFileController::class, 'download'])
            ->middleware('can:download,document')->name('download');
        Route::get('/print', [DocumentFileController::class, 'print'])
            ->middleware('can:print,document')->name('print');

        // ⭐ কাগজ-ধরে অধিকার (§১৩) — ⓘ scopeBindings: অধিকারটা এই কাগজেরই
        Route::post('/access', [DocumentGrantController::class, 'store'])
            ->middleware('can:grant,document')->name('grant.store');
        Route::delete('/access/{grant}', [DocumentGrantController::class, 'destroy'])
            ->whereNumber('grant')->scopeBindings()
            ->middleware('can:grant,document')->name('grant.destroy');

        // ⭐ শেয়ার, সই আর সম্পর্ক (§১১, §১৪, §১৫) — ⓘ scopeBindings: সই আর জোড়া এই কাগজেরই
        Route::post('/share', [DocumentShareController::class, 'store'])
            ->middleware('can:share,document')->name('share.store');
        Route::post('/signatures', [DocumentSignatureController::class, 'request'])
            ->middleware('can:requestSignature,document')->name('signature.request');
        Route::post('/signatures/{signature}/verify', [DocumentSignatureController::class, 'verify'])
            ->whereNumber('signature')->scopeBindings()
            ->middleware('can:view,document')->name('signature.verify');
        Route::post('/links', [DocumentLinkController::class, 'store'])
            ->middleware('can:link,document')->name('link.store');
        Route::delete('/links/{link}', [DocumentLinkController::class, 'destroy'])
            ->whereNumber('link')->scopeBindings()
            ->middleware('can:link,document')->name('link.destroy');

        Route::post('/classify', [DocumentIntelligenceController::class, 'apply'])
            ->middleware('can:update,document')->name('classify');

        Route::post('/versions/{version}/ocr', [DocumentScanController::class, 'saveText'])
            ->whereNumber('version')->scopeBindings()
            ->middleware('can:ocr,document')->name('version.ocr');

        Route::post('/versions', [DocumentVersionController::class, 'store'])
            ->middleware('can:addVersion,document')->name('version.store');

        // ⓘ scopeBindings — ভার্সনটা ঐ কাগজেরই হতে হবে, অন্য কাগজের id দিলে ৪০৪
        Route::get('/versions/{version}/download', [DocumentFileController::class, 'version'])
            ->whereNumber('version')->scopeBindings()
            ->middleware('can:download,document')->name('version.download');
        Route::post('/versions/{version}/restore', [DocumentVersionController::class, 'restore'])
            ->whereNumber('version')->scopeBindings()
            ->middleware('can:restoreVersion,document')->name('version.restore');
    });

    // ⓘ সব পর্দা আসল হয়ে গেলে (১ ডিসেম্বর ২০২৬, ইনবক্স আর প্রিয়) তালিকা খালি — তখন এই দরজাই নেই, ফাঁকা নামে কিছু খোলে না
    if (DocumentPlan::screenSlugs() !== []) {
        Route::get('/{screen}', [PlanController::class, 'show'])
            ->whereIn('screen', DocumentPlan::screenSlugs())
            ->name('screen');
    }
});
