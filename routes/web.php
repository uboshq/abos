<?php

declare(strict_types=1);

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LicenceController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\ModuleDashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationPushController;
use App\Http\Controllers\PaperHistoryController;
use App\Http\Controllers\PaperShareController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportCenterController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SharedPaperController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

/*
 * শেলের নিজের রুট। মডিউলের রুট এখানে নয় — প্রতিটা মডিউল নিজের
 * Routes/web.php রাখে আর ModuleServiceProvider সেটা নিজে থেকে নিবন্ধন করে
 * (সেকশন ১৯.৩)। এখানে মডিউলের নাম লিখলে "কোর না ছুঁয়ে নতুন মডিউল"
 * কথাটাই মিথ্যা হয়ে যায়।
 */

Route::middleware('auth')->group(function () {
    Route::get('/', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    // ⭐ হোমের সাজ — কেবল নিজের (মালিক, ৪ অক্টোবর ২০২৬: "লেআউট সাজান")
    Route::post('/home/layout', [WorkspaceController::class, 'saveLayout'])->name('home.layout');
    // ⭐ বাঁ রেলের নিজের সাজ — পিন আর ক্রম, কেবল নিজের সারিতে (মালিক, ২৪ অক্টোবর ২০২৬)
    Route::post('/rail/layout', [WorkspaceController::class, 'saveRail'])->name('rail.layout');

    /*
     * ⭐ কাগজের অবস্থা — আর এই পর্দাটা তালার বাইরে।
     *
     * ⓘ [[RefuseWorkWithoutALicence]] বাকি সব পথ বন্ধ করে এখানে পাঠায়।
     * ⛔ এটাও তালাবদ্ধ হলে মানুষ একটা অন্তহীন চক্রে পড়তেন — তালাবদ্ধ
     * পর্দা থেকে তালাবদ্ধ পর্দায়, আর কোথাও কারণ লেখা থাকত না।
     *
     * ⚠️ `auth`-এর ভিতরেই, কারণ কাগজের বিবরণ (ক্রেতার নাম, মেয়াদ)
     * বাইরের কারো দেখার কথা নয় — কেবল তালাটার বাইরে, লগইনের নয়।
     */
    Route::get('/licence', [LicenceController::class, 'show'])->name('licence.show');

    /*
     * উপরের খোঁজার ঘরের পিছনের তার।
     *
     * ⓘ `data-no-prefetch` লাগে না — এটা কোনো লিংক নয়, JavaScript
     * নিজে ডাকে। ⚠️ কিন্তু লেআউটের speculation rules `/*` ধরে prefetch
     * করে, আর এই ঠিকানায় `?q=` ছাড়া কেউ আসে না, তাই ওটা নিরীহ।
     *
     * ⚠️ গতিসীমা — ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬: প্রতিটা খোঁজা ~৭০টা টেবিলে পূর্ণ `LIKE`, আর দরজায় সীমা ছিল না।
     * ⓘ মিনিটে ১২০ — টাইপের সাথে খোঁজা ২০০ মি.সে. থামে ([[shell.js]]), তাই মানুষের হাতে এর কাছেও যায় না; লেখার দৈর্ঘ্যও
     * বাঁধা ([[SearchEngine::MAX_TERM]])।
     */
    Route::get('/search', SearchController::class)->middleware('throttle:120,1,search')->name('search');

    /*
     * মডিউলের নিজস্ব ড্যাশবোর্ড — মালিকের নির্দেশ, ২ সেপ্টেম্বর ২০২৬।
     *
     * ── কেন `/dashboard/{module}`, `/inventory/dashboard` নয় ────────
     * দ্বিতীয়টা দেখতে সুন্দর, কিন্তু তাতে বারোটা মডিউলের রুট ফাইলে
     * বারোটা প্রায়-একই লাইন লিখতে হত, আর নতুন মডিউল ওটা লিখতে ভুলে
     * গেলে ড্যাশবোর্ডটা **নীরবে থাকত না**।
     *
     * এখানে রুট একটাই, আর মডিউল কেবল `module.php`-তে ঘোষণা করে।
     * অনুমতি ইঞ্জিন দেখে, সংখ্যা ধরে ধরে।
     */
    Route::get('/dashboard/{module}', [ModuleDashboardController::class, 'show'])
        ->name('module.dashboard');
    Route::get('/components', [WorkspaceController::class, 'components'])->name('components');

    /*
     * ডকুমেন্টের কাগজপত্র — যেকোনো মডিউলের যেকোনো ডকুমেন্টে।
     *
     * শেলের রুট, কারণ কাগজ কোনো একটা মডিউলের জিনিস নয়। তবু এখানে
     * কোনো মডিউলের নাম নেই: কাগজটা কার, সেটা (source_type, id) জোড়া
     * থেকেই বেরোয় — ঠিক যেভাবে ড্রিল-ডাউন কাজ করে।
     */
    Route::post('/attachments', [AttachmentController::class, 'store'])->name('attachment.store');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'download'])
        ->whereNumber('attachment')->name('attachment.download');
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])
        ->whereNumber('attachment')->name('attachment.destroy');

    /*
     * বিজ্ঞপ্তি — খোলা ও পড়া, আর নিজের পাতা "আমার বিজ্ঞপ্তি"।
     *
     * ⭐ বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ১ (মালিকের স্পেক §৯, ১০ অক্টোবর ২০২৬): নিজের সব খবরের পাতা, একটা একটা পড়া ও আর্কাইভ,
     * বাছাগুলো একসাথে, আর polling-এর জন্য না-পড়া গোনা। ⓘ সবই নিজের খবরে — কারও চাবি লাগে না, অন্যেরটায় ৪০৩।
     */
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])
        ->middleware('throttle:30,1,web.notifications.unread-count')->name('notifications.unread-count');
    Route::post('/notifications/bulk', [NotificationController::class, 'bulk'])->name('notifications.bulk');
    // ⭐ এই ব্রাউজারে Web Push — নিজের সাবস্ক্রিপশন (ধাপ ২)
    Route::post('/notifications/push/subscribe', [NotificationPushController::class, 'subscribe'])
        ->middleware('throttle:10,1,web.notifications.push.subscribe')->name('notifications.push.subscribe');
    Route::post('/notifications/push/unsubscribe', [NotificationPushController::class, 'unsubscribe'])
        ->middleware('throttle:10,1,web.notifications.push.unsubscribe')->name('notifications.push.unsubscribe');
    Route::get('/notifications/{notification}', [NotificationController::class, 'open'])
        ->whereNumber('notification')->name('notifications.open');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])
        ->whereNumber('notification')->name('notifications.read');
    Route::post('/notifications/{notification}/archive', [NotificationController::class, 'archive'])
        ->whereNumber('notification')->name('notifications.archive');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])
        ->name('notifications.read-all');
    // ⭐ উপরের হলুদ ব্যানার একবার বন্ধ — এই লগইনে (পাতা সাজানো ধাপ ১, ১০ অক্টোবর ২০২৬; [[StatusNotices::forBanner()]])
    // ⛔ চাবি ছাড়া — এটা মাঝখানের পপআপের "পরে মনে করাবেন"-এরও দরজা ([[shell.day-check]]), আর পপআপ যায় দিন বন্ধ আর মাস বন্ধের
    //   চাবিওয়ালার কাছেও, যাঁর ব্যাকআপ দেখার চাবি নেই। আগে এখানে `can:backup.view` ছিল: মাস বন্ধকারী "পরে" চাপলে ৪০৩, পপআপ আর
    //   সরত না — মালিকের নিয়ম "পপআপ কাজ আটকায় না" ভাঙত (ম্যাক, ১.৩.৮; ২১ নভেম্বর ২০২৬)। লেখে কেবল নিজের লগইনের সেশনে।
    Route::post('/notifications/banner/close', [NotificationController::class, 'closeBanner'])
        ->name('notifications.banner.close');

    /*
     * কে কোন খবর পেতে চান — ২০ সেপ্টেম্বর ২০২৬, মালিকের *"বিজ্ঞপ্তির
     * সেটিংস ta koro"*। ⓘ স্থির পথ, তাই /{notification}-এর নিচে বসলেও
     * সমস্যা নেই: ঐ রুটে `whereNumber` আছে, তাই "settings" ওখানে মেলে না।
     */
    Route::get('/notifications/settings', [NotificationController::class, 'settings'])
        ->name('notifications.settings');

    // ⭐ নতুন কী এল — নিচের বারের সংস্করণে চাপলে; লগইন করা সবার, চাবি ছাড়া (মালিক, ২৪ অক্টোবর ২০২৬)
    Route::get('/whats-new', \App\Http\Controllers\ReleaseNotesController::class)->name('release.notes');
    Route::put('/notifications/settings', [NotificationController::class, 'updateSettings'])
        ->name('notifications.settings.update');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar');
    Route::delete('/profile/avatar', [ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove');

    /*
     * ⭐ একজনের মুখ — কেবল সহকর্মীর চোখে (মালিক, a6, ২০ অক্টোবর ২০২৬)। ⚠️ আগে `/storage/avatars/…`, লগইন ছাড়াই খোলা।
     * ⓘ `can:` নেই: পাহারা নিয়ামকে — একই চালু কোম্পানির চালু সদস্য না হলে ৪০৪ ([[UserPhotoController]])। ফোনের যমজ `api.users.photo`।
     */
    Route::get('/users/{user}/photo', [\App\Http\Controllers\UserPhotoController::class, 'show'])
        ->where('user', '[0-9A-Za-z-]{1,64}')->name('users.photo');

    /*
     * ⭐ প্রোফাইল পাতা আর মলাট ছবি (২০ নভেম্বর ২০২৬)। ⓘ মলাটের পাহারা মুখেরই — সহকর্মী না হলে ৪০৪ ([[UserCoverController]]);
     * ফোনের যমজ `api.users.cover`। নিজের পাতা `/me`, সহকর্মীর `/people/{public_id}`।
     */
    /*
     * ⭐ খসড়ার প্রশ্ন — "এই ফর্ম জমা হয়েছিল?" ([[FormDraftController]], গভীর অডিট ২১ ডিসেম্বর ২০২৬)। ⓘ নামসহ থ্রটল — অন্য রুটের সাথে এক গোনা নয়।
     */
    Route::get('/form-draft/{token}', [\App\Http\Controllers\FormDraftController::class, 'state'])
        ->where('token', '[0-9a-f-]{36}')->middleware('throttle:120,1,form-draft')->name('form_draft.state');

    // ⭐ পেছনে তৈরি তালিকার ফাইল — কেবল নিজের ([[ExportFileController]])
    Route::get('/me/exports', [\App\Http\Controllers\ExportFileController::class, 'index'])
        ->middleware('can:system_admin.list.export')->name('me.exports');
    Route::get('/me/exports/{file}/download', [\App\Http\Controllers\ExportFileController::class, 'download'])
        ->whereUuid('file')->middleware('can:system_admin.list.export')->name('me.exports.download');

    Route::get('/me', [\App\Http\Controllers\ProfilePageController::class, 'me'])->name('me.profile');
    Route::delete('/me/devices/{device}', [\App\Http\Controllers\ProfilePageController::class, 'forgetDevice'])
        ->where('device', '[0-9a-f]{32}')->name('me.devices.forget');
    Route::get('/people/{user}', [\App\Http\Controllers\ProfilePageController::class, 'show'])
        ->where('user', '[0-9A-Za-z-]{1,64}')->name('people.profile');
    Route::post('/profile/cover', [\App\Http\Controllers\ProfileCoverController::class, 'store'])->name('profile.cover');
    Route::delete('/profile/cover', [\App\Http\Controllers\ProfileCoverController::class, 'destroy'])->name('profile.cover.remove');
    Route::get('/users/{user}/cover', [\App\Http\Controllers\UserCoverController::class, 'show'])
        ->where('user', '[0-9A-Za-z-]{1,64}')->name('users.cover');

    /*
     * পাসওয়ার্ড বদল — নিজের, আর তাই নিজের পথ।
     *
     * ⚠️ পরিচয়ের ফর্মটার সাথে জোড়া হয়নি, আর সেটা ইচ্ছাকৃত: নাম ঠিক
     * করতে গিয়ে পাসওয়ার্ডের ঘর খালি থাকলে হয় ফর্ম আটকে যেত, নয়তো
     * পাসওয়ার্ড মুছে যেত। ⓘ একই কারণে ছবি, নাম আর ছবি-মোছা আগে থেকেই
     * তিনটা আলাদা ফর্ম।
     */
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        // ⛔ খোলা কম্পিউটারে বসে চলতি পাসওয়ার্ড আন্দাজের দরজা নয় — ইমেইল আর দুই ধাপেও একই (২৯ ডিসেম্বর ২০২৬)
        ->middleware('throttle:5,1,profile-password')->name('profile.password');
    // ⭐ নিজের কাউন্টার-পিন (মালিক, ১৫ ডিসেম্বর ২০২৬)
    Route::put('/profile/counter-pin', [ProfileController::class, 'updateCounterPin'])
        ->middleware(['can:sales.pos', 'throttle:6,1,web.profile.counter_pin'])->name('profile.counter_pin');

    /*
     * ইমেইল বদলানোর অনুরোধ — এখানে কিছুই বদলায় না, কেবল চিঠি যায়।
     * ⓘ নিশ্চিতকরণের পথটা নিচে, লগইনের বাইরে।
     */
    Route::post('/profile/email', [ProfileController::class, 'requestEmailChange'])
        ->middleware('throttle:5,1,profile-email')->name('profile.email.request');

    Route::get('/appearance', [WorkspaceController::class, 'appearance'])->name('appearance');
    Route::post('/appearance', [WorkspaceController::class, 'saveAppearance'])->name('appearance.save');

    /*
     * দুই ধাপের লগইন — নিজের অ্যাকাউন্টে, তাই নিজের পর্দা।
     *
     * প্রশাসকের হাতে দিলে সেটা "চালু করে দেওয়া" হত, আর যাঁর ফোনে অ্যাপ
     * নেই তিনি নিজের ব্যবস্থা থেকে বাইরে থাকতেন। চেহারা বা প্রোফাইলের
     * মতোই — নিজের সিদ্ধান্ত।
     */
    Route::get('/two-step', [MfaController::class, 'show'])->name('mfa');
    Route::post('/two-step', [MfaController::class, 'begin'])->name('mfa.begin');
    Route::post('/two-step/confirm', [MfaController::class, 'confirm'])->middleware('throttle:10,1,mfa-confirm')->name('mfa.confirm');
    Route::delete('/two-step', [MfaController::class, 'destroy'])->middleware('throttle:5,1,mfa-off')->name('mfa.destroy');
    // ⭐ নতুন আটটা ব্যাকআপ কোড — পাসওয়ার্ড দিয়ে (লগইনের নমুনা ৭ ডিসেম্বর ২০২৬, পর্দা ২৭); ⛔ পাসওয়ার্ড আন্দাজের দরজা নয়
    Route::post('/two-step/codes', [MfaController::class, 'codes'])->middleware('throttle:5,1,mfa-codes')->name('mfa.codes');

    /*
     * ⭐ আঙুল বা মুখ (passkey) আর "আমার ডিভাইস ও লগইন" — লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ১৪–১৬, ২৭; [[PasskeyController]])।
     * ⛔ প্রশ্ন আর চালু করা throttle-এ — প্রতিটা প্রশ্ন সেশনে বসে, আর চাবি খাতায়।
     */
    Route::get('/passkey/offer', [\App\Http\Controllers\PasskeyController::class, 'offer'])->name('passkey.offer');
    Route::post('/passkey/offer/later', [\App\Http\Controllers\PasskeyController::class, 'later'])->name('passkey.later');
    Route::post('/passkey/offer/never', [\App\Http\Controllers\PasskeyController::class, 'never'])->name('passkey.never');
    Route::post('/passkey/options', [\App\Http\Controllers\PasskeyController::class, 'options'])
        ->middleware('throttle:10,1,passkey-add')->name('passkey.options');
    Route::post('/passkey', [\App\Http\Controllers\PasskeyController::class, 'store'])
        ->middleware('throttle:10,1,passkey-add')->name('passkey.store');
    Route::get('/passkey/done', [\App\Http\Controllers\PasskeyController::class, 'done'])->name('passkey.done');
    Route::get('/me/devices', [\App\Http\Controllers\PasskeyController::class, 'devices'])->name('me.devices');
    // ⭐ নিজের Google / Microsoft / SSO অ্যাকাউন্ট জোড়া ও খোলা — ⛔ আবার পাসওয়ার্ড, কেবল নিজের, এই কোম্পানির ([[SingleSignOnController]])
    Route::post('/me/sso', [\App\Http\Controllers\Auth\SingleSignOnController::class, 'link'])
        ->middleware('throttle:10,1,me-sso')->name('me.sso.link');
    Route::delete('/me/sso/{link}', [\App\Http\Controllers\Auth\SingleSignOnController::class, 'unlink'])
        ->whereUuid('link')->middleware('throttle:10,1,me-sso')->name('me.sso.unlink');
    Route::delete('/me/passkeys/{passkey}', [\App\Http\Controllers\PasskeyController::class, 'destroy'])
        ->whereUuid('passkey')->name('me.passkeys.forget');
    Route::delete('/me/devices/{device}/sign-out', [\App\Http\Controllers\PasskeyController::class, 'signOutPhone'])
        ->where('device', '[0-9a-f]{32}')->name('me.devices.sign_out');
    Route::delete('/me/computers/{computer}', [\App\Http\Controllers\PasskeyController::class, 'forgetComputer'])
        ->whereUuid('computer')->name('me.computers.forget');

    // ⭐ নিষ্ক্রিয় থাকলে কত মিনিটে বেরিয়ে যাওয়া — লগইনের পরে একবার (কার্ড), আর প্রোফাইল থেকে বদলানো (মালিক, ৮ ডিসেম্বর ২০২৬; [[IdleChoiceController]])
    Route::match(['get', 'post'], '/me/idle', \App\Http\Controllers\IdleChoiceController::class)
        ->middleware('throttle:20,1,me-idle')->name('me.idle');

    /*
     * ⭐ ফোনে QR — ফোনের দিক: স্ক্যান করা ঠিকানা, অনুমোদন, "না, আমি নই" (লগইনের নমুনা, পর্দা ২২; [[QrSignIn]])।
     * ⓘ ফোনে আগে থেকে ঢোকা থাকতে হয় — না থাকলে লগইন, তারপর এখানেই ফেরা। ⛔ চাবি ৪৩ অক্ষরের, অন্য কিছু ৪০৪।
     */
    Route::get('/qr/{token}', [\App\Http\Controllers\Auth\QrSignInController::class, 'open'])
        ->where('token', \App\Core\Security\QrSignIn::TOKEN_PATTERN)
        ->middleware('throttle:20,1,qr-open')->name('qr.open');
    Route::post('/qr/{token}/approve', [\App\Http\Controllers\Auth\QrSignInController::class, 'approve'])
        ->where('token', \App\Core\Security\QrSignIn::TOKEN_PATTERN)
        ->middleware('throttle:10,1,qr-decide')->name('qr.approve');
    Route::post('/qr/{token}/deny', [\App\Http\Controllers\Auth\QrSignInController::class, 'deny'])
        ->where('token', \App\Core\Security\QrSignIn::TOKEN_PATTERN)
        ->middleware('throttle:10,1,qr-decide')->name('qr.deny');

    // ⭐ "আছি" — অনেকক্ষণ কিছু না করলে বেরিয়ে যাওয়ার ঘড়ি (লগইনের নমুনা, পর্দা ২৬; [[IdleClock]]); ⓘ ব্রাউজার মিনিটে একবার
    Route::post('/idle/alive', \App\Http\Controllers\IdleAliveController::class)
        ->middleware('throttle:6,1,idle-alive')->name('idle.alive');

    /*
     * সংরক্ষিত দৃশ্য — নিজের ছাঁকনি, নাম দিয়ে রাখা।
     *
     * চেহারা, ভাষা বা প্রোফাইলের মতোই ব্যক্তিগত পছন্দ, তাই শেলের রুট।
     * একটা দৃশ্য যেকোনো তালিকার পর্দার হতে পারে, তাই কোনো একটা মডিউলের
     * ভেতরে রাখলে ওটা ভুল জায়গা হত — ঠিক কাগজপত্রের মতোই।
     *
     * `index` নেই, আর সেটা ইচ্ছাকৃত — কারণটা কন্ট্রোলারে লেখা।
     */
    Route::post('/views', [SavedViewController::class, 'store'])->name('views.store');
    // ⭐ তালিকার কলাম — কোম্পানির স্থায়ী পছন্দ ([[ListColumns]], মালিক, ২০ ডিসেম্বর ২০২৬)
    Route::post('/list-columns', \App\Http\Controllers\ListColumnsController::class)
        ->middleware(['can:system_admin.settings.manage', 'throttle:30,1,list-columns'])->name('list.columns.save');
    Route::post('/views/{savedView}/default', [SavedViewController::class, 'makeDefault'])
        ->whereNumber('savedView')->name('views.default');
    Route::delete('/views/{savedView}', [SavedViewController::class, 'destroy'])
        ->whereNumber('savedView')->name('views.destroy');

    /*
     * ⭐ রিপোর্ট সেন্টার — সব মডিউলের রিপোর্ট এক পাতায়, আর নিজের প্রিয় (রিপোর্ট সেন্টার ধাপ ১, ২ অক্টোবর ২০২৬)।
     *
     * ⓘ শেলের রুট, কোনো মডিউলের নয়: পাতাটা সব মডিউলের মেনু পড়ে। ⛔ `can:` নেই, ইচ্ছাকৃত — প্রতিটা সারি তার নিজের
     * চাবিতে ছাঁকা ([[ReportCenterController]]); চাবিহীন মানুষ খালি পাতা পান।
     */
    Route::get('/reports', [ReportCenterController::class, 'show'])->name('reports.center');

    Route::post('/company/switch', [WorkspaceController::class, 'switchCompany'])->name('company.switch');
    Route::post('/branch/switch', [WorkspaceController::class, 'switchBranch'])->name('branch.switch');
    Route::post('/branch/start-all', [WorkspaceController::class, 'startAllBranches'])->name('branch.start_all');
    // ⭐ চলতি শাখার রং — কেবল যিনি শাখা সাজাতে পারেন (`system_admin.company.manage`); মালিক, ৬ ডিসেম্বর ২০২৬ রাত
    Route::post('/branch/colour', [WorkspaceController::class, 'colourBranch'])
        ->middleware('can:system_admin.company.manage')->name('branch.colour');
    /*
     * "গ্রাহককে পাঠান" — কাগজটার গোপন লিংক বানানো।
     * ⓘ অনুমতি ঐ কাগজের ছাপার রুট থেকেই নেওয়া হয়, আলাদা ক্ষমতা নয়
     * ([[App\Http\Controllers\PaperShareController]])।
     */
    Route::post('/papers/share', [PaperShareController::class, 'store'])->name('paper.share');

    /*
     * ⭐ গোনাটার পিছনের তালিকা — "৪ বার ছাপা" চাপলে কে কখন, তা খোলে।
     * মালিকের কথা, ২০ সেপ্টেম্বর ২০২৬: *"সব জায়গায় হাইপার লিংক"*, আর
     * এই সংখ্যাটা তো গোনার জন্য নয় — জবাবদিহির জন্য।
     */
    Route::get('/papers/history', [PaperHistoryController::class, 'show'])->name('paper.history');

    /*
     * ⛔ ভুল লোককে পাঠানো লিংকটা এখনই মেরে ফেলা — ২১ সেপ্টেম্বর ২০২৬।
     * ⓘ `revoked_at` ঘরটা ছিল, লেখার পথ ছিল না (abos-8b-র অডিট, খ৪)।
     */
    Route::post('/papers/shares/{share}/revoke', [PaperShareController::class, 'revoke'])
        ->whereNumber('share')->name('paper.revoke');

    /*
     * ⭐ পার্টির WhatsApp-এ — নম্বর, লেখা আর ভাষা বেছে; খাতায় লিখে তারপর wa.me (মালিকের "ok", ১০ নভেম্বর ২০২৬)।
     * ⓘ অনুমতি লিংক বাতিলের মতোই, কাগজের নিজের ছাপার রুট থেকে ([[App\Http\Controllers\PaperShareController::whatsapp()]])।
     */
    Route::post('/papers/shares/{share}/whatsapp', [PaperShareController::class, 'whatsapp'])
        ->whereNumber('share')->middleware('throttle:30,1,web.paper.whatsapp')->name('paper.whatsapp');
    // ⭐ একই লেখা SMS-এ — অফিসের ফোনের সারিতে (নমুনা ধাপ ২; [[PaperShareController::sms()]])
    Route::post('/papers/shares/{share}/sms', [PaperShareController::class, 'sms'])
        ->whereNumber('share')->middleware('throttle:30,1,web.paper.sms')->name('paper.sms');

    Route::post('/locale/switch', [WorkspaceController::class, 'switchLocale'])->name('locale.switch');
    Route::post('/theme/switch', [WorkspaceController::class, 'switchTheme'])->name('theme.switch');
    // ⭐ লিকুইড গ্লাসের নিজের বাছাই — ছবি আর কাচের নিয়ন্ত্রণ (মালিক, ২ ডিসেম্বর ২০২৬; [[GlassPrefsController]])
    Route::post('/look/glass', [\App\Http\Controllers\GlassPrefsController::class, 'update'])->middleware('throttle:120,1,web.look.glass')->name('look.glass');
    // ⭐ Material রূপের রঙের ধাঁচ — বেগুনি ডিফল্ট, Google নীল, সবুজ … (মালিক, ৩ ডিসেম্বর ২০২৬; [[MaterialColorsController]])
    Route::post('/look/material', [\App\Http\Controllers\MaterialColorsController::class, 'update'])->middleware('throttle:120,1,web.look.material')->name('look.material');
});

/*
 * ইমেইল বদলের নিশ্চিতকরণ — ⚠️ ইচ্ছাকৃতভাবে `auth`-এর **বাইরে**।
 *
 * ⓘ চিঠিটা যায় নতুন ঠিকানায়, আর সেটা তিনি হয়তো ফোনে খুলবেন যেখানে
 * ABOS-এ লগইন করা নেই। ⛔ লগইন বাধ্যতামূলক করলে তাঁকে আগে **পুরনো**
 * ঠিকানা দিয়ে ঢুকতে হত — আর যিনি ইমেইল বদলাচ্ছেন কারণ পুরনোটা আর
 * খোলেন না, তাঁর পক্ষে ওটা অসম্ভব।
 *
 * ⭐ প্রমাণটা টোকেনেই আছে: ওটা কেবল ঐ ইনবক্সে গেছে, ডাটাবেজে আছে তার
 * হ্যাশ, আর মেয়াদ এক ঘণ্টা। ⓘ পাসওয়ার্ড রিসেটের লিংকও ঠিক এই
 * যুক্তিতেই লগইনের বাইরে।
 */
Route::get('/profile/email/confirm/{token}', [ProfileController::class, 'confirmEmailChange'])
    ->name('profile.email.confirm');

/*
 * গ্রাহকের হাতে যাওয়া কাগজের লিংক — ⚠️ ইচ্ছাকৃতভাবে `auth`-এর বাইরে।
 *
 * ⓘ মালিকের সিদ্ধান্ত, ২০ সেপ্টেম্বর ২০২৬: বিল বা রসিদ হোয়াটসঅ্যাপে
 * পাঠানো যাবে। গ্রাহকের লগইন নেই, তাই লিংকটাই চাবি — অনুমান করা যায় না
 * এমন ৬৪ অক্ষর, একটা মাত্র কাগজ, আর ৩০ দিনে নিজে থেকে মৃত্যু।
 *
 * ⛔ এই পথে আর কিছুতে পৌঁছানো যায় না, আর কোনো সেশনও তৈরি হয় না —
 * বিস্তার [[App\Http\Controllers\SharedPaperController]]-এ।
 */
Route::get('/p/{token}', [SharedPaperController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')
    /*
     * ⛔ গতির সীমা — মিনিটে ৬০, নিজের নামের ঝুড়িতে (পুরো-ERP অডিট, নিরাপত্তা; fe, ১০ অক্টোবর ২০২৬;
     * [[ASharedLinkHasASpeedLimitTest]])। ⓘ লগইন নেই, তাই আইপি ধরে; চাবি অনুমান করা অসম্ভব হলেও কেউ লাখ লাখ ঠিকানা
     * ঠুকে সার্ভার ব্যস্ত রাখতে পারত, আর প্রতিটা খোলা একটা PDF আঁকে। ⚠️ নামসহ (`paper-shared`) — নামহীন সংখ্যার সীমা
     * একই আইপির অন্য দরজার সাথে এক ঝুড়ি ভাগ করত।
     */
    ->middleware('throttle:60,1,paper-shared')
    ->name('paper.shared');

/*
 * গভীর স্বাস্থ্য-পরীক্ষা — ডাটাবেস, ডিস্ক, ব্যাকআপের বয়স। `/up` থাকে কেবল
 * "বেঁচে আছে কি না"-র জন্য। ⚠️ `web` বাদ, কারণ সেশন আর কোম্পানির প্রসঙ্গ
 * নিজেরাই ডাটাবেস ছোঁয় — বিস্তার [[App\Http\Controllers\HealthController]]-এ।
 */
Route::get('/health', HealthController::class)
    ->withoutMiddleware('web')
    ->middleware('throttle:'.HealthController::PER_MINUTE.',1,health')
    ->name('health');

/*
 * ⭐ রিয়েল-টাইম সিঙ্ক — খোলা পাতার "নতুন কিছু?" (মালিক, ১০ অক্টোবর ২০২৬)। ⛔ `web` বাদ: সেশন ছুঁলে খোলা-রাখা
 * পাতা মানুষকে চিরকাল লগইন রাখত। চাবি পাতার ভেতরে, সই করা; উত্তরে কেবল সময়-চিহ্ন ([[LiveStamp]])।
 */
Route::get('/live/{key}', \App\Http\Controllers\LiveController::class)
    ->where('key', 'c[0-9]{1,10}\.[a-f0-9]{24}')
    ->withoutMiddleware('web')
    ->middleware('throttle:'.\App\Http\Controllers\LiveController::PER_MINUTE.',1,live')
    ->name('live.pulse');

require __DIR__.'/auth.php';

// ⭐ প্ল্যাটফর্ম ব্যবস্থাপনা — মালিক, ১৩ ডিসেম্বর ২০২৬ (বন্ধ থাকলে সব ৪০৪)
require __DIR__.'/platform.php';
