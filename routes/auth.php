<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordCodeController;
use App\Http\Controllers\Auth\PasswordResetController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');

    /*
     * পুরনো দ্বিতীয় দরজার ঠিকানা — এখন `/login`-এর সেই একই কাচের কার্ড (মালিক, ৭ ডিসেম্বর ২০২৬: ওয়েলকাম পেজ মোছা)।
     * ⓘ রাখা হলো কারণ পুরনো বুকমার্ক আর ভুল লগইনের ফেরত-ঠিকানা এটাই; মুছলে সেগুলো ৪০৪ হত।
     */
    Route::get('/signin', [LoginController::class, 'calm'])->name('login.calm');

    /*
     * rate limit — সেকশন ৮। শেয়ার্ড হোস্টে ব্রুট-ফোর্স সাধারণ ঘটনা।
     *
     * ── এখানে আগে যা লেখা ছিল, আর কেন সরানো হলো (৩১ আগস্ট ২০২৬) ──────
     * লেখা ছিল "৩ বারের পর ক্যাপচা আসে (সেকশন ১৬.৫); এটা তার উপরের
     * স্তর"। পুরো কোডবেসে **"captcha" শব্দটার একটাও হদিস নেই** —
     * পরিকল্পনায় ছিল, বানানো হয়নি।
     *
     * মন্তব্যটা তাই একটা মিথ্যা আশ্বাস ছিল: পরের জন পড়ে ধরে নিতেন
     * ব্রুট-ফোর্স দুই স্তরে ঢাকা, অথচ স্তর একটাই। **নেই জিনিসের কথা
     * লেখা থাকা না-লেখার চেয়ে খারাপ**, কারণ তখন কেউ আর খোঁজে না।
     *
     * ── আজ সত্যিই যা আছে ────────────────────────────────────────────
     * দুই স্তর (নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬-এ মিলিয়ে লেখা — আগের লেখা "অ্যাকাউন্ট ধরে কোনো লক নেই" পুরনো ছিল):
     *   ১. থলে `login` (AppServiceProvider) — একই IP আর একই পরিচয়ে মিনিটে ১০, একই IP থেকে মিনিটে ১২০।
     *   ২. [[LoginLock]] — একই টাইপ করা পরিচয়ে শেষ সফল লগইনের পর বারবার ভুল হলে কিছুক্ষণ তালা, যেকোনো IP থেকেই
     *      (বহু IP থেকে একটাই পাসওয়ার্ড-তালিকা চালানো এটাই থামায়)।
     * প্রতিটা চেষ্টা `login_history`-তে লেখা থাকে (LoginJournal)।
     */
    Route::post('/login', [LoginController::class, 'store'])
        // ⛔ নিজের থলে (AppServiceProvider-এর 'login') — দোকানের এক IP-তে সবাই এক থলেতে পড়তেন
        ->middleware('throttle:login')
        ->name('login.store');

    /*
     * ⛔ পাসওয়ার্ড ভুলে গেলে ফেরার পথ — ১৩ সেপ্টেম্বর ২০২৬।
     *
     * ── কেন `guest` গোষ্ঠীর ভেতরে ───────────────────────────────────
     * চারটাই এমন মানুষের জন্য যিনি ঢুকতে **পারছেন না**। ⓘ যিনি
     * ইতিমধ্যে ভেতরে, তাঁর এই পথ লাগে না — তাঁর জন্য প্রোফাইলের
     * পাসওয়ার্ড বদল, যেখানে পুরনো পাসওয়ার্ড চাওয়া যায়। `guest`
     * তাঁকে নিজে থেকেই ড্যাশবোর্ডে ফেরত পাঠায়।
     *
     * ── ⚠️ throttle, আর কেন সংখ্যাগুলো এমন ──────────────────────────
     * লগইনের দরজায় `throttle:10,1`। ⛔ রিসেটের দরজা তার চেয়ে **ঢিলা
     * হলে আক্রমণকারী কেবল এই দরজাটাই ব্যবহার করতেন** — দুইটার একটাতে
     * তালা মানে তালা নেই ([[CredentialCheck]]-এ একই কথা লেখা)।
     *
     * ⭐ চিঠি পাঠানোর দরজাটা **আরও কড়া, মিনিটে পাঁচ** — আর সেটা
     * ইচ্ছাকৃত: ওটার প্রতিটা সফল ডাক একটা ইমেইল বাইরে পাঠায়। ⓘ ঢিলা
     * রাখলে ওটা দিয়ে অন্যের ইনবক্সে চিঠি ঢালা যেত (mail bombing), আর
     * সেই সাথে আমাদের পাঠানোর সুনামও পুড়ত। ⚠️ ব্রোকারের নিজের ৬০
     * সেকেন্ডের তালা (`config/auth.php`) এর **উপরের** স্তর, বিকল্প নয়:
     * ওটা ঠিকানা ধরে, এটা IP ধরে।
     *
     * ⓘ টোকেনসহ পাতাটাও (`password.reset`) throttled — ওটা GET, কিন্তু
     * টোকেন আন্দাজ করার চেষ্টাটা ঠিক ওখানেই হত।
     */
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])
        ->name('password.request');

    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:5,1,password-email')
        ->name('password.email');

    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:10,1,password-reset')
        ->name('password.reset');

    Route::post('/reset-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:10,1,password-reset')
        ->name('password.store');

    /*
     * ⭐ নাম → কোড → নতুন পাসওয়ার্ড, লগইনের একই কার্ডে — মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ৬–৮;
     * [[PasswordCodeController]])। ⓘ উপরের লিংকের পথ রয়ে গেল — যাঁর ইনবক্সে আগের লিংক, সেটা মেয়াদ পর্যন্ত চলে।
     *
     * ⛔ throttle লিংকের পথের চেয়ে ঢিলা নয়: চিঠি পাঠানো দুইটা **একই থলেতে** (`password-email`, মিনিটে ৫) — দুই দরজা
     * দুই থলে হলে mail bombing দ্বিগুণ হত। কোড মেলানো মিনিটে ১০, আর কোডের নিজের পাঁচ-ভুলের সীমা তার উপরে
     * ([[PasswordResetCodes::MAX_TRIES]])। পর্দা দুটো (GET) কেবল সেশনের যাত্রা দেখায়, কিছু বদলায় না।
     */
    Route::post('/forgot-password/code', [PasswordCodeController::class, 'send'])
        ->middleware('throttle:5,1,password-email')
        ->name('password.code.send');

    Route::get('/forgot-password/code', [PasswordCodeController::class, 'showCode'])
        ->middleware('throttle:30,1,password-code-view')
        ->name('password.code');

    Route::post('/forgot-password/code/again', [PasswordCodeController::class, 'again'])
        ->middleware('throttle:5,1,password-email')
        ->name('password.code.again');

    Route::post('/forgot-password/code/check', [PasswordCodeController::class, 'check'])
        ->middleware('throttle:10,1,password-code')
        ->name('password.code.check');

    Route::get('/forgot-password/new', [PasswordCodeController::class, 'showNew'])
        ->middleware('throttle:30,1,password-code-view')
        ->name('password.code.new');

    Route::post('/forgot-password/new', [PasswordCodeController::class, 'store'])
        ->middleware('throttle:10,1,password-reset')
        ->name('password.code.store');

    /*
     * ⭐ দ্বিতীয় ধাপ একাই — পাসওয়ার্ড মিলেছে, কার্ডে কেবল ছয় অঙ্ক (নমুনা, পর্দা ১২)। ⛔ লগইনের একই থলে (`login`):
     * আলাদা থলে হলে কোড আন্দাজ এই দরজা দিয়ে দ্বিগুণ গতিতে চলত। "বদলান" কেবল সেশনের অপেক্ষা মোছে।
     */
    Route::post('/login/code', [LoginController::class, 'code'])
        ->middleware('throttle:login')
        ->name('login.code');

    /*
     * ⭐ আঙুল বা মুখ দিয়ে ঢোকা — প্রশ্ন আর উত্তর (লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৩, ১৭–২০; [[PasskeyService]])।
     * ⛔ প্রশ্নের নিজের থলে (প্রতিটা সেশনে বসে); উত্তর লগইনের একই থলেতে (`login`) — আলাদা হলে দুই দরজায় দ্বিগুণ চেষ্টা চলত।
     */
    Route::post('/login/passkey/options', [LoginController::class, 'passkeyOptions'])
        ->middleware('throttle:20,1,passkey-options')
        ->name('login.passkey.options');

    Route::post('/login/passkey', [LoginController::class, 'passkey'])
        ->middleware('throttle:login')
        ->name('login.passkey');

    /*
     * ⭐ ফোনে QR দিয়ে ঢোকা — কম্পিউটারের দিক (লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২১–২২; [[QrSignIn]])।
     * ⓘ নতুন QR মিনিটে বড়জোর একবার লাগে, তাই ১০; "কী হলো?" প্রতি দুই সেকেন্ডে, তাই ৯০; শেষ ধাপ লগইনের একই থলেতে।
     * ⛔ চারটাই কেবল এই সেশনের চাবি দেখে — অন্যের QR-এর খবর এখানে পাওয়া যায় না।
     */
    Route::post('/login/qr', [\App\Http\Controllers\Auth\QrSignInController::class, 'start'])
        ->middleware('throttle:10,1,login-qr-start')
        ->name('login.qr');

    Route::get('/login/qr/status', [\App\Http\Controllers\Auth\QrSignInController::class, 'status'])
        ->middleware('throttle:90,1,login-qr-status')
        ->name('login.qr.status');

    Route::post('/login/qr/finish', [\App\Http\Controllers\Auth\QrSignInController::class, 'finish'])
        ->middleware('throttle:login')
        ->name('login.qr.finish');

    Route::post('/login/qr/cancel', [\App\Http\Controllers\Auth\QrSignInController::class, 'cancel'])
        ->middleware('throttle:30,1,login-qr-cancel')
        ->name('login.qr.cancel');

    /*
     * ⭐ Google · Microsoft · অফিসের SSO — বোতাম থেকে provider-এর পাতায় (লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১ ও ২৪;
     * [[SingleSignOn]])। ⓘ নিজে কাউকে ঢোকায় না — কেবল state, PKCE (S256) আর nonce বানিয়ে পাঠায়; মিনিটে ১০।
     */
    Route::post('/login/sso', [\App\Http\Controllers\Auth\SingleSignOnController::class, 'start'])
        ->middleware('throttle:10,1,login-sso')
        ->name('login.sso');

    /*
     * ⭐ লগইনের আমন্ত্রণ — যাঁকে লিংক পাঠানো হলো (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ২–৫; [[InviteController]])।
     * ⓘ চাবি ৪৩ অক্ষরের base64url (২৫৬ বিট) — আন্দাজের প্রশ্ন নেই; তবু পাতা মিনিটে ৩০, পাসওয়ার্ড বসানো ফেরার পথের একই
     * থলেতে (`password-reset`, মিনিটে ১০) — দুই দরজা দুই থলে হলে নতুন পাসওয়ার্ড বসানোর চেষ্টা দ্বিগুণ চলত; জোড়া শুরু SSO-র
     * বোতামের একই থলেতে (`login-sso`)। ⛔ কোনোটাই কাউকে ঢোকায় না।
     */
    Route::get('/invite/{token}', [\App\Http\Controllers\Auth\InviteController::class, 'show'])
        ->where('token', '[A-Za-z0-9_-]{43}')
        ->middleware('throttle:30,1,invite-view')
        ->name('invite.show');

    Route::post('/invite/{token}/password', [\App\Http\Controllers\Auth\InviteController::class, 'password'])
        ->where('token', '[A-Za-z0-9_-]{43}')
        ->middleware('throttle:10,1,password-reset')
        ->name('invite.password');

    Route::post('/invite/{token}/sso', [\App\Http\Controllers\Auth\InviteController::class, 'sso'])
        ->where('token', '[A-Za-z0-9_-]{43}')
        ->middleware('throttle:10,1,login-sso')
        ->name('invite.sso');

    Route::post('/login/restart', [LoginController::class, 'restart'])
        ->middleware('throttle:30,1,login-restart')
        ->name('login.restart');
});

/*
 * ⭐ অ্যাপের ভিতরের ওয়েব-জানালা একবারের চাবি দিয়ে ঢোকে — [[WebHandoffController]] (মালিক, ১৩ অক্টোবর ২০২৬)।
 *
 * ⓘ `guest`-এর বাইরে: জানালায় আগে কেউ ঢুকে থাকলে নিয়ামক তাঁকে বের করে চাবির মানুষটাকে ঢোকায় — `guest` থাকলে আগের
 * জন ভিতরে থাকলেই চাবিটা ড্যাশবোর্ডে ফেরত যেত। ⛔ লগইনের দরজার মতোই throttle; চাবি ৬০ সেকেন্ডের, একবারের।
 */
Route::get('/handoff/{token}', \App\Http\Controllers\Auth\WebHandoffController::class)
    ->where('token', '[A-Za-z0-9_-]{43}')
    ->middleware('throttle:20,1,web-handoff-open')
    ->name('web_handoff');

/*
 * ⭐ provider ফেরত পাঠায় এখানে (পর্দা ২৫) — `guest`-এর বাইরে, কারণ নিজের অ্যাকাউন্ট জোড়ার ফেরাও এখানেই (ভিতরে থাকা মানুষ)।
 * ⛔ state এই ব্রাউজারের সেশনে আর টেবিলে — দুই জায়গায় মিললে তবে, একবারই (মিলেই মোছা), দশ মিনিট; nonce id_token-এ।
 * লগইনের একই throttle থলে (`login`) — আলাদা হলে এই দরজায় দ্বিগুণ চেষ্টা চলত।
 */
Route::get('/login/sso/back', [\App\Http\Controllers\Auth\SingleSignOnController::class, 'back'])
    ->middleware('throttle:login')
    ->name('login.sso.back');

/*
 * ⭐ অফিসের SSO, SAML 2.0 — কোম্পানির SP মেটাডেটা আর IdP-র উত্তরের দরজা (ACS) ([[SamlController]]; সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬)।
 * ⛔ `web`-এর বাইরে: IdP-র POST অন্য সাইট থেকে আসে, সেশনের কুকি ছাড়া — `web` থাকলে নতুন সেশন ব্রাউজারের আসল সেশন মুছে দিত, আর
 *   CSRF-এর চাবি IdP-র কাছে নেই; প্রমাণ এখানে IdP-র সই (assertion), InResponseTo আর RelayState। কেউ এখানে ঢোকেন না — ঢোকা ফেরার
 *   পাতায়, ব্রাউজারের সেশন মিলিয়ে। লগইনের একই throttle থলে (`login`); মেটাডেটা মিনিটে ৩০।
 */
Route::get('/login/saml/{company}/metadata', [\App\Http\Controllers\Auth\SamlController::class, 'metadata'])
    ->whereUuid('company')
    ->withoutMiddleware('web')
    ->middleware('throttle:30,1,login-saml-metadata')
    ->name('login.saml.metadata');

Route::post('/login/saml/{company}/acs', [\App\Http\Controllers\Auth\SamlController::class, 'acs'])
    ->whereUuid('company')
    ->withoutMiddleware('web')
    ->middleware('throttle:login')
    ->name('login.saml.acs');

/*
 * ⭐ ফোনের অ্যাপ থেকে Google / Microsoft / SSO-র শুরু (RFC 8252; [[SingleSignOnController::appStart()]]) — অ্যাপ ফোনের browser-এ
 * খোলে। ⓘ `guest`-এর বাইরে: ফোনের browser-এ কেউ ওয়েবে ঢুকে থাকলেও অ্যাপের যাত্রা চলে (কাউকে ঢোকায় না, টিকিট যায় অ্যাপে)।
 * ⛔ SSO-র বোতামের একই থলে (`login-sso`, মিনিটে ১০)।
 */
Route::get('/login/app-sso', [\App\Http\Controllers\Auth\SingleSignOnController::class, 'appStart'])
    ->middleware('throttle:10,1,login-sso')
    ->name('login.app_sso');

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
