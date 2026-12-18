<?php

declare(strict_types=1);

use App\Modules\Service\Http\Controllers\AbandonedController;
use App\Modules\Service\Http\Controllers\BoardController;
use App\Modules\Service\Http\Controllers\BookingController;
use App\Modules\Service\Http\Controllers\ContractController;
use App\Modules\Service\Http\Controllers\FieldVisitController;
use App\Modules\Service\Http\Controllers\JobActionController;
use App\Modules\Service\Http\Controllers\JobBillingController;
use App\Modules\Service\Http\Controllers\JobCardController;
use App\Modules\Service\Http\Controllers\JobLogisticsController;
use App\Modules\Service\Http\Controllers\LoanerController;
use App\Modules\Service\Http\Controllers\PriceItemController;
use App\Modules\Service\Http\Controllers\ReportController;
use App\Modules\Service\Http\Controllers\SettingsController;
use App\Modules\Service\Http\Controllers\RmaController;
use App\Modules\Service\Http\Controllers\TechnicianController;
use App\Modules\Service\Http\Controllers\TrackController;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use Illuminate\Support\Facades\Route;

/*
 * সার্ভিস ম্যানেজমেন্টের রুট — ModuleServiceProvider নিবন্ধন করে, নামের উপসর্গ "service." নিজে বসে।
 * ⓘ বাকি পর্দা module.php-তে `planned` — তাদের রুট নেই, আর থাকা উচিতও নয় ([[ModuleMenuTest]])।
 */
Route::middleware('auth')->prefix('service')->group(function () {
    // ⭐ ১৮ ডিসেম্বর — অনলাইনের অনুরোধ ([[BookingController]])
    Route::prefix('bookings')->name('booking.')->group(function () {
        Route::get('/', [BookingController::class, 'index'])->name('index');
        Route::post('/{booking}/accept', [BookingController::class, 'accept'])->whereNumber('booking')->name('accept');
        Route::post('/{booking}/decline', [BookingController::class, 'decline'])->whereNumber('booking')->name('decline');
    });
    // ⭐ ফাঁক ৮৬ — যন্ত্র ছাড়া দ্রুত এস্টিমেট
    // ⭐ ফাঁক ১১২ — চুরি/হারানো যন্ত্রের তালিকা
    Route::get('/blocked', [\App\Modules\Service\Http\Controllers\BlockedDeviceController::class, 'index'])->name('blocked.index');
    Route::post('/blocked', [\App\Modules\Service\Http\Controllers\BlockedDeviceController::class, 'store'])->name('blocked.store');
    // ⭐ ফাঁক ১২৪ — গ্রাহকের সতর্কতা
    Route::get('/flags', [\App\Modules\Service\Http\Controllers\CustomerFlagController::class, 'index'])->name('flags.index');
    Route::delete('/flags/{flag}', [\App\Modules\Service\Http\Controllers\CustomerFlagController::class, 'destroy'])->whereNumber('flag')->name('flags.destroy');
    Route::delete('/blocked/{device}', [\App\Modules\Service\Http\Controllers\BlockedDeviceController::class, 'destroy'])->whereNumber('device')->name('blocked.destroy');
    // ⭐ ফাঁক ১০৮ — রিকল/প্রচারের SMS
    // ⭐ ফাঁক ১০৯ — আগে কেনা সার্ভিস প্যাকেজ
    Route::get('/packages', [\App\Modules\Service\Http\Controllers\PackageController::class, 'index'])->name('package.index');
    Route::post('/packages', [\App\Modules\Service\Http\Controllers\PackageController::class, 'store'])->name('package.store');
    Route::post('/packages/sell', [\App\Modules\Service\Http\Controllers\PackageController::class, 'sell'])->middleware('throttle:30,1')->name('package.sell');
    Route::get('/recalls', [\App\Modules\Service\Http\Controllers\RecallController::class, 'index'])->name('recall.index');
    Route::post('/recalls', [\App\Modules\Service\Http\Controllers\RecallController::class, 'store'])->middleware('throttle:10,1')->name('recall.store');
    Route::prefix('estimates')->name('estimate.')->group(function () {
        $c = \App\Modules\Service\Http\Controllers\EstimateController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/create', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->name('store');
        Route::get('/{estimate}', [$c, 'show'])->whereNumber('estimate')->name('show');
        Route::get('/{estimate}/print', [$c, 'print'])->whereNumber('estimate')->name('print');
        Route::post('/{estimate}/convert', [$c, 'convert'])->whereNumber('estimate')->name('convert');
    });
    // ⭐ ফাঁক ১০৫ — অপেক্ষার ঘরের টিভি পর্দা (কাজ দেখার চাবি)
    Route::get('/queue-screen', [\App\Modules\Service\Http\Controllers\QueueScreenController::class, 'open'])
        ->middleware('can:viewAny,'.\App\Modules\Service\Models\JobCard::class)->name('queue.screen');
    Route::prefix('jobs')->name('job.')->group(function () {
        Route::get('/', [JobCardController::class, 'index'])->name('index');
        Route::get('/export', [JobCardController::class, 'export'])->name('export'); // ⭐ ফাঁক ৯৭
        // ⭐ ফাঁক ৮২ — বাছা কাজগুলোয় একসাথে (প্রতিটার অনুমতি ভেতরে আলাদা দেখা হয়)
        Route::post('/bulk', \App\Modules\Service\Http\Controllers\JobBulkController::class)->middleware('can:viewAny,'.\App\Modules\Service\Models\JobCard::class)->name('bulk');
        Route::get('/create', [JobCardController::class, 'create'])->name('create');
        Route::get('/scan', [JobCardController::class, 'scan'])->name('scan'); // ⭐ ফাঁক ১০২ — ট্যাগের বারকোড স্ক্যান
        Route::post('/', [JobCardController::class, 'store'])->name('store');
        Route::get('/{job}', [JobCardController::class, 'show'])->whereNumber('job')->name('show');
        Route::post('/{job}/passcode', [JobCardController::class, 'passcode'])->whereNumber('job')->name('passcode');
        Route::get('/{job}/slip', [JobCardController::class, 'slip'])->whereNumber('job')->name('slip');
        Route::get('/{job}/tag', [JobCardController::class, 'tag'])->whereNumber('job')->name('tag');
        // ⭐ ফাঁক ৯২ — এই কাজের গ্রাহকের সব যন্ত্র
        Route::get('/{job}/devices', \App\Modules\Service\Http\Controllers\CustomerDevicesController::class)->whereNumber('job')->name('devices');
        // ⭐ ফাঁক ৯ — মেরামতের প্রতিবেদন (প্রস্তুত বা হাতে দেওয়া কাজের)
        Route::get('/{job}/history', [JobCardController::class, 'history'])->whereNumber('job')->name('history'); // ⭐ ফাঁক ৫৬
        Route::get('/{job}/report', [JobCardController::class, 'report'])->whereNumber('job')->name('report');
        // ⭐ ফাঁক ৫১ — গ্রাহকের জন্য কোটেশন
        Route::get('/{job}/quote', [JobCardController::class, 'quote'])->whereNumber('job')->name('quote.print');

        // ⭐ S3 — কাজের ধারা ([[JobWorkflow]])
        Route::post('/{job}/move', [JobActionController::class, 'move'])->whereNumber('job')->name('move');
        Route::post('/{job}/used', [JobActionController::class, 'used'])->whereNumber('job')->name('used');
        Route::post('/{job}/note', [JobActionController::class, 'note'])->whereNumber('job')->name('note'); // ⭐ ফাঁক ৮৭
        Route::post('/{job}/special-order', [JobActionController::class, 'specialOrder'])->whereNumber('job')->name('special_order'); // ⭐ ফাঁক ৮৩
        // ⭐ ফাঁক ৭১ — নষ্ট/DOA যন্ত্রাংশ সরবরাহকারীর কাছে ফেরত
        // ⭐ ফাঁক ১০৯ — প্যাকেজের একবার ব্যবহার, আর বিলের আগে ফেরানো
        Route::post('/{job}/packages', [\App\Modules\Service\Http\Controllers\PackageController::class, 'use'])->whereNumber('job')->name('package.use');
        Route::post('/{job}/packages/{use}/reverse', [\App\Modules\Service\Http\Controllers\PackageController::class, 'reverse'])->whereNumber('job')->whereNumber('use')->name('package.reverse');
        Route::post('/{job}/part-returns', [\App\Modules\Service\Http\Controllers\PartReturnController::class, 'store'])->whereNumber('job')->name('part_return');
        Route::post('/{job}/assign', [JobActionController::class, 'assign'])->whereNumber('job')->name('assign');
        Route::post('/{job}/quote', [JobActionController::class, 'quote'])->whereNumber('job')->name('quote');
        Route::post('/{job}/consent', [JobActionController::class, 'consent'])->whereNumber('job')->name('consent');
        Route::post('/{job}/hold', [JobActionController::class, 'hold'])->whereNumber('job')->name('hold');
        Route::post('/{job}/resend-ready', [JobActionController::class, 'resendReady'])->whereNumber('job')->name('resend_ready'); // ⭐ ফাঁক ১৯৮
        Route::post('/{job}/sms-locale', [JobActionController::class, 'smsLocale'])->whereNumber('job')->name('sms_locale');
        Route::post('/{job}/express', [JobActionController::class, 'express'])->whereNumber('job')->name('express');
        Route::post('/{job}/transfer', [JobActionController::class, 'transfer'])->whereNumber('job')->name('transfer');
        Route::post('/{job}/promise', [JobActionController::class, 'promise'])->whereNumber('job')->name('promise');
        Route::post('/{job}/clock', [JobActionController::class, 'clock'])->whereNumber('job')->name('clock');
        // ⭐ ফাঁক ১০৭ — সহকারী টেকনিশিয়ান আর তাঁর ঘড়ি
        Route::post('/{job}/helper', [JobActionController::class, 'helper'])->whereNumber('job')->name('helper');
        Route::post('/{job}/helper/{helper}/clock', [JobActionController::class, 'helperClock'])->whereNumber(['job', 'helper'])->name('helper.clock');
        Route::post('/{job}/sublet', [JobActionController::class, 'sublet'])->whereNumber('job')->name('sublet'); // ⭐ ফাঁক ১১১
        Route::post('/{job}/goodwill', [JobActionController::class, 'goodwill'])->whereNumber('job')->name('goodwill'); // ⭐ ফাঁক ১৪৩
        Route::post('/{job}/sublet/{sublet}/back', [JobActionController::class, 'subletBack'])->whereNumber(['job', 'sublet'])->name('sublet.back');
        Route::post('/{job}/bin', [JobActionController::class, 'bin'])->whereNumber('job')->name('bin'); // ⭐ ফাঁক ১০২
        Route::post('/{job}/customer-po', [JobActionController::class, 'customerPo'])->whereNumber('job')->name('customer_po'); // ⭐ ফাঁক ২৩৩
        Route::post('/{job}/part-quotes', [\App\Modules\Service\Http\Controllers\PartQuoteController::class, 'store'])->whereNumber('job')->name('part_quote'); // ⭐ ফাঁক ১৪২
        Route::post('/{job}/part-quotes/{quote}/choose', [\App\Modules\Service\Http\Controllers\PartQuoteController::class, 'choose'])->whereNumber('job')->whereNumber('quote')->name('part_quote.choose');
        Route::post('/{job}/remote', [JobActionController::class, 'remote'])->whereNumber('job')->name('remote'); // ⭐ ফাঁক ১৫০
        Route::post('/{job}/insurance', [\App\Modules\Service\Http\Controllers\InsuranceClaimController::class, 'save'])->whereNumber('job')->name('insurance'); // ⭐ ফাঁক ১৫৮
        Route::post('/{job}/battery', [JobActionController::class, 'battery'])->whereNumber('job')->name('battery'); // ⭐ ফাঁক ১৩৮
        Route::post('/{job}/seal', [JobActionController::class, 'seal'])->whereNumber('job')->name('seal'); // ⭐ ফাঁক ১৩৬
        Route::post('/{job}/merge', [\App\Modules\Service\Http\Controllers\JobMergeController::class, 'store'])->whereNumber('job')->name('merge'); // ⭐ ফাঁক ১৩৪
        Route::post('/{job}/watch', [\App\Modules\Service\Http\Controllers\JobWatchController::class, 'toggle'])->whereNumber('job')->name('watch'); // ⭐ ফাঁক ১৮৯
        Route::post('/{job}/step', [\App\Modules\Service\Http\Controllers\JobStepController::class, 'store'])->whereNumber('job')->name('step'); // ⭐ ফাঁক ১৭১
        Route::post('/{job}/step/{step}/toggle', [\App\Modules\Service\Http\Controllers\JobStepController::class, 'toggle'])->whereNumber('job')->whereNumber('step')->name('step.toggle'); // ⭐ ফাঁক ১৭১
        Route::post('/{job}/steps/template', [\App\Modules\Service\Http\Controllers\JobStepController::class, 'template'])->whereNumber('job')->name('step.template'); // ⭐ ফাঁক ১৭২
        Route::post('/{job}/contact', [\App\Modules\Service\Http\Controllers\JobContactController::class, 'store'])->whereNumber('job')->name('contact'); // ⭐ ফাঁক ১৩২
        Route::post('/{job}/flag', [\App\Modules\Service\Http\Controllers\CustomerFlagController::class, 'store'])->whereNumber('job')->name('flag'); // ⭐ ফাঁক ১২৪
        Route::post('/{job}/wipe', [JobActionController::class, 'wipe'])->whereNumber('job')->name('wipe'); // ⭐ ফাঁক ১১৬
        Route::post('/{job}/progress', [JobActionController::class, 'progress'])->whereNumber('job')->name('progress'); // ⭐ ফাঁক ১১৮
        Route::get('/{job}/wipe-certificate', [JobCardController::class, 'wipeCertificate'])->whereNumber('job')->name('wipe.print');
        Route::get('/{job}/warranty-card', [JobCardController::class, 'warrantyCard'])->whereNumber('job')->name('warranty.print'); // ⭐ ফাঁক ১২৬
        Route::get('/{job}/ber-letter', [JobCardController::class, 'berLetter'])->whereNumber('job')->name('ber.print'); // ⭐ ফাঁক ১৫১
        Route::post('/{job}/ber', [JobActionController::class, 'ber'])->whereNumber('job')->name('ber');
        Route::post('/{job}/labels', [JobActionController::class, 'labels'])->whereNumber('job')->name('labels'); // ⭐ ফাঁক ১৫৩
        Route::post('/{job}/comeback-reason', [JobActionController::class, 'comebackReason'])->whereNumber('job')->name('comeback_reason'); // ⭐ ফাঁক ৭৪

        // ⭐ S4 — ব্র্যান্ডে পাঠানো আর দাবি ([[RmaDesk]])
        Route::post('/{job}/rma', [RmaController::class, 'send'])->whereNumber('job')->name('rma.send');
        Route::post('/{job}/rma/back', [RmaController::class, 'receive'])->whereNumber('job')->name('rma.back');
        Route::post('/{job}/claim', [RmaController::class, 'claim'])->whereNumber('job')->name('claim');
        // ⭐ S4 — কাউন্টারের বিল আর হাতে দেওয়া
        Route::post('/{job}/bill', [JobBillingController::class, 'bill'])->whereNumber('job')->name('bill');
        Route::post('/{job}/deliver', [JobBillingController::class, 'deliver'])->whereNumber('job')->name('deliver');
        Route::post('/{job}/parts', [JobBillingController::class, 'parts'])->whereNumber('job')->name('parts');
        Route::post('/{job}/exchange', [JobBillingController::class, 'exchange'])->whereNumber('job')->name('exchange'); // ⭐ ফাঁক ১১৪
        // ⭐ S6 — লোনার আর আনা-নেওয়া
        Route::post('/{job}/loaner', [JobLogisticsController::class, 'lend'])->whereNumber('job')->name('loaner.lend');
        Route::post('/{job}/loaner/back', [JobLogisticsController::class, 'takeBack'])->whereNumber('job')->name('loaner.back');
        Route::post('/{job}/trip', [JobLogisticsController::class, 'plan'])->whereNumber('job')->name('trip');
    });

    Route::get('/rma', [RmaController::class, 'index'])->name('rma.index');
    Route::get('/claims', [RmaController::class, 'claims'])->name('claim.index');
    Route::post('/claims/book', [RmaController::class, 'book'])->name('claim.book'); // ⭐ ফাঁক ২০১
    Route::get('/parts', [RmaController::class, 'parts'])->name('parts.index');
    Route::post('/parts/asks/{event}/done', [RmaController::class, 'askDone'])->whereNumber('event')->name('parts.ask.done');
    // ⭐ S5 — পড়ে থাকা যন্ত্র
    Route::get('/abandoned', [AbandonedController::class, 'index'])->name('abandoned.index');
    Route::post('/abandoned/{job}', [AbandonedController::class, 'mark'])->whereNumber('job')->name('abandoned.mark');
    // ⭐ ফাঁক ৬৯ — পরিত্যক্ত যন্ত্র পুরনো মাল হিসেবে মজুদে
    Route::get('/abandoned/{job}/stock', [AbandonedController::class, 'stockForm'])->whereNumber('job')->name('abandoned.stock_form');
    Route::post('/abandoned/{job}/stock', [AbandonedController::class, 'stock'])->whereNumber('job')->name('abandoned.stock');

    Route::get('/board', BoardController::class)->name('board');
    Route::get('/pick-list', \App\Modules\Service\Http\Controllers\PickListController::class)->name('picklist'); // ⭐ ফাঁক ১৯১
    Route::get('/today', \App\Modules\Service\Http\Controllers\TodayController::class)->name('today'); // ⭐ ফাঁক ১৮৬
    Route::get('/unbilled', \App\Modules\Service\Http\Controllers\UnbilledController::class)->name('unbilled'); // ⭐ ফাঁক ২০২
    Route::get('/part-returns', \App\Modules\Service\Http\Controllers\PartReturnListController::class)->name('part_returns'); // ⭐ ফাঁক ২০৪
    Route::post('/part-returns/{partReturn}/replaced', [\App\Modules\Service\Http\Controllers\PartReturnListController::class, 'replaced'])->name('part_returns.replaced');
    Route::get('/books-match', \App\Modules\Service\Http\Controllers\BooksMatchController::class)->name('books'); // ⭐ ফাঁক ২০৫, ২০৬
    Route::get('/costs', \App\Modules\Service\Http\Controllers\CostBookingController::class)->name('costs'); // ⭐ ফাঁক ২০৭, ২০৮
    Route::post('/costs/book', [\App\Modules\Service\Http\Controllers\CostBookingController::class, 'book'])->name('costs.book');
    Route::get('/van-shrinkage', \App\Modules\Service\Http\Controllers\VanShrinkageController::class)->name('van_shrinkage'); // ⭐ ফাঁক ২০৯
    Route::get('/loose-ends', \App\Modules\Service\Http\Controllers\LooseEndsController::class)->name('loose_ends'); // ⭐ ফাঁক ২১০–২১২
    Route::post('/loose-ends/{job}/release', [\App\Modules\Service\Http\Controllers\LooseEndsController::class, 'release'])->whereNumber('job')->name('loose_ends.release'); // ⭐ ফাঁক ২১৩
    Route::get('/month-end', \App\Modules\Service\Http\Controllers\MonthEndController::class)->name('month_end'); // ⭐ ফাঁক ২১৫
    // ⭐ ফাঁক ১৫ — অনেক যন্ত্র একসাথে জমা ([[BatchIntakeController]])
    Route::get('/batch/create', [\App\Modules\Service\Http\Controllers\BatchIntakeController::class, 'create'])->name('batch.create');
    Route::post('/batch', [\App\Modules\Service\Http\Controllers\BatchIntakeController::class, 'store'])->name('batch.store');
    Route::get('/batch/{ref}', [\App\Modules\Service\Http\Controllers\BatchIntakeController::class, 'show'])->name('batch.show');
    Route::post('/batch/{ref}/handover', [\App\Modules\Service\Http\Controllers\BatchIntakeController::class, 'handover'])->name('batch.handover');
    // ⭐ টেকনিশিয়ানের হাতের পর্দা — ফোনে ([[MyJobsController]])
    Route::get('/contacts-due', [\App\Modules\Service\Http\Controllers\JobContactController::class, 'due'])->name('contacts.due'); // ⭐ ফাঁক ১৩২
    Route::get('/my', [\App\Modules\Service\Http\Controllers\MyJobsController::class, 'index'])->name('my.index');
    Route::post('/my/{job}/photo', [\App\Modules\Service\Http\Controllers\MyJobsController::class, 'photo'])->whereNumber('job')->name('my.photo');
    Route::post('/my/next', [\App\Modules\Service\Http\Controllers\MyJobsController::class, 'next'])->name('my.next'); // ⭐ ফাঁক ১৯২
    Route::post('/my/{job}/take', [\App\Modules\Service\Http\Controllers\MyJobsController::class, 'take'])->whereNumber('job')->name('my.take'); // ⭐ ফাঁক ৭২
    Route::post('/my/{job}/call', [\App\Modules\Service\Http\Controllers\MyJobsController::class, 'askCall'])->whereNumber('job')->name('my.call'); // ⭐ ফাঁক ১৯৪
    Route::post('/my/{job}/part', [\App\Modules\Service\Http\Controllers\MyJobsController::class, 'askPart'])->whereNumber('job')->name('my.part');

    // ⭐ S6 — সেবা চুক্তি (AMC), বাড়তি ওয়ারেন্টি, রক্ষণাবেক্ষণের সূচি
    // ⭐ S6 ধাপ ৩ — মাঠের সেবা
    Route::prefix('field')->name('field.')->group(function () {
        Route::get('/', [FieldVisitController::class, 'index'])->name('index');
        // ⭐ ফাঁক ৬৩ — মাঠের ভিজিটের ক্যালেন্ডার (দিন/সপ্তাহ, টেকনিশিয়ান ধরে সারি)
        Route::get('/board', [FieldVisitController::class, 'board'])->name('board');
        Route::get('/day-sheet', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'daySheet'])->name('day_sheet'); // ⭐ ফাঁক ২৪৭
        Route::post('/day-sheet/handover', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'handover'])->name('handover.store'); // ⭐ ফাঁক ২৮০
        Route::get('/{visit}', [FieldVisitController::class, 'show'])->whereNumber('visit')->name('show');
        Route::get('/{visit}/report', [FieldVisitController::class, 'report'])->whereNumber('visit')->name('report'); // ⭐ ফাঁক ৩২৬
        Route::post('/jobs/{job}', [FieldVisitController::class, 'schedule'])->whereNumber('job')->name('schedule');
        Route::post('/{visit}/start', [FieldVisitController::class, 'start'])->whereNumber('visit')->name('start');
        Route::post('/{visit}/arrive', [FieldVisitController::class, 'arrive'])->whereNumber('visit')->name('arrive');
        Route::post('/{visit}/finish', [FieldVisitController::class, 'finish'])->whereNumber('visit')->name('finish');
        Route::post('/{visit}/photo', [FieldVisitController::class, 'photo'])->whereNumber('visit')->name('photo'); // ⭐ ফাঁক ৬৮
        Route::post('/{visit}/recommend', [\App\Modules\Service\Http\Controllers\RecommendationController::class, 'store'])->whereNumber('visit')->name('recommend'); // ⭐ ফাঁক ৩৫৩
        Route::post('/{visit}/internal-note', [FieldVisitController::class, 'internalNote'])->whereNumber('visit')->name('internal_note'); // ⭐ ফাঁক ৩৫৮
        Route::post('/{visit}/fail', [FieldVisitController::class, 'fail'])->whereNumber('visit')->name('fail');
        Route::post('/{visit}/travel', [FieldVisitController::class, 'travel'])->whereNumber('visit')->name('travel'); // ⭐ ফাঁক ২৩১
        Route::post('/{visit}/revisit', [FieldVisitController::class, 'revisit'])->whereNumber('visit')->name('revisit'); // ⭐ ফাঁক ২৩২
        Route::post('/{visit}/stop', [FieldVisitController::class, 'stop'])->whereNumber('visit')->name('stop'); // ⭐ ফাঁক ২৭০
        Route::post('/{visit}/reschedule', [FieldVisitController::class, 'reschedule'])->whereNumber('visit')->name('reschedule'); // ⭐ ফাঁক ৩০৬
        Route::post('/{visit}/collect', [FieldVisitController::class, 'collect'])->whereNumber('visit')->name('collect'); // ⭐ ফাঁক ৭৭
        Route::post('/{visit}/cancel', [FieldVisitController::class, 'cancel'])->whereNumber('visit')->name('cancel');
    });

    Route::prefix('contracts')->name('contract.')->group(function () {
        Route::get('/', [ContractController::class, 'index'])->name('index');
        Route::get('/visits', [ContractController::class, 'visits'])->name('visits');
        Route::get('/create', [ContractController::class, 'create'])->name('create');
        Route::post('/', [ContractController::class, 'store'])->name('store');
        Route::get('/{contract}', [ContractController::class, 'show'])->whereNumber('contract')->name('show');
        Route::get('/{contract}/edit', [ContractController::class, 'edit'])->whereNumber('contract')->name('edit');
        Route::put('/{contract}', [ContractController::class, 'update'])->whereNumber('contract')->name('update');
        Route::post('/{contract}/activate', [ContractController::class, 'activate'])->whereNumber('contract')->name('activate');
        Route::post('/{contract}/cancel', [ContractController::class, 'cancel'])->whereNumber('contract')->name('cancel');
        Route::post('/{contract}/renew', [ContractController::class, 'renew'])->whereNumber('contract')->name('renew'); // ⭐ ফাঁক ১০৩
        Route::post('/visits/{visit}', [ContractController::class, 'visit'])->whereNumber('visit')->name('visit');
    });

    // ⭐ S6 — লোনার যন্ত্র আর দিনের আনা-নেওয়া
    Route::prefix('loaners')->name('loaner.')->group(function () {
        Route::get('/', [LoanerController::class, 'index'])->name('index');
        Route::get('/create', [LoanerController::class, 'create'])->name('create');
        Route::post('/', [LoanerController::class, 'store'])->name('store');
        Route::get('/{loaner}/edit', [LoanerController::class, 'edit'])->whereNumber('loaner')->name('edit');
        Route::put('/{loaner}', [LoanerController::class, 'update'])->whereNumber('loaner')->name('update');
    });
    Route::get('/trips', [JobLogisticsController::class, 'trips'])->name('trip.index');
    Route::post('/trips/{trip}', [JobLogisticsController::class, 'settle'])->whereNumber('trip')->name('trip.settle');

    // ⭐ S5 — সার্ভিসের নিজের সেটিংস
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    // ⭐ ফাঁক ৫৯ — গ্রাহক-SMS-এর লেখা
    Route::get('/sms-templates', [\App\Modules\Service\Http\Controllers\SmsTemplateController::class, 'edit'])->name('sms.templates');
    Route::put('/sms-templates', [\App\Modules\Service\Http\Controllers\SmsTemplateController::class, 'update'])->name('sms.templates.update');
    // ⭐ ফাঁক ৬৭ — যন্ত্রের ধরন ধরে জমার ফর্মের নিজস্ব ঘর
    Route::get('/fields', [\App\Modules\Service\Http\Controllers\JobFieldController::class, 'index'])->name('fields');
    Route::post('/fields', [\App\Modules\Service\Http\Controllers\JobFieldController::class, 'store'])->name('fields.store');
    Route::post('/fields/{type}/{field}/toggle', [\App\Modules\Service\Http\Controllers\JobFieldController::class, 'toggle'])
        ->whereIn('type', \App\Modules\Service\Models\JobCard::DEVICE_TYPES)->whereNumber('field')->name('fields.toggle');

    // ⭐ S5 — রিপোর্ট
    Route::get('/reports', ReportController::class)->name('report.index');
    // ⭐ ফাঁক ৮৯ — কাউন্টারের দিনশেষ ([[DayEnd]])
    Route::get('/reports/day', \App\Modules\Service\Http\Controllers\DayEndController::class)->name('report.day');
    // ⭐ ফাঁক ১০৬ — টেকনিশিয়ানের টাইমশিট আর তার CSV
    Route::get('/reports/timesheet', [\App\Modules\Service\Http\Controllers\TimesheetController::class, 'index'])->name('report.timesheet');
    Route::get('/reports/timesheet/export', [\App\Modules\Service\Http\Controllers\TimesheetController::class, 'export'])->name('report.timesheet.export');
    Route::post('/reports/reorder', \App\Modules\Service\Http\Controllers\ReorderController::class)->name('report.reorder'); // ⭐ ফাঁক ১২৭
    Route::get('/pickups', [\App\Modules\Service\Http\Controllers\PickupController::class, 'index'])->name('pickup.index'); // ⭐ ফাঁক ১৪৫
    Route::get('/declined', [\App\Modules\Service\Http\Controllers\DeclinedWorkController::class, 'index'])->name('declined.index'); // ⭐ ফাঁক ১২১
    Route::post('/declined/{job}/estimate', [\App\Modules\Service\Http\Controllers\DeclinedWorkController::class, 'estimate'])->whereNumber('job')->name('declined.estimate');
    // ⭐ ফাঁক ১৪১ — কোন যন্ত্রাংশ কোন মডেলে লাগে
    Route::get('/customer-jobs', [\App\Modules\Service\Http\Controllers\CustomerJobsController::class, 'index'])->name('customer.jobs'); // ⭐ ফাঁক ১৬৯
    Route::get('/part-fits', [\App\Modules\Service\Http\Controllers\PartFitController::class, 'index'])->name('fit.index');
    Route::post('/part-fits', [\App\Modules\Service\Http\Controllers\PartFitController::class, 'store'])->name('fit.store');
    Route::delete('/part-fits/{fit}', [\App\Modules\Service\Http\Controllers\PartFitController::class, 'destroy'])->whereNumber('fit')->name('fit.destroy');
    Route::get('/reports/commission', [\App\Modules\Service\Http\Controllers\CommissionController::class, 'index'])->name('report.commission'); // ⭐ ফাঁক ১৩৩
    Route::post('/reports/commission/pay', [\App\Modules\Service\Http\Controllers\CommissionController::class, 'pay'])->name('report.commission.pay');
    Route::get('/reports/paysheet/export', [\App\Modules\Service\Http\Controllers\TimesheetController::class, 'paysheet'])->name('report.paysheet.export'); // ⭐ ফাঁক ১১৭
    // ⭐ ফাঁক ৯৯ — গ্রাহকের মতামত আর অখুশিদের ফোন-ফেরত
    Route::get('/reports/more', \App\Modules\Service\Http\Controllers\ServiceInsightsController::class)->name('report.insights'); // ⭐ ফাঁক ১৭৩–১৮৫
    Route::get('/reports/kpi', \App\Modules\Service\Http\Controllers\KpiController::class)->name('report.kpi'); // ⭐ ফাঁক ২১৬
    Route::get('/reports/kpi.csv', [\App\Modules\Service\Http\Controllers\KpiExtrasController::class, 'csv'])->name('report.kpi_csv'); // ⭐ ফাঁক ২২৭
    Route::get('/reports/aging', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'aging'])->name('report.aging'); // ⭐ ফাঁক ২৪৬
    Route::get('/reports/parts-by-model', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'partsByModel'])->name('report.parts_by_model'); // ⭐ ফাঁক ২৪৮
    Route::get('/reports/skills', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'skills'])->name('report.skills'); // ⭐ ফাঁক ২৫৬
    Route::get('/reports/lost-visits', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'lostVisits'])->name('report.lost_visits'); // ⭐ ফাঁক ২৭৪
    Route::get('/reports/overtime', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'overtime'])->name('report.overtime'); // ⭐ ফাঁক ২৮৩
    Route::get('/reports/travel-claims.csv', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'travelClaims'])->name('report.travel_claims'); // ⭐ ফাঁক ২৮৭
    Route::get('/reports/overtime.csv', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'overtimeCsv'])->name('report.overtime_csv'); // ⭐ ফাঁক ২৯০
    Route::get('/reports/repeat-failures', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'repeatFailures'])->name('report.repeat_failures'); // ⭐ ফাঁক ২৯২
    Route::get('/reports/jobs-by-area', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'jobsByArea'])->name('report.jobs_by_area'); // ⭐ ফাঁক ৩১৪
    Route::get('/reports/hazards', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'hazards'])->name('report.hazards'); // ⭐ ফাঁক ৩৩২
    Route::get('/reports/availability', [\App\Modules\Service\Http\Controllers\OpsReportController::class, 'availability'])->name('report.availability'); // ⭐ ফাঁক ৩৪৮
    Route::get('/recommendations', [\App\Modules\Service\Http\Controllers\RecommendationController::class, 'index'])->name('recommendation.index'); // ⭐ ফাঁক ৩৫৪
    Route::get('/recommendations.csv', [\App\Modules\Service\Http\Controllers\RecommendationController::class, 'csv'])->name('recommendation.csv'); // ⭐ ফাঁক ৩৫৬
    Route::post('/recommendations/{recommendation}/decide', [\App\Modules\Service\Http\Controllers\RecommendationController::class, 'decide'])->whereNumber('recommendation')->name('recommendation.decide'); // ⭐ ফাঁক ৩৫৫
    Route::get('/reports/retention', [\App\Modules\Service\Http\Controllers\KpiExtrasController::class, 'retention'])->name('report.retention'); // ⭐ ফাঁক ২২৯
    Route::get('/reports/utilisation', [\App\Modules\Service\Http\Controllers\KpiExtrasController::class, 'utilisation'])->name('report.utilisation'); // ⭐ ফাঁক ২৩০
    Route::get('/reports/technician-trend', \App\Modules\Service\Http\Controllers\TechTrendController::class)->name('report.tech_trend'); // ⭐ ফাঁক ১৬৬
    Route::get('/reports/csat', [\App\Modules\Service\Http\Controllers\CsatController::class, 'index'])->name('report.csat');
    Route::post('/csat/{job}/follow', [\App\Modules\Service\Http\Controllers\CsatController::class, 'follow'])->whereNumber('job')->name('csat.follow');

    // ⭐ S5 — সেবার দামের তালিকা
    Route::prefix('prices')->name('price.')->group(function () {
        Route::get('/', [PriceItemController::class, 'index'])->name('index');
        Route::get('/create', [PriceItemController::class, 'create'])->name('create');
        Route::post('/', [PriceItemController::class, 'store'])->name('store');
        Route::get('/{item}/edit', [PriceItemController::class, 'edit'])->whereNumber('item')->name('edit');
        Route::put('/{item}', [PriceItemController::class, 'update'])->whereNumber('item')->name('update');
        // ⭐ ফাঁক ১৩১ — ফাইল থেকে দাম: তোলা → দেখা → বসানো; একই কলামে নামানো
        Route::get('/import', [\App\Modules\Service\Http\Controllers\PriceImportController::class, 'show'])->name('import');
        Route::post('/import', [\App\Modules\Service\Http\Controllers\PriceImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/run', [\App\Modules\Service\Http\Controllers\PriceImportController::class, 'run'])->name('import.run');
        Route::get('/export', [\App\Modules\Service\Http\Controllers\PriceImportController::class, 'export'])->name('export');
        Route::get('/history', [\App\Modules\Service\Http\Controllers\PriceHistoryController::class, 'index'])->name('history'); // ⭐ ফাঁক ১৪৯
    });

    // ⭐ ফাঁক ১৫৪ — শিফট শেষের হস্তান্তর নোট
    Route::prefix('shift-notes')->name('shift.')->group(function () {
        Route::get('/', [\App\Modules\Service\Http\Controllers\ShiftNoteController::class, 'index'])->name('index');
        Route::post('/', [\App\Modules\Service\Http\Controllers\ShiftNoteController::class, 'store'])->name('store');
        Route::post('/{note}/read', [\App\Modules\Service\Http\Controllers\ShiftNoteController::class, 'read'])->whereNumber('note')->name('read');
    });

    // ⭐ ফাঁক ১৫৮ — বিমা দাবির তালিকা
    Route::get('/insurance-claims', [\App\Modules\Service\Http\Controllers\InsuranceClaimController::class, 'index'])->name('insurance.index');

    // ⭐ ফাঁক ১৫৬ — ই-বর্জ্যের খাতা
    Route::get('/e-waste', [\App\Modules\Service\Http\Controllers\EwasteController::class, 'index'])->name('ewaste.index');
    Route::post('/e-waste', [\App\Modules\Service\Http\Controllers\EwasteController::class, 'store'])->name('ewaste.store');

    // ⭐ ফাঁক ২৩৮ — "প্রস্তুত" পড়ে থাকা সবাইকে আবার SMS
    Route::post('/ready-reminders', [\App\Modules\Service\Http\Controllers\ReadyRemindController::class, 'store'])->name('ready_remind.store');

    // ⭐ ফাঁক ২৩৬ — গ্রাহকের জায়গার যন্ত্র
    Route::prefix('equipment')->name('equipment.')->group(function () {
        Route::get('/', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'index'])->name('index');
        Route::post('/', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'store'])->name('store');
        Route::get('/export', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'export'])->name('export'); // ⭐ ফাঁক ২৫২
        Route::get('/site', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'site'])->name('site'); // ⭐ ফাঁক ২৭১
        Route::post('/serviced', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'servicedMany'])->name('serviced_many.store'); // ⭐ ফাঁক ২৮৪
        Route::post('/area', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'areaMany'])->name('area.store'); // ⭐ ফাঁক ৩০১
        Route::post('/area-technician', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'areaTechnician'])->name('area_technician.store'); // ⭐ ফাঁক ৩১১
        Route::get('/route-sheet.pdf', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'routeSheet'])->name('route_sheet'); // ⭐ ফাঁক ৩০২
        Route::get('/services.csv', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'servicesCsv'])->name('services_csv'); // ⭐ ফাঁক ৩২০
        Route::get('/downtimes.csv', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'downtimesCsv'])->name('downtimes_csv'); // ⭐ ফাঁক ৩৪৬
        Route::post('/import', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'import'])->name('import.store'); // ⭐ ফাঁক ২৫৩
        Route::get('/{equipment}/tag', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'tag'])->whereNumber('equipment')->name('tag'); // ⭐ ফাঁক ২৫৪
        Route::get('/{equipment}', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'show'])->whereNumber('equipment')->name('show'); // ⭐ ফাঁক ২৫৯
        Route::put('/{equipment}', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'update'])->whereNumber('equipment')->name('update'); // ⭐ ফাঁক ২৮৬
        Route::post('/{equipment}/readings', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'reading'])->whereNumber('equipment')->name('reading'); // ⭐ ফাঁক ২৬১
        Route::post('/{equipment}/down', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'down'])->whereNumber('equipment')->name('down'); // ⭐ ফাঁক ৩৩৯
        Route::post('/{equipment}/up', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'up'])->whereNumber('equipment')->name('up');
        Route::post('/{equipment}/retire', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'retire'])->whereNumber('equipment')->name('retire'); // ⭐ ফাঁক ২৬৪
        Route::post('/{equipment}/move', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'move'])->whereNumber('equipment')->name('move'); // ⭐ ফাঁক ২৬৫
        Route::get('/{equipment}/history.pdf', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'historyPdf'])->whereNumber('equipment')->name('history_pdf'); // ⭐ ফাঁক ২৭৫
        Route::post('/{equipment}/serviced', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'serviced'])->whereNumber('equipment')->name('serviced');
        Route::post('/{equipment}/toggle', [\App\Modules\Service\Http\Controllers\EquipmentController::class, 'toggle'])->whereNumber('equipment')->name('toggle');
    });

    // ⭐ ফাঁক ২৩৪ — মডেলের সার্ভিস বুলেটিন
    Route::prefix('bulletins')->name('bulletin.')->group(function () {
        Route::get('/', [\App\Modules\Service\Http\Controllers\BulletinController::class, 'index'])->name('index');
        Route::post('/', [\App\Modules\Service\Http\Controllers\BulletinController::class, 'store'])->name('store');
        Route::post('/{bulletin}/toggle', [\App\Modules\Service\Http\Controllers\BulletinController::class, 'toggle'])->whereNumber('bulletin')->name('toggle');
    });

    // ⭐ ফাঁক ১৪৮ — যন্ত্রপাতির খাতা
    Route::prefix('tools')->name('tool.')->group(function () {
        Route::get('/', [\App\Modules\Service\Http\Controllers\ToolController::class, 'index'])->name('index');
        Route::get('/export', [\App\Modules\Service\Http\Controllers\ToolController::class, 'export'])->name('export'); // ⭐ ফাঁক ২৮১
        Route::get('/calibrations.csv', [\App\Modules\Service\Http\Controllers\ToolController::class, 'calibrationsCsv'])->name('calibrations_csv'); // ⭐ ফাঁক ৩৩৩
        Route::post('/', [\App\Modules\Service\Http\Controllers\ToolController::class, 'store'])->name('store');
        Route::get('/{tool}', [\App\Modules\Service\Http\Controllers\ToolController::class, 'show'])->whereNumber('tool')->name('show'); // ⭐ ফাঁক ৩২৪
        Route::post('/{tool}/retire', [\App\Modules\Service\Http\Controllers\ToolController::class, 'retire'])->whereNumber('tool')->name('retire'); // ⭐ ফাঁক ৩২৫
        Route::post('/{tool}/lend', [\App\Modules\Service\Http\Controllers\ToolController::class, 'lend'])->whereNumber('tool')->name('lend');
        Route::post('/{tool}/back', [\App\Modules\Service\Http\Controllers\ToolController::class, 'back'])->whereNumber('tool')->name('back');
        Route::post('/{tool}/calibrated', [\App\Modules\Service\Http\Controllers\ToolController::class, 'calibrated'])->whereNumber('tool')->name('calibrated'); // ⭐ ফাঁক ২৬৬
    });
    Route::prefix('technicians')->name('technician.')->group(function () {
        Route::get('/', [TechnicianController::class, 'index'])->name('index');
        Route::get('/create', [TechnicianController::class, 'create'])->name('create');
        Route::post('/', [TechnicianController::class, 'store'])->name('store');
        Route::get('/{technician}/edit', [TechnicianController::class, 'edit'])->whereNumber('technician')->name('edit');
        Route::put('/{technician}', [TechnicianController::class, 'update'])->whereNumber('technician')->name('update');
        // ⭐ ফাঁক ৭৯ — ভ্যানের মজুদ
        Route::get('/{technician}/van', [\App\Modules\Service\Http\Controllers\VanController::class, 'show'])->whereNumber('technician')->name('van');
        Route::post('/{technician}/van', [\App\Modules\Service\Http\Controllers\VanController::class, 'open'])->whereNumber('technician')->name('van.open');
        Route::post('/{technician}/van/levels', [\App\Modules\Service\Http\Controllers\VanController::class, 'level'])->whereNumber('technician')->name('van.level');
        Route::post('/{technician}/van/refill', [\App\Modules\Service\Http\Controllers\VanController::class, 'refill'])->whereNumber('technician')->name('van.refill');
        Route::post('/{technician}/van/count', [\App\Modules\Service\Http\Controllers\VanController::class, 'count'])->whereNumber('technician')->name('van.count'); // ⭐ ফাঁক ২০৩
    });
});

/*
 * ⭐ S5 — গ্রাহকের অবস্থা পাতা, লগইন ছাড়া ([[TrackController]])। ⛔ ধীর করা (throttle) — জব নম্বর আর ফোন আন্দাজে খোঁজা ঠেকাতে।
 */
/* ⭐ ১৮ ডিসেম্বর — অনলাইনে মেরামতের অনুরোধ, লগইন ছাড়া; ⛔ জমা মিনিটে ৫টা (ফোনে দিনে ৩টা খোলা — [[BookingDesk]]) */
// ⓘ `picks_its_company` — অতিথির কোম্পানি ঠিকানা থেকে; সার্ভিস আর অনুরোধের সুইচ নিয়ন্ত্রক দেখে ([[RefuseSwitchedOffScreens::PICKS_ITS_COMPANY]])
Route::group(['prefix' => 'repair/book', 'as' => 'book.', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/{company}', [BookingController::class, 'form'])->middleware('throttle:30,1,service-book-view')->name('form');
    Route::post('/{company}', [BookingController::class, 'store'])->middleware('throttle:5,1,service-book')->name('store');
    // ⭐ ফাঁক ৩৯ — গ্রাহকের নিজের অনুরোধ (চাবির লিংক): দেখা, দিন বদল, বাতিল
    // ⭐ ফাঁক ৫৭ — দোকানের QR থেকে গ্রাহকের নিজে ভরা খসড়া (শাখা ধরে)
    Route::get('/{company}/here/{branch}', [BookingController::class, 'here'])->middleware('throttle:30,1,service-book-view')->name('here');
    Route::post('/{company}/here/{branch}', [BookingController::class, 'hereStore'])->middleware('throttle:20,1,service-book-here')->name('here.store');
    Route::get('/{company}/my/{token}', [BookingController::class, 'mine'])->middleware('throttle:30,1,service-book-view')->name('mine');
    Route::post('/{company}/my/{token}/change', [BookingController::class, 'change'])->middleware('throttle:10,1,service-book')->name('change');
    Route::post('/{company}/my/{token}/cancel', [BookingController::class, 'cancel'])->middleware('throttle:10,1,service-book')->name('cancel');
});

// ⭐ ফাঁক ৩৭ — মেরামতের দামের খোলা তালিকা (সেটিং `service.price_list_public`); ⛔ throttle
Route::group(['prefix' => 'repair/prices', 'as' => 'prices.', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/{company}', \App\Modules\Service\Http\Controllers\PublicPriceController::class)->middleware('throttle:30,1,service-prices')->name('public');
});

// ⭐ ফাঁক ১০৫ — অপেক্ষার ঘরের টিভি পর্দা: কিয়স্ক-চাবির ঠিকানা, লগইন ছাড়া, কেবল এই পাতা (চাবি খালি/ভুল = ৪০৪)
Route::group(['prefix' => 'repair/queue', 'as' => 'queue.', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/{company}/{branch}/{token}', [\App\Modules\Service\Http\Controllers\QueueScreenController::class, 'kiosk'])
        ->whereNumber('branch')->middleware('throttle:20,1,service-queue')->name('kiosk');
});

// ⭐ ফাঁক ৯৩ — গ্রাহকের নিজের পাতা (ফোনে এককালীন কোড); সেটিং বন্ধে ৪০৪
Route::group(['prefix' => 'repair/my', 'as' => 'portal.', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    $p = \App\Modules\Service\Http\Controllers\PortalController::class;
    Route::get('/{company}', [$p, 'form'])->middleware('throttle:30,1,service-portal-view')->name('form');
    Route::post('/{company}', [$p, 'send'])->middleware('throttle:5,1,service-portal-send')->name('send');
    Route::post('/{company}/verify', [$p, 'verify'])->middleware('throttle:10,1,service-portal-verify')->name('verify');
    Route::get('/{company}/jobs', [$p, 'jobs'])->middleware('throttle:30,1,service-portal-view')->name('jobs');
});

Route::group(['prefix' => 'repair', 'as' => 'track.', 'middleware' => 'throttle:20,1,service-track', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/', [TrackController::class, 'form'])->name('form');
    Route::post('/', [TrackController::class, 'find'])->name('find');
    Route::get('/{code}', [TrackController::class, 'show'])->name('show');
    Route::post('/{code}/consent', [TrackController::class, 'consent'])->name('consent');
    Route::post('/{code}/rate', [TrackController::class, 'rate'])->name('rate');
    Route::post('/{code}/pickup', [TrackController::class, 'pickup'])->name('pickup'); // ⭐ ফাঁক ১৪৫
    Route::get('/{code}/photo/{photo}', [TrackController::class, 'photo'])->whereNumber('photo')->name('photo'); // ⭐ ফাঁক ১১৮
});
