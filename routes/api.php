<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AppCrashController;
use App\Http\Controllers\Api\ApprovalApiController;
use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\Api\DashboardTodayController;
use App\Http\Controllers\Api\DocumentApiController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\NoticeApiController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\NotificationCallbackController;
use App\Http\Controllers\Api\NotificationManageApiController;
use App\Http\Controllers\Api\SmsGatewayController;
use App\Http\Controllers\Api\PushTokenController;
use App\Http\Controllers\Api\ReportApiController;
use App\Http\Controllers\Api\ReportExportApiController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\WorkspaceApiController;
use App\Http\Middleware\RefuseModulesOffOnThePhone;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\ResolveCompanyContext;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ফোনের দরজা — /api/v1/**
|--------------------------------------------------------------------------
|
| ── কেন আলাদা ফাইল, web.php-তে নয় ───────────────────────────────────
| দুইটা আলাদা দর্শক, দুইটা আলাদা পরিচয়ের ব্যবস্থা। ওয়েব চলে সেশন
| কুকিতে, ফোন চলে টোকেনে — একই গ্রুপে রাখলে একটার মিডলওয়্যার অন্যটার
| উপর চলত, আর CSRF টোকেন ফোনের কাছে চাওয়া হত (যেটা তার নেই)।
|
| ── ⚠️ ResolveCompanyContext এখানে রুট-মিডলওয়্যার, গ্রুপে নয় ─────────
| গ্রুপের মিডলওয়্যার `auth:sanctum`-এর **আগে** চলে, আর তখন
| `$request->user()` এখনো null — অর্থাৎ প্রসঙ্গ বসত না, আর প্রথম
| `BelongsToCompany` কোয়েরিই ব্যতিক্রম ছুঁড়ত।
|
| রুট-মিডলওয়্যার তালিকার ক্রমেই চলে, তাই `auth:sanctum`-এর পরে বসানো
| যায়। ওয়েবের দিকে ঠিক এই সমস্যাটার জন্যই bootstrap/app.php-তে একটা
| `prependToPriorityList` আছে — একই ফাঁদ, ভিন্ন দরজা।
|
| ── অনুমতি কোথায় ─────────────────────────────────────────────────────
| এই দরজাগুলোয় কর্মীর `can:` চাবি নেই, আর সেটা ইচ্ছাকৃত — কারণ
| **এক অ্যাপ সবার জন্য** (মালিক, কর্মী, ডিলার, সরবরাহকারী), আর কে কী
| দেখবে সেটা রেকর্ডের ধরন ধরে ঠিক হয়, দরজার ধরন ধরে নয়।
|
| ছাঁকনিটা এক ধাপ ভেতরে: প্রতিটা [[SyncsToDevices]] হ্যান্ডলার
| `$user` পায় আর নিজের রেকর্ডগুলো তাঁর রোল অনুযায়ী ছাঁকে। ডিলার সিঙ্ক
| করলে তিনি নিজের বকেয়াই পান, পুরো গ্রাহক-তালিকা নয়।
|
| দরজায় একটা মডিউল-চাবি বসালে দুইটা জিনিস ভাঙত: সব রোলের জন্য কর্মীর
| চাবি লাগত (ডিলারের যা নেই), আর ছাঁকনিটা দুই জায়গায় থাকত — দরজায়
| আর হ্যান্ডলারে — যার একটা একদিন অন্যটার সাথে অমিল হত।
|
| `EveryRouteIsGuardedTest`-এ এই সিদ্ধান্তটা কারণসহ লেখা আছে।
*/

/*
 * ── ঢোকার দরজা — লগইনের আগে, তাই `auth` ছাড়া ──────────────────────
 *
 * ⚠️ **throttle এখানে বাধ্যতামূলক**, আর ওয়েবের দরজার চেয়ে ঢিলা নয়।
 * ওয়েবে `throttle:10,1`; এখানে কম হলে আক্রমণকারী কেবল এই দরজাটাই
 * ব্যবহার করতেন, আর তালা দুইটার একটাতে মানে তালা নেই।
 *
 * যাচাইয়ের বাকি সবকিছু — নামের উপর তালা, ডামি হ্যাশ, MFA,
 * `login_history` — [[CredentialCheck]]-এ, ওয়েবের দরজার সাথে ভাগ করা।
 */
Route::prefix('v1/auth')
    ->name('api.auth.')
    ->group(function (): void {
        /*
         * ⛔ ওয়েবের লগইনের একই থলে ('login') — নাম+IP ধরে। ⓘ নবায়ন আর বেরোনো
         * নিচে **টোকেনের পরে** গোনা হয়, অর্থাৎ ব্যবহারকারী ধরে: আগে গোটা
         * গ্রুপে IP ধরে ছিল, আর দোকানের ফোনগুলো একে অন্যের নবায়ন আটকাত।
         */
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:login')
            ->name('login');

        /*
         * নবায়ন `abilities:refresh` চায়, `sync` নয় — আর এটাই পুরো
         * দুই-টোকেন ব্যবস্থাটার ভিত্তি। `auth:sanctum` একা **যেকোনো**
         * বৈধ টোকেন মেনে নেয়, তাই ability ছাড়া একটা access টোকেন
         * দিয়েই নিজেকে চিরকাল নবায়ন করা যেত।
         */
        Route::post('/refresh', [AuthController::class, 'refresh'])
            /*
             * ⓘ টোকেন নিয়ামক নিজে খোঁজে — হেডার, না পেলে body-র `refreshToken` (অ্যাপ ০.৪.৮ পর্যন্ত ওভাবেই পাঠায়); যাচাই
             * একই চার পাহারা: আছে, মেয়াদ আছে, ক্ষমতা `refresh`, কর্মী ([[AuthController::refreshTokenFrom()]], ৪ অক্টোবর ২০২৬)।
             * ⚠️ `auth:sanctum` এখানে নয়: Laravel সেটা অগ্রাধিকারে সবার আগে চালায়, তাই body-র টোকেন দেখার সুযোগই থাকত না।
             */
            // ⛔ প্রতি নবায়ন-টোকেনে, IP-তে নয় — এক অফিসের বা এক অপারেটরের NAT-এর সব ফোন মিনিটে মোট ৩০ পেত, সকালের ভিড়ে
            // কেউ কেউ ৪২৯ পেয়ে "সেশন শেষ" দেখতেন (Api/Sync নিরীক্ষা, ১৪ অক্টোবর ২০২৬; [[ARefreshWasCountedPerOfficeNotPerPhoneTest]])
            ->middleware(['throttle:refresh'])
            ->name('refresh');

        /*
         * ⭐ ফোনের অ্যাপে Google / Microsoft / অফিসের SSO-র শেষ ধাপ (RFC 8252; [[AuthController::sso()]]) — টিকিট + অ্যাপের
         * verifier + একই ফোন। ⛔ পাসওয়ার্ডের দরজার একই থলে (`login`): আলাদা হলে দুই ধাপের কোড আন্দাজ এই দরজায় দ্বিগুণ চলত।
         */
        Route::post('/sso', [AuthController::class, 'sso'])
            ->middleware('throttle:login')
            ->name('sso');

        /*
         * ⭐ ফোনের আঙুলের ছাপ (Android passkey; [[AuthController::passkeyOptions()]], [[AuthController::passkey()]]) — লগইনের আগে,
         * তাই টোকেন ছাড়া। প্রশ্ন মিনিটে ২০ (ওয়েবের passkey-প্রশ্নের একই সীমা); উত্তর পাসওয়ার্ডের দরজার একই থলে (`login`)।
         */
        Route::post('/passkey/options', [AuthController::class, 'passkeyOptions'])
            ->middleware('throttle:20,1,passkey-options')
            ->name('passkey.options');
        Route::post('/passkey', [AuthController::class, 'passkey'])
            ->middleware('throttle:login')
            ->name('passkey');

        Route::post('/logout', [AuthController::class, 'logout'])
            ->middleware(['auth:sanctum', 'throttle:30,1,api-token'])
            ->name('logout');

        /*
         * ⭐ ফোনের অ্যাপ PIN (লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৩; [[AppPinController]], [[AppPin]])।
         * ⛔ প্রবেশ-টোকেন (`abilities:app`) — নবায়ন-টোকেনে খোলে না; ফোন টোকেনের নাম থেকে; মেলানো মিনিটে ১০, আর নিজের পাঁচ-ভুলের
         * সীমা তার উপরে (পঞ্চমে ফোনের টোকেন বাতিল)। কোম্পানির নীতি ([[LoginWays::APP_PIN]]) সার্ভিসে।
         */
        Route::middleware(['auth:sanctum', 'abilities:'.AuthController::APP, ResolveCompanyContext::class])->group(function (): void {
            Route::put('/pin', [\App\Http\Controllers\Api\AppPinController::class, 'store'])
                ->middleware('throttle:10,1,app-pin-set')->name('pin.store');
            Route::post('/pin/check', [\App\Http\Controllers\Api\AppPinController::class, 'check'])
                ->middleware('throttle:10,1,app-pin-check')->name('pin.check');
            Route::delete('/pin', [\App\Http\Controllers\Api\AppPinController::class, 'destroy'])
                ->middleware('throttle:10,1,app-pin-set')->name('pin.destroy');
            // ⭐ এই ফোনে আঙুলের ছাপ চালু করা — আবার পাসওয়ার্ড, ওয়েবের passkey-বসানোর একই সীমা ([[PhonePasskeyController]])
            Route::post('/passkey/add/options', [\App\Http\Controllers\Api\PhonePasskeyController::class, 'options'])
                ->middleware('throttle:10,1,passkey-add')->name('passkey.add.options');
            Route::post('/passkey/add', [\App\Http\Controllers\Api\PhonePasskeyController::class, 'store'])
                ->middleware('throttle:10,1,passkey-add')->name('passkey.add');
        });
    });

/*
 * সংস্করণ — টোকেন ছাড়া, ইচ্ছা করে (চুক্তি §৬)।
 *
 * ⚠️ যে পুরনো বিল্ড লগইনই করতে পারে না, তাকেই বলা দরকার সে পুরনো; auth-এর
 * ভেতরে রাখলে বার্তাটা ঠিক সেখানে পৌঁছাত না। ⓘ কোনো ব্যবসার ডেটা নেই —
 * কেবল .env-এর চারটা মান। throttle আছে, কারণ খোলা দরজা।
 */
Route::get('v1/app/version', AppVersionController::class)
    ->middleware('throttle:60,1,app-version')
    ->name('api.app.version');

/*
 * ⭐ ফোনের ক্র্যাশের খবর — টোকেন ছাড়াও (লগইনের পর্দাতেও অ্যাপ ভাঙে), তাই সীমা কড়া: মিনিটে ১০টা, আর প্রতিটা ঘরের
 * আকারের সীমা দরজায় ([[AppCrashController]])। কেবল ভুলের খাতায় যায়, কিছু ফেরে না (সমন্বয়কের অ্যাপ-অডিট, ৭ অক্টোবর ২০২৬)।
 */
Route::post('v1/app/crash', AppCrashController::class)
    ->middleware('throttle:10,1,app-crash')
    ->name('api.app.crash');

/*
 * ⭐ প্রোভাইডারের ফেরত-খবর — পৌঁছানোর রসিদ, bounce (বিজ্ঞপ্তি ব্যবস্থাপনা)। লগইন নেই: প্রোভাইডার ডাকে। পাহারা মাধ্যমের গোপন
 * `webhook_secret`-এর HMAC স্বাক্ষরে আর পাঁচ মিনিটের সময়-সীমায়; না মিললে ৪০১, কিছুই বসে না ([[ProviderCallbacks]])।
 */
// ⓘ `picks_its_company` — স্থগিত বা বন্ধ কোম্পানির দরজা ৪০৪ ([[GuardsGuestApiRoutes]], ১৯ ডিসেম্বর ২০২৬); নিচের তিনটাও
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::post('v1/notification-callbacks/{company}/{channel}', NotificationCallbackController::class)
        ->where('channel', 'email|web_push|mobile_push|sms')
        ->middleware('throttle:60,1,notification-callback')
        ->name('api.notification-callbacks');
});

/*
 * ⭐ অফিসের SMS ফোন — সারি থেকে SMS নেওয়া আর "গেছে / পৌঁছেছে / যায়নি" জানানো (মালিকের "ok", নমুনা ধাপ ২)।
 * ⓘ মানুষের লগইন নেই: ফোনটা নিজের চাবিতে ঢোকে (`Authorization: Bearer smsgw_…`), চাবি কেবল নিজের কোম্পানির সারি খোলে
 *   ([[SmsGatewayController]])। throttle আছে, কারণ খোলা দরজা — ফোন মিনিটে একবার আসে।
 */
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::prefix('v1/sms-gateway')->middleware('throttle:30,1,sms-gateway')->group(function (): void {
        Route::post('take', [SmsGatewayController::class, 'take'])->name('api.sms-gateway.take');
        Route::post('report', [SmsGatewayController::class, 'report'])->name('api.sms-gateway.report');
    });
});

/*
 * অ্যাপের নিজের দরজা — সিঙ্ক নয়।
 *
 * ── কেন আলাদা গ্রুপ, নিচের গ্রুপের ভিতরে নয় ─────────────────────────
 * নিচের গ্রুপটা `abilities:sync` চায়। `/me` ওখানে বসালে **সিঙ্ক নয়
 * এমন একটা দরজা সিঙ্কের চাবি চাইত** — আজ কাজ করত, কিন্তু কাল অ্যাপের
 * প্রতিটা নতুন দরজা (মেনু, প্রোফাইল, বিজ্ঞপ্তি) একই ভুল নামে বসত, আর
 * তখন `sync` নামটার আর কোনো মানে থাকত না।
 *
 * ⓘ চাবিটা নাম দিয়ে বসানো গেছে কারণ মেপে দেখা গেছে খরচ কম: `ACCESS`
 * ধ্রুবকটা ছিল মাত্র দুই জায়গায়, আর ফোনের কোডে বা টেস্টে নামটা কোথাও
 * হাতে লেখা নেই। **সস্তা হলে ঠিক নামটাই বসানো উচিত।**
 *
 * ⚠️ দুইটা চাবিই একই access টোকেনে বসে (`AuthController::login()`),
 * তাই ফোনকে দুইটা টোকেন রাখতে হয় না — কিন্তু refresh টোকেনে
 * কোনোটাই নেই, তাই চুরি যাওয়া refresh টোকেনে এই দরজাও খোলে না।
 */
Route::prefix('v1')
    ->middleware([
        'auth:sanctum',
        // ⛔ জনপ্রতি থলে, টোকেনের পরে ([[AppServiceProvider]]-এর `app`; অডিট ফোন ⓘ১৯)
        'throttle:app',
        'abilities:'.AuthController::APP,
        ResolveCompanyContext::class,
    ])
    ->name('api.')
    ->group(function (): void {
        /*
         * নোটিশ — পড়া, মেনে নেওয়া, আর বারের তালিকা।
         *
         * ── ⚠️ কেন এখানে কোনো `can:` চাবি নেই ──────────────
         * ⓘ এই দরজাগুলো ব্যবসার ডেটা দেয় না — দেয় **তাঁর নিজের
         * নোটিশ**। ⛔ চাবি চাইলে ডিলার বা সরবরাহকারী — যাঁদের
         * কর্মীর চাবি নেই — নিজেদের নোটিশও পড়তে পারতেন না।
         *
         * ⓘ ছাঁকনিটা এক ধাপ ভেতরে — [[NoticeAudience]], আর সেটাই
         * পর্দা, বার আর API তিনটার একমাত্র উত্তরদাতা।
         */
        Route::get('/notices', [NoticeApiController::class, 'index'])->name('notices.index');
        // ⭐ unchanged → 304, scoped weak ETag ([[AnswersUnchanged]], speed work 23 Nov 2026)
        Route::get('/notices/bar', [NoticeApiController::class, 'bar'])->middleware(\App\Http\Middleware\AnswersUnchanged::class)->name('notices.bar');
        Route::post('/notices/{notice}/read', [NoticeApiController::class, 'read'])->name('notices.read');
        Route::post('/notices/{notice}/acknowledge', [NoticeApiController::class, 'acknowledge'])
            ->name('notices.acknowledge');

        /*
         * ⭐ ঘণ্টার খবর — ফোনের মাথার ঘণ্টা (মালিক, ৬ অক্টোবর ২০২৬)। ⓘ নিজের খবর, তাই চাবি নেই, নোটিশের মতোই;
         * অন্যের খবর ৪০৪ ([[NotificationApiController]])।
         */
        Route::get('/notifications', [NotificationApiController::class, 'index'])->middleware(\App\Http\Middleware\AnswersUnchanged::class)->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationApiController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [NotificationApiController::class, 'read'])->name('notifications.read');
        Route::get('/notifications/unread-count', [NotificationApiController::class, 'unreadCount'])->name('notifications.unread-count');
        Route::post('/notifications/{notification}/archive', [NotificationApiController::class, 'archive'])->name('notifications.archive');
        // ⭐ স্পেক §১২-এর বাকি দরজা — নিজের খবরের বিস্তারিত আর নিজের পছন্দে চাবি নেই; বাকিগুলোয় পর্দার সমান চাবি
        Route::get('/notifications/{notification}', [NotificationManageApiController::class, 'show'])->name('notifications.show');
        Route::get('/notification-preferences', [NotificationManageApiController::class, 'preferences'])->name('notification-preferences.show');
        Route::put('/notification-preferences', [NotificationManageApiController::class, 'savePreferences'])->name('notification-preferences.update');
        Route::get('/notification-rules', [NotificationManageApiController::class, 'rules'])
            ->middleware('can:notification.rules')->name('notification-rules.index');
        Route::post('/notification-rules', [NotificationManageApiController::class, 'storeRule'])
            ->middleware('can:notification.rules')->name('notification-rules.store');
        Route::put('/notification-rules/{rule}', [NotificationManageApiController::class, 'updateRule'])
            ->whereNumber('rule')->middleware('can:notification.rules')->name('notification-rules.update');
        Route::post('/notification-rules/{rule}/test', [NotificationManageApiController::class, 'testRule'])
            ->whereNumber('rule')->middleware('can:notification.rules')->name('notification-rules.test');
        Route::get('/notification-templates', [NotificationManageApiController::class, 'templates'])
            ->middleware('can:notification.templates')->name('notification-templates.index');
        Route::post('/notification-templates', [NotificationManageApiController::class, 'storeTemplate'])
            ->middleware('can:notification.templates')->name('notification-templates.store');
        Route::post('/notification-templates/{template}/publish', [NotificationManageApiController::class, 'publishTemplate'])
            ->whereNumber('template')->middleware('can:notification.templates.publish')->name('notification-templates.publish');
        Route::get('/notification-deliveries', [NotificationManageApiController::class, 'deliveries'])
            ->middleware('can:notification.deliveries')->name('notification-deliveries.index');
        Route::post('/notification-deliveries/{job}/retry', [NotificationManageApiController::class, 'retryDelivery'])
            ->middleware('can:notification.retry')->name('notification-deliveries.retry');
        Route::get('/notification-health', [NotificationManageApiController::class, 'health'])
            ->middleware('can:notification.deliveries')->name('notification-health');

        /*
         * "আমি কে, আর আমি কী দেখব" — অ্যাপের প্রথম প্রশ্ন।
         *
         * ── কেন কোনো `can:` চাবি নেই ────────────────────────────────
         * এই দরজাটা কোনো ব্যবসার ডেটা দেয় না; সে কেবল বলে **তুমি কে**।
         * আলাদা অনুমতি চাওয়া মানে ঢুকতে পারা মানুষকে নিজের নাম জানতে
         * বাধা দেওয়া — ঠিক যে কারণে `logout` আর `profile`-এও চাবি নেই।
         *
         * ⓘ পাহারা তবু আছে, আর দুইটা: `auth:sanctum` (কে), আর গ্রুপের
         * `abilities:` (কোন টোকেন)। refresh টোকেনে এটা খোলে না।
         *
         * ⚠️ এখানে যা যায় তা **কী দেখানো যাবে**, "কী করা যাবে" নয় —
         * প্রতিটা দরজা নিজে নিজের অনুমতি দেখে ([[MeController]])।
         */
        Route::get('/me', MeController::class)->name('me');
        // ⭐ নিজের ভাষা — ওয়েবের একই নিয়মে ([[UserLocale]], ০.৪.৪৩)
        Route::patch('/me/locale', \App\Http\Controllers\Api\MeLocaleController::class)->name('me.locale');

        /*
         * ⭐ প্রোফাইল মেনু — আমার ছবি আর আমার ফোনগুলো (অ্যাপ ০.৪.৪১; a6, ২০ অক্টোবর ২০২৬)।
         *
         * ⓘ `/me`-র মতোই `can:` নেই: নিজের মুখ, নিজের ফোন — ঢুকতে পারা মানুষকে নিজের ছবি বদলাতে বা চুরি যাওয়া ফোন বের
         * করতে বাধা দেওয়ার কারণ নেই। ⛔ পাহারা নিয়ামকে: কেবল নিজের সারি ([[MePhotoController]], [[MeDevicesController]]),
         * অন্যের ফোনের id ৪০৪; ছবির দরজায় সহকর্মী-যাচাই ([[UserPhotoController]])। ⚠️ আপলোডে আলাদা সীমা — মিনিটে ১০টা।
         */
        Route::post('/me/photo', [\App\Http\Controllers\Api\MePhotoController::class, 'store'])
            ->middleware('throttle:10,1,me-photo')->name('me.photo.store');
        Route::delete('/me/photo', [\App\Http\Controllers\Api\MePhotoController::class, 'destroy'])
            ->middleware('throttle:10,1,me-photo')->name('me.photo.destroy');
        Route::get('/users/{user}/photo', [\App\Http\Controllers\UserPhotoController::class, 'show'])
            ->where('user', '[0-9A-Za-z-]{1,64}')->name('users.photo');

        /*
         * ⭐ প্রোফাইল পাতা, মলাট ছবি আর আজকের তিন সংখ্যা (২০ নভেম্বর ২০২৬)। ⓘ ছবির একই নিয়ম: নিজের মলাট নিজে বদলান
         * (মিনিটে ১০টা), অন্যের মলাট আর পাতা কেবল সহকর্মী দেখেন ([[UserCoverController]], [[ProfileApiController]])।
         */
        Route::get('/me/profile', [\App\Http\Controllers\Api\ProfileApiController::class, 'me'])->name('me.profile');
        Route::get('/users/{user}/profile', [\App\Http\Controllers\Api\ProfileApiController::class, 'show'])
            ->where('user', '[0-9A-Za-z-]{1,64}')->name('users.profile');
        Route::post('/me/cover', [\App\Http\Controllers\Api\MeCoverController::class, 'store'])
            ->middleware('throttle:10,1,me-cover')->name('me.cover.store');
        Route::delete('/me/cover', [\App\Http\Controllers\Api\MeCoverController::class, 'destroy'])
            ->middleware('throttle:10,1,me-cover')->name('me.cover.destroy');
        Route::get('/users/{user}/cover', [\App\Http\Controllers\UserCoverController::class, 'show'])
            ->where('user', '[0-9A-Za-z-]{1,64}')->name('users.cover');
        Route::get('/me/today', \App\Http\Controllers\Api\MeTodayController::class)->name('me.today');

        Route::get('/me/devices', [\App\Http\Controllers\Api\MeDevicesController::class, 'index'])->name('me.devices.index');
        Route::delete('/me/devices/{device}', [\App\Http\Controllers\Api\MeDevicesController::class, 'destroy'])
            ->where('device', '[0-9a-f]{32}')->middleware('throttle:30,1,me-devices')->name('me.devices.destroy');

        // ⭐ ফোনের FCM টোকেন — নিজের ফোনে নিজের টোকেন ([[PushTokenController]], ২ অক্টোবর ২০২৬)
        Route::post('/devices/push-token', PushTokenController::class)->name('devices.push_token');

        /*
         * ⭐ কোম্পানি ও শাখা বদল — ফোনের সুইচার (১ অক্টোবর ২০২৬)।
         *
         * ⓘ `/me`-র মতোই `can:` নেই: এটা নিজের জায়গা বদলানো, ব্যবসার ডেটা নয় —
         * ওয়েবের `company.switch`/`branch.switch`-ও কেবল লগইন চায়। ⛔ পাহারা
         * নিয়মে: সদস্যপদ আর শাখার নাগাল ([[User::switchCompany()]]), আর
         * `abilities:app` — refresh টোকেনে খোলে না।
         */
        Route::post('/workspace', WorkspaceApiController::class)->name('workspace');

        /*
         * ⭐ অ্যাপের ভিতরে ওয়েবের পর্দা — একবারের চাবি (মালিক, ১৩ অক্টোবর ২০২৬: "web e na dhuke jar jar kaj 100% app ei korte pare")।
         * ⓘ `can:` নেই: চাবি মানুষটাকে ওয়েবে তাঁর নিজের চেয়ে বেশি কিছু দেয় না — প্রতিটা ওয়েব-পর্দা নিজের পাহারা দেখে।
         * ⛔ পাহারা নিয়ামকে ([[WebHandoffApiController]]): কোম্পানির সুইচ, হ্যান্ডসেট, গন্তব্য, দুই ধাপ; জনপ্রতি মিনিটে ৩০।
         */
        Route::post('/web-handoff', \App\Http\Controllers\Api\WebHandoffApiController::class)
            ->middleware('throttle:30,1,web-handoff')
            ->name('web-handoff');

        /*
         * "আজ কেমন গেল" — চুক্তি §৮। ⚠️ `can:` নেই, ইচ্ছা করে: প্রতিটা ঘর
         * নিজের চাবি দেখে, আর চাবি না থাকলে ঘরটাই যায় না
         * ([[DashboardTodayController]])।
         */
        Route::get('/dashboard/today', DashboardTodayController::class)->name('dashboard.today');
        // ⭐ ফোনের হোম-স্ক্রিন উইজেট — সব উইজেটের সারাংশ এক ডাকে, অনুমতি আর ফোন-সুইচ ধরে, etag সহ (পরিকল্পনা ৪, অংশ ৯)
        Route::get('/widgets/summary', \App\Http\Controllers\Api\WidgetSummaryController::class)->name('widgets.summary');

        /*
         * ⭐ মডিউলের ড্যাশবোর্ড — মজুদ, বিক্রি, হিসাব … (মালিক, ৪ অক্টোবর ২০২৬; [[DashboardApiController]])। ওয়েবের একই
         * ইঞ্জিন, একই দরজা: চাবি মডিউলের নিজের মেনু-সারি থেকে, পদ্ধতির ভেতরে — রুটে `can:` নেই, ইচ্ছা করে।
         * ⚠️ `today`-এর পরে, যাতে `{module}` ওটা গিলে না ফেলে।
         */
        Route::get('/dashboard', [DashboardApiController::class, 'index'])->name('dashboard.index');
        Route::get('/dashboard/{module}', [DashboardApiController::class, 'show'])
            ->where('module', '[a-z_]+')->name('dashboard.module');

        /*
         * অনুমোদন — চুক্তি §৫। ⚠️ সিঙ্ক নয়: অফলাইনে কাজ করে না।
         *
         * ⓘ এখানে `can:` আছে, আর সেটা ওয়েবের সমান চাবি: ইনবক্সের মেনু আর
         * সই-দরজা দুইটাই `approval.decide` চায়। ⛔ তবু পাহারা কেবল এটা
         * নয় — কোন কাগজে কে সই দেবেন সেটা `canDecide()` ঠিক করে
         * ([[ApprovalApiController]]), আর বেতন ফোনে আসেই না।
         */
        Route::get('/approvals/pending', [ApprovalApiController::class, 'pending'])
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval', \App\Http\Middleware\AnswersUnchanged::class])
            ->name('approvals.pending');
        // ⭐ আমার পাঠানো অনুরোধ — ওয়েবের "আমার অনুরোধ"-এর একই চাবি (`approval.view`), ১৭ অক্টোবর ২০২৬
        Route::get('/approvals/mine', [ApprovalApiController::class, 'mine'])
            ->middleware(['can:approval.view', RefuseModulesOffOnThePhone::class.':approval'])
            ->name('approvals.mine');
        // ⭐ সইয়ের আগে কাগজের বিস্তারিত — মালিক, ৭ অক্টোবর ২০২৬ ("approval e kono kichui details dekhay na")
        Route::get('/approvals/{approval}/sheet', [ApprovalApiController::class, 'sheet'])
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval'])
            ->name('approvals.sheet');
        Route::post('/approvals/{approval}/approve', [ApprovalApiController::class, 'approve'])
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval', \App\Http\Middleware\RemembersAPhoneWrite::class])
            ->name('approvals.approve');
        Route::post('/approvals/{approval}/reject', [ApprovalApiController::class, 'reject'])
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval', \App\Http\Middleware\RemembersAPhoneWrite::class])
            ->name('approvals.reject');
        // ⭐ সংশোধনে ফেরত — ওয়েবের একই নিয়ম ([[ApprovalEngine::sendBack()]], ১৪ অক্টোবর ২০২৬)
        Route::post('/approvals/{approval}/send-back', [ApprovalApiController::class, 'sendBack'])
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval', \App\Http\Middleware\RemembersAPhoneWrite::class])
            ->name('approvals.send_back');

        /*
         * ⭐ ফোনের ইনবক্স, ওয়েবের চার ট্যাব আর একই নিয়মে — অনুমোদন ভাগ ৩, দফা ২১ (পরিকল্পনার পাতা ৬)। ⓘ একসাথে অনুমোদনের
         * পথ এক অংশের (`bulk-approve`): দুই অংশের `/approvals/bulk/approve` উপরের `/approvals/{approval}/approve`-এ পড়ত।
         */
        Route::get('/approvals/inbox', [ApprovalApiController::class, 'inbox'])
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval'])
            ->name('approvals.inbox');
        Route::get('/approvals/{approval}/attachments/{attachment}', [ApprovalApiController::class, 'attachment'])
            ->whereNumber('attachment')
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval'])
            ->name('approvals.attachment');
        Route::post('/approvals/bulk-preview', [ApprovalApiController::class, 'bulkPreview'])
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval'])
            ->name('approvals.bulk_preview');
        Route::post('/approvals/bulk-approve', [ApprovalApiController::class, 'bulkApprove'])
            ->middleware(['can:approval.decide', RefuseModulesOffOnThePhone::class.':approval', \App\Http\Middleware\RemembersAPhoneWrite::class])
            ->name('approvals.bulk_approve');

        /*
         * রিপোর্ট — চুক্তি §৯। ⚠️ `can:` নেই, ইচ্ছা করে: প্রতিটা রিপোর্টের
         * নিজের চাবি আছে (`ReportDefinition::$permission`), আর দরজা একটাই।
         * ⓘ তালিকা ছাঁকা হয়, পাতায় চাবি না থাকলে ৪০৩ ([[ReportApiController]])।
         */
        Route::get('/reports', [ReportApiController::class, 'index'])->name('reports.index');
        Route::get('/reports/{key}', [ReportApiController::class, 'show'])->name('reports.show');
        // ⭐ ছাঁকনির বাছাই-তালিকা — ফোনের সাধারণ রিপোর্ট-পর্দার মাথা (১৭ অক্টোবর ২০২৬)
        Route::get('/reports/{key}/choices', [ReportApiController::class, 'choices'])->name('reports.choices');
        Route::get('/reports/{key}/choices/{filter}', [ReportApiController::class, 'search'])->where('filter', '[a-z_]+')->name('reports.choices.search');

        /*
         * নথি ও রপ্তানি — চুক্তি §১০। ⚠️ `can:` নেই, ইচ্ছা করে: কাগজ এগারো
         * রকম, প্রতিটার চাবি ওয়েবের ছাপার রুটের নিজের `can:` ([[DocumentApiController]]),
         * আর রপ্তানির চাবি রিপোর্টের নিজের ([[ReportExportApiController]])।
         *
         * ⓘ `/reports/{slug}/export` উপরের `/reports/{key}`-এর সাথে ঠোকে না:
         * `{key}` একটা অংশই ধরে (স্ল্যাশ নয়), তাই `…/export` ওখানে মেলেই না।
         */
        Route::get('/documents/{type}/{id}/pdf', [DocumentApiController::class, 'pdf'])->name('documents.pdf');
        Route::get('/documents/{type}/{id}/papers', [DocumentApiController::class, 'papers'])->name('documents.papers');
        Route::get('/reports/{slug}/export', ReportExportApiController::class)->name('reports.export');

        /*
         * ⭐ লেনদেনের তালিকা আর পাতা, ফোনের নিজের পর্দায় (মালিক, ১৭ অক্টোবর ২০২৬; [[PhonePaperApiController]])। ⚠️ `can:` নেই,
         * ইচ্ছা করে: ধরন সতেরো রকম, প্রতিটার চাবি ওয়েবের তালিকার নিজের ([[PhonePaper::permission()]]), দরজা একটাই।
         */
        Route::get('/papers/{key}', [\App\Http\Controllers\Api\PhonePaperApiController::class, 'index'])
            ->where('key', '[a-z_]+')->name('papers.index');
        Route::get('/papers/{key}/{id}', [\App\Http\Controllers\Api\PhonePaperApiController::class, 'show'])
            ->where('key', '[a-z_]+')->name('papers.show');

        /*
         * ⭐ পার্টিকে WhatsApp ও SMS — কাগজের পাতা থেকে (ধাপ ৩, মালিকের "ok" ২৩ নভেম্বর ২০২৬; [[PartyMessageApiController]],
         * চুক্তি docs/"Contract — পার্টিকে WhatsApp ও SMS (অ্যাপ).md")। ⚠️ `can:` নেই, ইচ্ছা করে: চাবি কাগজের ওয়েবের ছাপার রুটের
         * নিজের, ওয়েবের "পাঠান" বাক্সের একই পাহারায় ([[PartyMessageGuard]])। ⓘ লেখার তিন দরজা ফোনের চাবি মনে রাখে
         * (`Idempotency-Key`, বাধ্যতামূলক — নতুন দরজার নিয়ম) — একই চাপ দুইবার এলে পার্টি দুইটা SMS পায় না; জনপ্রতি মিনিটে ৩০।
         */
        Route::get('/party-messages/compose', [\App\Http\Controllers\Api\PartyMessageApiController::class, 'compose'])
            ->name('party_messages.compose');
        Route::get('/party-messages', [\App\Http\Controllers\Api\PartyMessageApiController::class, 'index'])
            ->name('party_messages.index');
        Route::post('/party-messages/whatsapp', [\App\Http\Controllers\Api\PartyMessageApiController::class, 'whatsapp'])
            ->middleware(['throttle:30,1,party-messages', \App\Http\Middleware\RemembersAPhoneWrite::class.':required'])
            ->name('party_messages.whatsapp');
        Route::post('/party-messages/sms', [\App\Http\Controllers\Api\PartyMessageApiController::class, 'sms'])
            ->middleware(['throttle:30,1,party-messages', \App\Http\Middleware\RemembersAPhoneWrite::class.':required'])
            ->name('party_messages.sms');
        Route::post('/party-messages/{publicId}/resend', [\App\Http\Controllers\Api\PartyMessageApiController::class, 'resend'])
            ->whereUuid('publicId')
            ->middleware(['throttle:30,1,party-messages', \App\Http\Middleware\RemembersAPhoneWrite::class.':required'])
            ->name('party_messages.resend');
    });

Route::prefix('v1')
    ->middleware([
        'auth:sanctum',
        // ⛔ জনপ্রতি থলে, টোকেনের পরে ([[AppServiceProvider]]-এর `app`; অডিট ফোন ⓘ১৯)
        'throttle:app',

        /*
         * ⚠️ `abilities:sync` — refresh টোকেন এখানে ঢুকতে পারবে না।
         *
         * এটা না থাকলে চুরি যাওয়া একটা refresh টোকেন দিয়েই সরাসরি
         * সিঙ্কের সব দরজা খোলা যেত, আর access টোকেনের ছোট মেয়াদটার
         * পুরো মানেই থাকত না।
         */
        'abilities:'.AuthController::ACCESS,

        ResolveCompanyContext::class,
    ])
    ->name('api.')
    ->group(function (): void {

        Route::prefix('sync')->name('sync.')->group(function (): void {

            // এই সার্ভার কী সিঙ্ক করতে পারে — ফোন এখান থেকেই পরিকল্পনা বানায়।
            Route::get('/capabilities', [SyncController::class, 'capabilities'])
                ->name('capabilities');

            /*
             * দ্বন্দ্বের দরজা দুইটা মডিউলের রুটের **আগে**, ইচ্ছে করে।
             *
             * নিচের `{module}` যেকোনো শব্দ ধরে, তাই `conflicts` পরে
             * বসালে সেটা একটা মডিউলের নাম হিসেবে পড়া হত আর ৪০৪ দিত।
             * ঠিক এই ফাঁদটা Accounts-এর `/reports/{slug}`-এও আছে, আর
             * সেখানেও একই সমাধান।
             */
            /*
             * ⚠️ এই দুইটাই বাকিগুলোর ব্যতিক্রম — এখানে দরজাতেই চাবি।
             *
             * একটা দ্বন্দ্বের সারিতে **ফোনের রূপ আর সার্ভারের রূপ
             * দুইটাই** থাকে, অর্থাৎ ওটা দুই পাশের যোগফলের চেয়ে বেশি
             * গোপন। যিনি অর্ডার দেখতে পান তিনি এটা দেখতে পাওয়ার কথা নয়,
             * তাই ছাঁকনিটা রেকর্ডের ধরন ধরে নয়, দরজা ধরেই।
             *
             * অডিটের চাবিটাই ধার করা হয়েছে, নতুন একটা বানানো হয়নি —
             * প্রশ্নটা একই ধরনের ("আগে কী ছিল, পরে কী হলো"), আর নতুন
             * `PermissionKey` মানে কাউকে আলাদা করে দিতে হত, নাহলে
             * পর্দাটা সবার জন্য ৪০৩ হত।
             */
            Route::get('/conflicts', [SyncController::class, 'conflicts'])
                ->middleware('can:governance.audit.view')
                ->name('conflicts');
            /*
             * ⛔ মেটানো একটা **কাজ**, পড়া নয় — নিজের চাবি (৩০ সেপ্টেম্বর ২০২৬)। আগে
             * নিরীক্ষকের পড়ার চাবিতেই দ্বন্দ্ব মিটিয়ে সারি থেকে সরানো যেত।
             */
            Route::post('/conflicts/{conflict}/resolve', [SyncController::class, 'resolveConflict'])
                ->middleware('can:governance.sync.resolve')
                ->name('conflicts.resolve');

            Route::post('/{module}/push', [SyncController::class, 'push'])
                ->middleware(RefuseModulesOffOnThePhone::class)
                ->name('push');
            Route::get('/{module}/pull', [SyncController::class, 'pull'])
                ->middleware(RefuseModulesOffOnThePhone::class)
                ->name('pull');
            Route::post('/{module}/pull-complete', [SyncController::class, 'pullComplete'])
                ->middleware(RefuseModulesOffOnThePhone::class)
                ->name('pull-complete');
            Route::get('/{module}/last-sync', [SyncController::class, 'lastSync'])
                ->middleware(RefuseModulesOffOnThePhone::class)
                ->name('last-sync');
        });
    });

/*
 * ⭐ কোম্পানির খোলা API (কেবল পড়া) আর SCIM 2.0 — ১৬ ডিসেম্বর ২০২৬, প্ল্যাটফর্ম চালু থাকলে কেবল।
 * চাবি: কোম্পানির "সংযোগ" পাতা (`/integrations`), `Authorization: Bearer mgo_…`। প্রসঙ্গ চাবি থেকে ([[AuthenticatesCompanyKey]])।
 */
// ⓘ চাবি থেকে কোম্পানি — স্থগিত বা বন্ধ কোম্পানির চাবি ৪০৪ ([[GuardsGuestApiRoutes]], ১৯ ডিসেম্বর ২০২৬)
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::prefix('open/v1')->middleware(\App\Http\Middleware\AuthenticatesCompanyKey::class.':read')->name('api.open.')->group(function (): void {
        $c = \App\Http\Controllers\Platform\OpenApiController::class;
        Route::get('/company', [$c, 'company'])->name('company');
        Route::get('/customers', [$c, 'customers'])->name('customers');
        Route::get('/products', [$c, 'products'])->name('products');
        Route::get('/sales-invoices', [$c, 'salesInvoices'])->name('sales_invoices');
    });

    Route::prefix('scim/v2')->middleware(\App\Http\Middleware\AuthenticatesCompanyKey::class.':scim')->name('api.scim.')->group(function (): void {
        $c = \App\Http\Controllers\Platform\ScimController::class;
        Route::get('/ServiceProviderConfig', [$c, 'config'])->name('config');
        Route::get('/Users', [$c, 'index'])->name('users');
        Route::post('/Users', [$c, 'store'])->name('users.store');
        Route::get('/Users/{id}', [$c, 'show'])->whereNumber('id')->name('users.show');
        Route::put('/Users/{id}', [$c, 'replace'])->whereNumber('id')->name('users.replace');
        Route::patch('/Users/{id}', [$c, 'patch'])->whereNumber('id')->name('users.patch');
        Route::delete('/Users/{id}', [$c, 'destroy'])->whereNumber('id')->name('users.destroy');
    });
});
