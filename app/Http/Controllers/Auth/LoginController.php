<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Security\CredentialCheck;
use App\Core\Security\MfaCodeRequired;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

/**
 * লগইন — প্ল্যান সেকশন ১৬।
 *
 * কোম্পানি এখানে জিজ্ঞেস করা হয় না। v9 স্পেসিফিকেশনে লগইনের আগে একটা
 * Workspace ড্রপডাউন ছিল, কিন্তু সেকশন ১৬.৩-এ ধরা পড়েছে সেটা Zero Trust-এর
 * সাথে যায় না: ড্রপডাউনে সব কোম্পানির নাম দেখানো মানে যে কেউ URL খুলেই
 * জেনে যাবে সার্ভারে কোন কোন প্রতিষ্ঠান আছে।
 *
 * তাই ব্যবহারকারী শুধু নিজের পরিচয় দেয়; কোম্পানি ঠিক হয় লগইনের পরে, তার
 * নিজের রেকর্ড থেকে (ResolveCompanyContext)।
 */
class LoginController extends Controller
{
    /** "মনে রাখুন"-এর আইডির কুকি — কেবল আইডি, পাসওয়ার্ড কখনো নয় */
    public const REMEMBERED_ID = 'abos_remembered_id';

    public function __construct(private readonly CredentialCheck $credentials) {}

    /**
     * ⭐ লগইনের একটাই পাতা — কাচের কার্ড (মালিক, ৭ ডিসেম্বর ২০২৬: "ওয়েলকাম পেজ যেটা আছে লগইন পেজের আগে যেটা আসে এই
     *   পেজটাকে টোটালি ডিলিট করে দাও")।
     * ⛔ আগে নতুন ব্রাউজার আগে আটটা বৈশিষ্ট্যের "পূর্ণ দরজা" দেখত (`auth.login`), আর ব্রাউজারে `abos_returning` কুকি বসলে
     *   তবে এই কার্ড। সেই পাতা, কুকি আর `?full` পথ — তিনটাই মোছা; এখন সবাই প্রথম দিন থেকেই এটা দেখেন।
     */
    public function show(): View
    {
        return view('auth.signin');
    }

    /**
     * `/signin` — পুরনো বুকমার্ক আর ভুল লগইনের "ফেরত যাও" ঠিকানা; একই পাতা।
     * ⓘ redirect নয়: ভুল পাসওয়ার্ডের বার্তা (flash) একটা বাড়তি লাফে হারিয়ে যেত।
     */
    public function calm(): View
    {
        return $this->show();
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'identifier' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        /*
         * যাচাইটা এখানে নেই — [[CredentialCheck]]-এ, আর সেটাই API-র
         * দরজাও ডাকে (২ সেপ্টেম্বর ২০২৬)।
         *
         * ── কেন সরানো হলো ───────────────────────────────────────────
         * নামের উপর তালা, ডামি হ্যাশ, MFA আর `login_history` — চারটাই
         * এখানে লেখা ছিল, আর ওয়েবে ঠিকঠাক কাজ করত। মোবাইলের দরজাটা
         * বানাতে গিয়ে দেখা গেল নকল করলে **আক্রমণকারী কেবল এই দরজাটা
         * ব্যবহার করা বন্ধ করে দিতেন** — দুইটার একটাতে তালা মানে তালা
         * নেই।
         *
         * throttle এখানেই থাকে, রুটে (`throttle:10,1`) — একটা সার্ভিস
         * সেটা বহন করতে পারে না।
         */
        try {
            $user = $this->credentials->verify(
                $credentials['identifier'],
                $credentials['password'],
                $request->input('code'),
            );
        } catch (MfaCodeRequired $needsCode) {
            /*
             * দ্বিতীয় ধাপের ঘরটা দেখানো — কোড বাকি, বা ভুল।
             *
             * ── কেন সার্ভিস এই উত্তরটা বানায় না ─────────────────────
             * `back()->withInput()` ব্রাউজারের আকার। সার্ভিসটা সেটা
             * ফেরত দিলে API-র উত্তরেও HTML-এর অর্থ ঢুকে যেত — একটা
             * redirect, JSON-এর ছদ্মবেশে। তাই সার্ভিস একটা **ঘটনা**
             * জানায়, আর প্রতিটা দরজা নিজের ভাষায় তার উত্তর দেয়।
             *
             * ⚠️ ভুল কোড তালা বাড়ায়, কোড না দেওয়া বাড়ায় না — পার্থক্যটা
             * [[LoginLock::locked()]]-এ, আর সেটা ইচ্ছাকৃত: কোড না দেওয়া
             * লগইনের স্বাভাবিক প্রথম ধাপ, প্রতিবারই ঘটে।
             */
            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->with('mfa', true)
                ->withErrors(['code' => $needsCode->getMessage()]);
        }

        Auth::login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();

        /*
         * ⭐ "মনে রাখুন" মানে আইডিও — মালিক, ২ অক্টোবর ২০২৬: *"mone rakun butam thakar poreo id aber likte hoy keno?"*
         * ⓘ বের হলেও পরের বার ঘরটায় আইডি বসানো থাকে (এক বছর, এনক্রিপ্ট করা কুকি); ⛔ পাসওয়ার্ড কখনো নয়।
         * বাক্স খালি রেখে ঢুকলে আগের মনে রাখা আইডিও মুছে যায় — অন্যের যন্ত্রে নিজের আইডি থেকে না যায়।
         */
        if ((bool) ($credentials['remember'] ?? false)) {
            Cookie::queue(self::REMEMBERED_ID, (string) $credentials['identifier'], 60 * 24 * 365);
        } else {
            Cookie::queue(Cookie::forget(self::REMEMBERED_ID));
        }

        /*
         * সফল ঢোকাটাও খাতায়।
         *
         * `last_login_at` কেবল **শেষ** বারটা রাখে — পরেরটা আগেরটাকে
         * ঢেকে দেয়। তাই "গত সপ্তাহে ইনি কবে কবে ঢুকেছিলেন" প্রশ্নের
         * উত্তর ওই ঘরটায় কোনোদিন ছিল না।
         */
        $this->credentials->recordSuccess($credentials['identifier'], $user);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
