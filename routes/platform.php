<?php

declare(strict_types=1);

use App\Http\Controllers\Platform\PlatformCatalogController;
use App\Http\Controllers\Platform\PlatformCompanyController;
use App\Http\Controllers\Platform\PlatformModuleController;
use App\Http\Controllers\Platform\PlatformPlanController;
use App\Http\Controllers\Platform\PlatformRequestController;
use App\Http\Controllers\Platform\PlatformSignupController;
use App\Http\Controllers\Platform\PlatformStaffController;
use App\Http\Controllers\Platform\PlatformSubscriptionController;
use App\Http\Middleware\PlatformIsOn;
use Illuminate\Support\Facades\Route;

/**
 * ⭐ প্ল্যাটফর্ম ব্যবস্থাপনার দরজা — মালিক, ১৩ ডিসেম্বর ২০২৬।
 *
 * ⓘ প্রতিটা পদ্ধতি নিজে `authorizePlatform()` ডাকে (`platform.*` — [[PlatformRole]]); এগুলো কোনো মডিউলের অনুমতি নয়।
 * ⛔ `ABOS_PLATFORM` বন্ধ → সব ৪০৪ ([[PlatformIsOn]])। নিজে নিবন্ধনের দুই দরজা লগইন ছাড়া, throttle সহ।
 */
Route::middleware(PlatformIsOn::class)->group(function () {
    Route::get('/start', [PlatformSignupController::class, 'show'])->middleware('guest')->name('platform.signup');
    Route::post('/start', [PlatformSignupController::class, 'store'])->middleware(['guest', 'throttle:5,60,platform.signup.store'])->name('platform.signup.store');
    Route::post('/start/request', [PlatformSignupController::class, 'request'])->middleware('throttle:5,60,platform.request.store')->name('platform.request.store');

    // ⭐ গ্রাহকের নিজের "আমার সাবস্ক্রিপশন" — কোম্পানির প্রশাসক, কেবল দেখা
    // ⭐ কোম্পানির দিকের সাপোর্ট টিকিট (১৫ ডিসেম্বর ২০২৬)
    Route::middleware(['auth', 'can:system_admin.settings.manage'])->group(function () {
        Route::get('/support', [\App\Http\Controllers\Platform\CompanySupportController::class, 'index'])->name('platform.support');
        Route::post('/support', [\App\Http\Controllers\Platform\CompanySupportController::class, 'store'])->middleware('throttle:10,60,platform.support.store')->name('platform.support.store');
        Route::get('/support/{ticket}', [\App\Http\Controllers\Platform\CompanySupportController::class, 'show'])->whereNumber('ticket')->name('platform.support.show');
        Route::post('/support/{ticket}/reply', [\App\Http\Controllers\Platform\CompanySupportController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:30,60,platform.support.reply')->name('platform.support.reply');
    });
    Route::get('/subscription', [PlatformSubscriptionController::class, 'show'])->middleware(['auth', 'can:system_admin.settings.manage'])->name('platform.subscription');
    // ⭐ সিস্টেম → আমার প্যাকেজ — একই পাতা, সিস্টেমের মেনুতে (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬); প্ল্যাটফর্ম বন্ধ ইনস্টলে ৪০৪
    Route::get('/my-package', [PlatformSubscriptionController::class, 'show'])->middleware(['auth', 'can:system_admin.settings.manage'])->name('system_admin.package');
    Route::post('/subscription/raise', [PlatformSubscriptionController::class, 'raise'])->middleware(['auth', 'can:system_admin.settings.manage', 'throttle:10,60,platform.subscription.raise.store'])->name('platform.subscription.raise.store');

    // ⭐ কোম্পানির "সংযোগ" — API চাবি, webhook, SCIM, সাপোর্টের দেখার অনুমতি (১৬ ডিসেম্বর ২০২৬); কেবল সুপার অ্যাডমিন, কন্ট্রোলারে যাচাই
    Route::middleware('auth')->prefix('integrations')->name('platform.int.')->group(function () {
        $c = \App\Http\Controllers\Platform\CompanyIntegrationsController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::post('/keys', [$c, 'keyStore'])->middleware('throttle:10,60,platform.keys.store')->name('keys.store');
        Route::post('/keys/{key}/revoke', [$c, 'keyRevoke'])->whereNumber('key')->name('keys.revoke');
        Route::post('/hooks', [$c, 'hookStore'])->middleware('throttle:10,60,platform.hooks.store')->name('hooks.store');
        Route::post('/hooks/{hook}/toggle', [$c, 'hookToggle'])->whereNumber('hook')->name('hooks.toggle');
        Route::post('/hooks/{hook}/remove', [$c, 'hookDelete'])->whereNumber('hook')->name('hooks.remove');
        Route::post('/hooks/{hook}/test', [$c, 'hookTest'])->whereNumber('hook')->middleware('throttle:10,60,platform.hooks.test')->name('hooks.test');
        Route::post('/view-grants/{grant}', [\App\Http\Controllers\Platform\PlatformViewAsController::class, 'decide'])->whereNumber('grant')->name('grants.decide');
    });
    // ⭐ কোম্পানির নিজের ব্যাকআপ — সিস্টেম অ্যাডমিন › আমার ব্যাকআপ (মালিক, ১৬ ডিসেম্বর ২০২৬)
    Route::middleware('auth')->prefix('my-backup')->name('platform.cbk.')->group(function () {
        $c = \App\Http\Controllers\Platform\CompanyBackupController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::post('/run', [$c, 'run'])->middleware('throttle:6,60,platform.run')->name('run');
        Route::post('/plan', [$c, 'plan'])->name('plan');
        Route::get('/latest', [$c, 'latest'])->middleware('throttle:12,60,platform.latest')->name('latest');
        Route::get('/file/{file}', [$c, 'download'])->where('file', '[A-Za-z0-9_-]+\.zip')->name('download');
    });
    Route::post('/view-as/stop', [\App\Http\Controllers\Platform\PlatformViewAsController::class, 'stop'])->middleware('auth')->name('platform.view_as.stop');

    Route::middleware('auth')->prefix('platform')->name('platform.')->group(function () {
        Route::get('/', [PlatformCompanyController::class, 'index'])->name('index');
        // ⭐ ১৫ ডিসেম্বর ২০২৬ — ড্যাশবোর্ড, সম্পাদনা, ছাড়, বিল ও আদায়, কর্মীর কাজের খাতা
        Route::get('/dashboard', [\App\Http\Controllers\Platform\PlatformDashboardController::class, '__invoke'])->name('dashboard');
        Route::get('/companies/{company}/edit', [\App\Http\Controllers\Platform\PlatformCompanyEditController::class, 'edit'])->whereNumber('company')->name('company.edit');
        Route::put('/companies/{company}', [\App\Http\Controllers\Platform\PlatformCompanyEditController::class, 'update'])->whereNumber('company')->name('company.update');
        Route::post('/companies/{company}/discounts', [\App\Http\Controllers\Platform\PlatformDiscountController::class, 'store'])->whereNumber('company')->name('discount.store');
        Route::post('/discounts/{discount}/revoke', [\App\Http\Controllers\Platform\PlatformDiscountController::class, 'revoke'])->whereNumber('discount')->name('discount.revoke');
        Route::get('/billing', [\App\Http\Controllers\Platform\PlatformBillingController::class, 'index'])->name('billing.index');
        Route::post('/billing/run', [\App\Http\Controllers\Platform\PlatformBillingController::class, 'run'])->middleware('throttle:6,1,platform.billing.run')->name('billing.run');
        Route::get('/billing/{invoice}', [\App\Http\Controllers\Platform\PlatformBillingController::class, 'show'])->whereNumber('invoice')->name('billing.show');
        Route::post('/billing/{invoice}/pay', [\App\Http\Controllers\Platform\PlatformBillingController::class, 'pay'])->whereNumber('invoice')->name('billing.pay');
        Route::post('/billing/{invoice}/void', [\App\Http\Controllers\Platform\PlatformBillingController::class, 'void'])->whereNumber('invoice')->name('billing.void');
        Route::post('/billing/{invoice}/notify', [\App\Http\Controllers\Platform\PlatformBillingController::class, 'notify'])->whereNumber('invoice')->middleware('throttle:10,1,platform.billing.notify')->name('billing.notify');
        Route::get('/companies/export', [PlatformCompanyController::class, 'export'])->middleware('throttle:10,1,platform.company.export')->name('company.export');
        Route::post('/companies/{company}/super-admin/{user}/invite', [\App\Http\Controllers\Platform\PlatformSuperAdminController::class, 'invite'])->whereNumber(['company', 'user'])->middleware('throttle:10,1,platform.sa.invite')->name('sa.invite');
        Route::post('/companies/{company}/super-admin/{user}/two-step', [\App\Http\Controllers\Platform\PlatformSuperAdminController::class, 'resetTwoStep'])->whereNumber(['company', 'user'])->name('sa.two_step');
        Route::post('/companies/{company}/super-admin', [\App\Http\Controllers\Platform\PlatformSuperAdminController::class, 'change'])->whereNumber('company')->name('sa.change');
        Route::get('/billing/{invoice}/print', [\App\Http\Controllers\Platform\PlatformBillingController::class, 'print'])->whereNumber('invoice')->name('billing.print');
        Route::get('/receipts/{payment}', [\App\Http\Controllers\Platform\PlatformBillingController::class, 'receipt'])->whereNumber('payment')->name('billing.receipt');
        Route::get('/subscriptions', [\App\Http\Controllers\Platform\PlatformSubscriptionListController::class, 'index'])->name('subscriptions.index');
        Route::get('/settings', [\App\Http\Controllers\Platform\PlatformSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [\App\Http\Controllers\Platform\PlatformSettingsController::class, 'update'])->name('settings.update');
        Route::get('/legal', [\App\Http\Controllers\Platform\PlatformLegalController::class, 'index'])->name('legal.index');
        Route::post('/legal', [\App\Http\Controllers\Platform\PlatformLegalController::class, 'store'])->name('legal.store');
        Route::get('/health', [\App\Http\Controllers\Platform\PlatformHealthController::class, '__invoke'])->name('health');
        Route::post('/companies/{company}/export', [\App\Http\Controllers\Platform\PlatformExportController::class, 'store'])->whereNumber('company')->middleware('throttle:3,1,platform.company.export.full')->name('company.export.full');
        Route::get('/companies/{company}/export/{file}', [\App\Http\Controllers\Platform\PlatformExportController::class, 'download'])->whereNumber('company')->name('company.export.download');
        Route::get('/announcements', [\App\Http\Controllers\Platform\PlatformAnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [\App\Http\Controllers\Platform\PlatformAnnouncementController::class, 'store'])->name('announcements.store');
        Route::post('/announcements/{announcement}/withdraw', [\App\Http\Controllers\Platform\PlatformAnnouncementController::class, 'withdraw'])->whereNumber('announcement')->name('announcements.withdraw');
        Route::get('/tickets', [\App\Http\Controllers\Platform\PlatformTicketController::class, 'index'])->name('tickets.index');
        Route::post('/tickets', [\App\Http\Controllers\Platform\PlatformTicketController::class, 'store'])->middleware('throttle:30,60,platform.tickets.store')->name('tickets.store');
        Route::get('/tickets/{ticket}', [\App\Http\Controllers\Platform\PlatformTicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
        Route::post('/tickets/{ticket}/reply', [\App\Http\Controllers\Platform\PlatformTicketController::class, 'reply'])->whereNumber('ticket')->name('tickets.reply');
        Route::get('/coupons', [\App\Http\Controllers\Platform\PlatformCouponController::class, 'index'])->name('coupons.index');
        Route::post('/coupons', [\App\Http\Controllers\Platform\PlatformCouponController::class, 'store'])->name('coupons.store');
        Route::post('/coupons/{coupon}/toggle', [\App\Http\Controllers\Platform\PlatformCouponController::class, 'toggle'])->whereNumber('coupon')->name('coupons.toggle');
        Route::post('/companies/{company}/coupon', [\App\Http\Controllers\Platform\PlatformCouponController::class, 'apply'])->whereNumber('company')->middleware('throttle:10,1,platform.coupons.apply')->name('coupons.apply');
        Route::get('/reports', [\App\Http\Controllers\Platform\PlatformReportController::class, '__invoke'])->name('reports');
        Route::get('/features', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'features'])->name('features.index');
        Route::post('/features', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'featureStore'])->name('features.store');
        Route::post('/features/{feature}/default', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'featureDefault'])->whereNumber('feature')->name('features.default');
        Route::post('/companies/{company}/features', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'featureForCompany'])->whereNumber('company')->name('features.company');
        Route::get('/approvals', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'approvals'])->name('approvals.index');
        Route::post('/approvals/{action}', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'decide'])->whereNumber('action')->name('approvals.decide');
        Route::post('/companies/{company}/legal-hold', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'hold'])->whereNumber('company')->name('hold');
        Route::post('/companies/{company}/domains', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'domainStore'])->whereNumber('company')->name('domains.store');
        Route::post('/companies/{company}/domains/{domain}/verify', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'domainVerify'])->whereNumber(['company', 'domain'])->middleware('throttle:10,1,platform.domains.verify')->name('domains.verify');
        Route::post('/companies/{company}/domains/{domain}/remove', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'domainRemove'])->whereNumber(['company', 'domain'])->name('domains.remove');
        Route::post('/companies/{company}/contracts', [\App\Http\Controllers\Platform\PlatformControlsController::class, 'contractStore'])->whereNumber('company')->name('contracts.store');
        // ⭐ ১৬ ডিসেম্বর ২০২৬ — সাপোর্টের দেখা (সম্মতি সহ) আর সিস্টেম অ্যাডমিন থেকে সরে আসা ছবির মাপ
        Route::post('/companies/{company}/view-as', [\App\Http\Controllers\Platform\PlatformViewAsController::class, 'ask'])->whereNumber('company')->middleware('throttle:10,60,platform.view_as.ask')->name('view_as.ask');
        Route::post('/view-as/{grant}/start', [\App\Http\Controllers\Platform\PlatformViewAsController::class, 'start'])->whereNumber('grant')->name('view_as.start');
        Route::post('/companies/{company}/image-limits', [\App\Http\Controllers\Platform\PlatformCompanySettingsController::class, 'update'])->whereNumber('company')->name('company.image_limits');
        Route::get('/activity', [\App\Http\Controllers\Platform\PlatformActivityController::class, 'index'])->name('activity.index');
        Route::post('/plans', [PlatformPlanController::class, 'store'])->name('plan.store');
        Route::put('/plans/{plan}/modules', [PlatformPlanController::class, 'modules'])->whereNumber('plan')->name('plan.modules');
        Route::get('/companies/new', [PlatformCompanyController::class, 'create'])->name('company.create');
        Route::post('/companies', [PlatformCompanyController::class, 'store'])->name('company.store');
        Route::get('/companies/{company}', [PlatformCompanyController::class, 'show'])->whereNumber('company')->name('company.show');
        Route::post('/companies/{company}/status', [PlatformCompanyController::class, 'status'])->whereNumber('company')->name('company.status');
        Route::put('/companies/{company}/limits', [PlatformCompanyController::class, 'limits'])->whereNumber('company')->name('company.limits');
        Route::put('/companies/{company}/price', [PlatformCompanyController::class, 'price'])->whereNumber('company')->name('company.price');
        Route::get('/companies/{company}/modules', [PlatformModuleController::class, 'show'])->whereNumber('company')->name('company.modules');
        Route::put('/companies/{company}/modules', [PlatformModuleController::class, 'update'])->whereNumber('company')->name('company.modules.update');
        // ⭐ ব্যবসার ধরন বদল — আগে কী বদলাবে দেখা, তারপর বসানো (মালিক, ২০ ডিসেম্বর ২০২৬)
        Route::get('/companies/{company}/kind', [\App\Http\Controllers\Platform\PlatformBusinessKindController::class, 'preview'])->whereNumber('company')->name('company.kind');
        Route::put('/companies/{company}/kind', [\App\Http\Controllers\Platform\PlatformBusinessKindController::class, 'apply'])->whereNumber('company')->name('company.kind.update');

        Route::post('/requests/{platformRequest}/approve', [PlatformRequestController::class, 'approve'])->whereNumber('platformRequest')->name('request.approve');
        Route::post('/requests/{platformRequest}/reject', [PlatformRequestController::class, 'reject'])->whereNumber('platformRequest')->name('request.reject');

        Route::get('/staff', [PlatformStaffController::class, 'index'])->name('staff.index');
        Route::post('/staff', [PlatformStaffController::class, 'store'])->name('staff.store');
        Route::put('/staff/{staff}', [PlatformStaffController::class, 'update'])->whereNumber('staff')->name('staff.update');
        Route::post('/staff/roles', [PlatformStaffController::class, 'saveRole'])->name('staff.roles.save');

        Route::get('/plans', [PlatformPlanController::class, 'index'])->name('plan.index');
        Route::put('/plans/{plan}', [PlatformPlanController::class, 'update'])->whereNumber('plan')->name('plan.update');

        // ⭐ রেডিমেড ক্যাটালগ (মালিক, ১৩ ডিসেম্বর ২০২৬) — দোকান কপি করে "ক্যাটালগ থেকে আনুন"-এ ([[CatalogCopy]])
        Route::get('/catalog', [PlatformCatalogController::class, 'index'])->name('catalog.index');
        // ⭐ ক্যাটালগের দল, শ্রেণি/উপ-শ্রেণি, ব্র্যান্ড (মালিক, ১৬ ডিসেম্বর ২০২৬)
        Route::get('/catalog/setup', [\App\Http\Controllers\Platform\PlatformCatalogSetupController::class, 'index'])->name('catalog.setup');
        Route::post('/catalog/groups/{group?}', [\App\Http\Controllers\Platform\PlatformCatalogSetupController::class, 'groupSave'])->whereNumber('group')->name('catalog.group.save');
        Route::post('/catalog/categories/{category?}', [\App\Http\Controllers\Platform\PlatformCatalogSetupController::class, 'categorySave'])->whereNumber('category')->name('catalog.category.save');
        Route::post('/catalog/brands/{brand?}', [\App\Http\Controllers\Platform\PlatformCatalogSetupController::class, 'brandSave'])->whereNumber('brand')->name('catalog.brand.save');
        Route::get('/catalog/new', [PlatformCatalogController::class, 'create'])->name('catalog.create');
        Route::post('/catalog', [PlatformCatalogController::class, 'store'])->name('catalog.store');
        Route::get('/catalog/{catalogModel}/edit', [PlatformCatalogController::class, 'edit'])->whereNumber('catalogModel')->name('catalog.edit');
        Route::put('/catalog/{catalogModel}', [PlatformCatalogController::class, 'update'])->whereNumber('catalogModel')->name('catalog.update');
        Route::post('/catalog/{catalogModel}/publish', [PlatformCatalogController::class, 'publish'])->whereNumber('catalogModel')->name('catalog.publish');
    });
});
