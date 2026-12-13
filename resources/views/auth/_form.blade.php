{{--
    লগইনের ফর্ম — লগইন পাতার ([[auth.signin]]) ঘর, যাচাই আর MFA।

    ⓘ আগে দুইটা দরজা এই একটা ফর্ম ভাগ করত; ওয়েলকাম পাতা মোছার পর (মালিক, ৭ ডিসেম্বর ২০২৬) কেবল একটা।
    জমিন, লোগো, শিরোনাম, পাদটীকা এখানে নেই — ওগুলো পাতার, ফর্মের নয়।
--}}
                {{--
                    ⭐ রিসেটের পর ফিরে আসার বার্তা — ১৩ সেপ্টেম্বর ২০২৬।

                    ⓘ [[PasswordResetController::store]] ইচ্ছাকৃতভাবে কাউকে
                    ঢুকিয়ে দেয় না (নাহলে MFA এড়ানো যেত), তাই মানুষ এখানে
                    এসে পড়েন। ⚠️ কোনো বার্তা না থাকলে তিনি বুঝতেই পারতেন
                    না নতুন পাসওয়ার্ডটা সত্যিই বসেছে কি না — আর আবার
                    রিসেট চাইতেন।
                --}}
                @php
                    /*
                     * ⭐ দুই রূপ — সাধারণ (নমুনার পর্দা ১) আর "Authenticator দিয়ে ঢুকুন" (পর্দা ১১: নাম, পাসওয়ার্ড আর ছয় অঙ্ক এক পাতায়)।
                     * ⓘ দুটোই একই দরজায় যায় (`login.store`) — কোড থাকলে [[CredentialCheck::verify()]] সেটাও মেলায়।
                     */
                    $viaAuthenticator = ($step ?? 'sign_in') === 'authenticator';
                @endphp

                @if (session('password_reset'))
                    <div role="status" class="sig-ok-note">{{ __('auth.reset_done') }}</div>
                @endif

                @if ($errors->any())
                    <div role="alert" id="sig-err" class="sig-err">{{ $errors->first() }}</div>
                @endif

                @if ($viaAuthenticator)
                    <h2 class="sig-tt">{{ __('auth.card.authenticator_title') }}</h2>
                @endif

                {{-- ডাবল ক্লিক ঠেকানো form-এর submit ইভেন্টে, বোতামে নয়।

                     আগে বোতামে :disabled="busy" ছিল, আর Alpine ক্লিকের
                     মুহূর্তেই সেটা প্রয়োগ করত — নিষ্ক্রিয় বোতাম ফর্ম সাবমিট
                     করে না, তাই লগইন কাজই করত না। ব্রাউজারে চালিয়ে দেখতে
                     গিয়ে ধরা পড়েছে; কোড পড়ে ধরা পড়ত না। --}}
                <form method="POST" action="{{ route('login.store') }}" data-login-form
                      x-data="{ busy: false }"
                      @submit="busy ? $event.preventDefault() : (busy = true)"
                      class="mt-3">
                    @csrf

                    {{-- ⭐ কোথা থেকে ঢুকলেন — ব্রাউজার লোকেশন দিলে, ঢোকার খাতার জন্য (মালিক, ১ অক্টোবর ২০২৬; [[LoginPlace]]).
                         না দিলে ঘরগুলো খালি যায়, আর লগইন আগের মতোই। --}}
                    <input type="hidden" name="geo_lat" value="" data-login-geo="lat">
                    <input type="hidden" name="geo_lng" value="" data-login-geo="lng">
                    <input type="hidden" name="geo_acc" value="" data-login-geo="acc">
                    {{-- ⭐ এই কম্পিউটারে আঙুল/মুখ/PIN-এর তালা আছে কি না — থাকলে ঢোকার পরে একবার প্রস্তাব (নমুনা, পর্দা ১৪; [[LoginController::offersPasskey()]]) --}}
                    <input type="hidden" name="passkey_ok" value="0" data-passkey-ok>

                    {{-- ⭐ লেবেল বাক্সের ভেতরে — খালি থাকলে মাঝখানে, লিখলে উপরের দাগে উঠে যায় (নমুনা, পর্দা ১–২)।
                         ⓘ CSS-এর `:placeholder-shown` দিয়ে, JS ছাড়া; `placeholder=" "` সেই কারণেই। autocomplete ছাড়া
                         পাসওয়ার্ড-ম্যানেজার কাজ করে না (সেকশন ১৬.৭)। --}}
                    <div class="sig-fl">
                        <input id="identifier" name="identifier" type="text" placeholder=" "
                               value="{{ old('identifier', request()->cookie(\App\Http\Controllers\Auth\LoginController::REMEMBERED_ID)) }}"
                               autocomplete="username" spellcheck="false" autocapitalize="none" required autofocus maxlength="191"
                               @if ($errors->has('identifier')) aria-invalid="true" aria-describedby="sig-err" @endif>
                        <label for="identifier">{{ __('auth.card.identifier') }}</label>
                    </div>

                    <div class="sig-fl sig-fl--pw" x-data="signinPassword">
                        <input id="password" name="password" :type="type" type="password" placeholder=" "
                               autocomplete="current-password" required
                               @keyup="caps" @keydown="caps"
                               @if ($errors->has('identifier')) aria-invalid="true" aria-describedby="sig-err" @endif>
                        <label for="password">{{ config('abos.login_brand') === 'managio' ? __('auth.card.password_write') : __('auth.card.password') }}</label>
                        @include('auth.card._password-icons')
                        <p x-show="capsOn" x-cloak class="sig-caps" role="status">{{ __('auth.card.caps') }}</p>
                    </div>

                    {{--
                        ⭐ ছয় অঙ্ক — কেবল "Authenticator দিয়ে ঢুকুন" রূপে (নমুনা, পর্দা ১১)।

                        ⓘ পাসওয়ার্ডের পরে কোড চাওয়ার ধাপটা (পর্দা ১২) আর এখানে নয় — সেটা কার্ডের নিজের অবস্থা
                        ([[auth.card.two-step]]): নাম-পাসওয়ার্ড আবার না চেয়ে কেবল ছয় ঘর। ⓘ "এই কম্পিউটারে ৩০ দিন
                        আর চাইবে না" টিক শুরুতে খালি — মালিকের সিদ্ধান্ত।
                    --}}
                    @if ($viaAuthenticator)
                        <p class="sig-sub" id="sig-code-hint">{{ __('auth.card.authenticator_hint') }}</p>
                        @include('auth.card._digits', ['name' => 'code', 'id' => 'code', 'autofocus' => false])
                        <label class="sig-ck">
                            <input type="checkbox" name="trust" value="1">
                            <span>{{ __('auth.card.trust', ['days' => \App\Core\Security\TrustedComputers::DAYS]) }}</span>
                        </label>
                    @endif

                    {{--
                        মনে-রাখা আর ভুলে-যাওয়া — এক লাইনে, দুই প্রান্তে।

                        ── কেন লিংক নয়, লেখা ────────────────────────
                        পাসওয়ার্ড রিসেট এখনো নেই, আর কারণটা কোডের নয়:
                        `MAIL_MAILER=log` — এই মেশিনে আর লাইভ **দুই
                        জায়গাতেই**। ABOS থেকে আজ পর্যন্ত একটাও ইমেইল
                        বাইরে যায় না।

                        তাই `<a>` বসানো হয়নি। বসালে মানুষ চাপ দিতেন,
                        "ইমেইল পাঠানো হয়েছে" পড়তেন, আর ইনবক্স খুলে
                        অপেক্ষা করতেন যে চিঠি কোনোদিন আসবে না।
                        **কথাটা সৎভাবে বলে রাখা ভালো।**

                        ── কেন flex-wrap ────────────────────────────
                        বাংলায় "এই ডিভাইসটি মনে রাখুন" + "পাসওয়ার্ড
                        ভুলে গেছেন?" + ব্যাজ ৩৭৫px-এ এক লাইনে ধরে না।
                        wrap থাকলে ব্যাজটা নিচে নেমে যায়; `ms-auto`
                        দুই অবস্থাতেই ওটাকে ডান প্রান্তে রাখে।
                    --}}
                    @unless ($viaAuthenticator)
                    <div class="sig-row">
                        <label class="sig-ck">
                            {{-- ⭐ আগে মনে রাখা থাকলে বাক্সেও টিক — আইডি আবার লিখতে হয় না (মালিক, ২ অক্টোবর ২০২৬) --}}
                            <input type="checkbox" name="remember" value="1"
                                   @checked(old('remember', request()->cookie(\App\Http\Controllers\Auth\LoginController::REMEMBERED_ID) !== null || app(\App\Core\Security\LoginWays::class)->rememberByDefault()))>
                            <span>{{ __('auth.card.remember') }}</span>
                        </label>

                        {{--
                            ⭐ এখানে একটা নিষ্ক্রিয় "শীঘ্রই আসছে" ব্যাজ ছিল —
                            ১৩ সেপ্টেম্বর ২০২৬-এ সেটা আসল লিংক হলো।

                            ⓘ ব্যাজটা মিথ্যা ছিল না, আর সেটাই ছিল তার গুণ:
                            `MAIL_MAILER=log` অবস্থায় একটা কাজ-করা লিংক বসালে
                            মানুষ চাপ দিতেন, "পাঠানো হয়েছে" দেখতেন, আর সারাদিন
                            ইনবক্স খুলে বসে থাকতেন। ⚠️ যে বোতাম মিথ্যা বলে, সেটা
                            না থাকা বোতামের চেয়ে খারাপ।

                            ⚠️ শর্তটা এখনো বদলায়নি — SMTP `.env`-এ না বসা
                            পর্যন্ত চিঠি বাইরে যায় না। পার্থক্যটা হলো এখন পথটা
                            **সত্যিই আছে**, আর না-পৌঁছানো চিঠির জন্য পর্দায়
                            দ্বিতীয় একটা বাক্য লেখা আছে ("ম্যানেজারকে বলুন")।
                        --}}
                        <a href="{{ route('password.request') }}" class="sig-link">{{ __('auth.card.forgot') }}</a>
                    </div>
                    @endunless

                    {{-- দ্বিতীয় ক্লিক pointer-events দিয়ে আটকানো, disabled
                         দিয়ে নয় — নাহলে প্রথম ক্লিকটাও হারিয়ে যায়
                         (সেকশন ১৬.৩)। --}}
                    {{--
                        ৬০০, ৫০০ নয় — আর কালিটাও রঙের নিজের।

                        ── কী ভাঙা ছিল (২ সেপ্টেম্বর ২০২৬) ──────────
                        এখানে `bg-(--color-brand-500)` আর সবসময়-সাদা
                        `text-(--color-ink-inverse)` বসানো ছিল। কিন্তু
                        **AA পাশ করে ৬০০ ধাপ, ৫০০ নয়** — [[Accent]]-এর
                        পুরো তালিকাটা ওই শর্তেই বাছা।
                        নীলে সাদা লেখার অনুপাত ছিল ৩.১৩, আর ABOS-এর
                        টিয়ায় দাঁড়াত **২.৪১** — অর্থাৎ যে বোতামে
                        "প্রবেশ করুন" লেখা, সেটাই পড়া যেত না।

                        ── কেন কেউ ধরেনি ────────────────────────────
                        [[AppearanceTest]] প্রতিটা রঙের ৬০০ ও ৭০০ ধাপ
                        মাপে, কিন্তু **কোন পর্দা কোন ধাপ ব্যবহার করে
                        তা দেখে না**। রংটা ঠিক ছিল, ব্যবহারটা ভুল।
                    --}}
                    {{-- ⭐ গাঢ় বোতাম — মুক্তা-সাদা নকশা (মালিক, ১ অক্টোবর ২০২৬); সাদা লেখা ১৪:১-এর বেশি --}}
                    {{-- ⭐ আদির লাইভে বোতাম নমুনার টিলে (মালিক, ১৪ ডিসেম্বর ২০২৬) --}}
                    <button type="submit" class="sig-go"@if (config('abos.login_brand') === 'adi') style="background: linear-gradient(180deg, #14a397, #0d7f76);"@elseif (! in_array(config('abos.login_brand'), ['adi', 'managio'], true)) style="background: linear-gradient(180deg, #3d6bff, #1f47d1);"@endif
                            :aria-busy="busy"
                            :class="busy && 'pointer-events-none opacity-70'">
                        <span x-show="!busy">{{ __('auth.card.enter') }}</span>
                        <span x-show="busy" x-cloak>{{ __('auth.card.entering') }}</span>
                    </button>
                </form>

                @if ($viaAuthenticator)
                    <p class="sig-ql"><a href="{{ route('login') }}" class="sig-link">{{ __('auth.card.other_way_back') }}</a></p>
                @else
                    {{--
                        ⭐ "অথবা" — তারপর ঢোকার অন্য উপায়, এক সারিতে আইকন (নমুনা, পর্দা ১)। প্রতিটায় title, aria-label আর
                        মাউস রাখলে নাম (tooltip)।

                        ⓘ সারিতে কেবল যেটা সত্যিই চলে — নমুনার কথা: "যে কোম্পানি যেটা বন্ধ রাখে, সেটা দেখা যায় না"। আঙুল/মুখ
                        বসেছে ধাপ গ-তে, ফোনে QR ধাপ চ-তে (নিচে); Google আর Microsoft কেবল সেগুলো বসানো (কনফিগ করা) থাকলে।
                        ⛔ কাজ-না-করা আইকন বসানো মানে মিথ্যা বোতাম।
                    --}}
                    <div x-data="signinPasskey" data-passkey
                         data-options="{{ route('login.passkey.options') }}" data-verify="{{ route('login.passkey') }}">
                    {{-- ⭐ না মেলার পরে "অন্য Google অ্যাকাউন্ট" — একই provider, অ্যাকাউন্ট বাছাইয়ের পাতা আবার (নমুনা, পর্দা ২৫) --}}
                    @if (! empty($ssoAgain) && in_array($ssoAgain, $ssoWays ?? [], true))
                        <form method="POST" action="{{ route('login.sso') }}" data-sso-form>
                            @csrf
                            <input type="hidden" name="identifier" value="" data-sso-identifier>
                            <button type="submit" name="provider" value="{{ $ssoAgain }}" class="sig-ghost sig-sso-again">
                                @include('auth.card._sso-icon', ['way' => $ssoAgain])
                                {{ __('auth.sso.again.'.$ssoAgain) }}
                            </button>
                        </form>
                    @endif
                    <div class="sig-or"><span>{{ __('auth.card.or') }}</span></div>
                    <nav class="sig-opts" aria-label="{{ __('auth.card.other_ways') }}">
                        {{-- ⭐ আঙুল বা মুখ — সারির প্রথমে; চাপলে নিচে "আঙুলের ছাপ দিয়ে · মুখ দিয়ে" (নমুনা, পর্দা ৩) --}}
                        <button type="button" class="sig-opt" :class="chooser && 'is-sel'" @click="toggle"
                                :aria-expanded="open" aria-expanded="false" aria-controls="sig-chooser"
                                title="{{ __('auth.card.passkey_icon') }}" aria-label="{{ __('auth.card.passkey_icon') }}">
                            @include('auth.card._passkey-icon', ['kind' => 'mark', 'size' => 24])
                            <span class="sig-tip" aria-hidden="true">{{ __('auth.card.passkey_icon') }}</span>
                        </button>
                        {{-- ⭐ ফোনে QR — আঙুল/মুখের পরে, Authenticator-এর আগে (নমুনা, পর্দা ২১-এর সারি); চাপলে পপআপ [[auth.card.qr-pop]] --}}
                        <span class="contents" x-data="signinQr"
                              data-start="{{ route('login.qr') }}" data-status="{{ route('login.qr.status') }}"
                              data-finish="{{ route('login.qr.finish') }}" data-cancel="{{ route('login.qr.cancel') }}">
                            <button type="button" class="sig-opt" @click="open" aria-haspopup="dialog"
                                    title="{{ __('auth.card.qr_icon') }}" aria-label="{{ __('auth.card.qr_icon') }}">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                                    <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>
                                    <path d="M14 14h3v3M21 14v.01M14 21h3M21 18v3M17.5 17.5v.01"/>
                                </svg>
                                <span class="sig-tip" aria-hidden="true">{{ __('auth.card.qr_icon') }}</span>
                            </button>
                            @include('auth.card.qr-pop')
                        </span>
                        <a href="{{ route('login', ['via' => 'authenticator']) }}" class="sig-opt"
                           title="{{ __('auth.card.via_authenticator') }}" aria-label="{{ __('auth.card.via_authenticator') }}">
                            <svg width="24" height="24" viewBox="0 0 48 48" aria-hidden="true">
                                <g stroke-width="7" stroke-linecap="round">
                                    <line x1="24" y1="6" x2="24" y2="20" stroke="#4285F4"/><line x1="24" y1="28" x2="24" y2="42" stroke="#34A853"/>
                                    <line x1="8.4" y1="15" x2="20.5" y2="22" stroke="#EA4335"/><line x1="27.5" y1="26" x2="39.6" y2="33" stroke="#FBBC04"/>
                                    <line x1="8.4" y1="33" x2="20.5" y2="26" stroke="#34A853"/><line x1="27.5" y1="22" x2="39.6" y2="15" stroke="#4285F4"/>
                                </g>
                                <circle cx="24" cy="24" r="4.5" fill="#5f6368"/>
                            </svg>
                            <span class="sig-tip" aria-hidden="true">{{ __('auth.card.via_authenticator') }}</span>
                        </a>
                        {{--
                            ⭐ Google · Microsoft · অফিসের SSO — কাজ করে কেবল কোনো কোম্পানিতে চালু আর চাবি বসানো থাকলে (নমুনা, পর্দা ১ ও ২৮;
                            [[SingleSignOn::offeredAnywhere()]])। ⓘ ঘরে লেখা ইমেইলটাও যায় — তার ডোমেইন দেখে কোন কোম্পানির অ্যাপ;
                            পাসওয়ার্ড কখনো নয় (আলাদা ফর্ম)।
                        --}}
                        {{--
                            ⭐ মালিক, ৯ ডিসেম্বর ২০২৬: আইকন কখনো পর্দা ছাড়ে না। Google আর Microsoft সবসময় থাকে; চাবি বসানো ও চালু না
                            থাকলে ঝাপসা, aria-disabled, আর চাপলে নিচে "এটি এখনো চালু হয়নি — এখন কাজ করে না"। অফিসের SSO অনুমোদিত
                            নমুনার পাঁচটার মধ্যে নেই, তাই আগের মতো কেবল চালু থাকলে।
                        --}}
                        <form method="POST" action="{{ route('login.sso') }}" class="contents" data-sso-form>
                            @csrf
                            <input type="hidden" name="identifier" value="" data-sso-identifier>
                            @foreach (['google', 'microsoft', 'oidc'] as $way)
                                @php
                                    $wayOn = in_array($way, $ssoWays ?? [], true);
                                @endphp
                                @continue(! $wayOn && $way === 'oidc')
                                @if ($wayOn)
                                    <button type="submit" name="provider" value="{{ $way }}" class="sig-opt"
                                            title="{{ __('auth.sso.button.'.$way) }}" aria-label="{{ __('auth.sso.button.'.$way) }}">
                                        @include('auth.card._sso-icon', ['way' => $way])
                                        <span class="sig-tip" aria-hidden="true">{{ __('auth.sso.button.'.$way) }}</span>
                                    </button>
                                @else
                                    <button type="button" class="sig-opt is-off" aria-disabled="true" data-way-off
                                            title="{{ __('auth.sso.button.'.$way) }} — {{ __('auth.card.way_off') }}"
                                            aria-label="{{ __('auth.sso.button.'.$way) }} — {{ __('auth.card.way_off') }}">
                                        @include('auth.card._sso-icon', ['way' => $way])
                                        <span class="sig-tip" aria-hidden="true">{{ __('auth.card.way_off') }}</span>
                                    </button>
                                @endif
                            @endforeach
                        </form>
                    </nav>
                    {{-- ⭐ চালু-না-থাকা আইকনে চাপলে — ছোট বার্তা, স্ক্রিন-রিডারও পড়ে (role=status)। ⓘ ঘরটা সবসময় পাতায়, খালি থাকলে
                         দেখা যায় না — লেখা ঢুকলে তবেই স্ক্রিন-রিডার শোনে (লুকানো ঘর হঠাৎ দেখা দিলে অনেকে শোনে না) --}}
                    <p class="sig-way-off" role="status" data-way-off-note data-text="{{ __('auth.card.way_off') }}"></p>
                    {{--
                        ⓘ দুটো বোতামই কম্পিউটারের একই জানালা খোলে — আঙুল না মুখ, সেটা Windows/macOS নিজে দেখায় ("More choices"),
                        ব্রাউজার আগে থেকে বাছতে পারে না (WebAuthn-এর নিয়ম)। নমুনার মতো দুটো নাম, যাতে মানুষ চেনেন কী হবে।
                    --}}
                    <div id="sig-chooser" class="sig-chooser" role="group" aria-label="{{ __('auth.card.passkey_choose') }}" x-show="chooser && idle" x-cloak>
                        <button type="button" @click="start">@include('auth.card._passkey-icon', ['kind' => 'finger']){{ __('auth.card.passkey_finger') }}</button>
                        <button type="button" @click="start">@include('auth.card._passkey-icon', ['kind' => 'face']){{ __('auth.card.passkey_face') }}</button>
                    </div>
                    @include('auth.card._passkey-states')
                    </div>
                @endif

                {{-- ⭐ Enter-এ লগইন — সবসময় (মালিক, ২৬ নভেম্বর ২০২৬: "এন্টারে চাপলেও লগইন হয় না")। ⓘ আইডি বা পাসওয়ার্ডের ঘরে Enter ফর্ম
                     পাঠায়; ব্রাউজারের "পেছনে" দিয়ে ফিরলে আগের "পাঠানো হচ্ছে" অবস্থা মুছে যায় (নইলে বোতাম আর Enter দুটোই মরা থাকত) --}}
                <script @nonce>
                    (function () {
                        var form = document.querySelector('[data-login-form]');
                        if (!form) { return; }
                        form.addEventListener('keydown', function (e) {
                            if (e.key !== 'Enter' || e.isComposing) { return; }
                            var t = e.target;
                            if (!t || (t.id !== 'identifier' && t.id !== 'password' && t.id !== 'code')) { return; }
                            e.preventDefault();
                            if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
                        });
                        window.addEventListener('pageshow', function (e) {
                            if (!e.persisted || !window.Alpine) { return; }
                            try { window.Alpine.$data(form).busy = false; } catch (err) {}
                        });
                    })();
                </script>

                {{-- ⭐ চালু-না-থাকা আইকন — কিছু পাঠায় না, কেবল বার্তা দেখায় (৪ সেকেন্ড) --}}
                <script @nonce>
                    (function () {
                        var note = document.querySelector('[data-way-off-note]');
                        if (!note) { return; }
                        var timer = null;
                        document.querySelectorAll('[data-way-off]').forEach(function (b) {
                            b.addEventListener('click', function (e) {
                                e.preventDefault();
                                note.textContent = note.getAttribute('data-text');
                                clearTimeout(timer);
                                timer = setTimeout(function () { note.textContent = ''; }, 4000);
                            });
                        });
                    })();
                </script>

                {{-- ⓘ SSO-র ফর্মে কেবল লেখা নাম/ইমেইল যায় (ডোমেইন দেখে কোম্পানি) — পাসওয়ার্ডের ঘর অন্য ফর্মে, কখনো যায় না --}}
                <script @nonce>
                    (function () {
                        document.querySelectorAll('[data-sso-form]').forEach(function (f) {
                            f.addEventListener('submit', function () {
                                var typed = document.getElementById('identifier');
                                var box = f.querySelector('[data-sso-identifier]');
                                if (typed && box) { box.value = typed.value; }
                            });
                        });
                    })();
                </script>

                @include('auth.card._passkey-ok')

                {{-- ⓘ পাতা খুলতেই একবার চাওয়া — পাসওয়ার্ড লেখার মধ্যে উত্তর এসে যায়, জমা দেওয়া অপেক্ষা করে না --}}
                <script @nonce>
                    (function () {
                        if (!('geolocation' in navigator)) { return; }
                        navigator.geolocation.getCurrentPosition(function (p) {
                            var put = function (k, v) {
                                document.querySelectorAll('[data-login-geo="' + k + '"]').forEach(function (el) { el.value = v; });
                            };
                            put('lat', p.coords.latitude.toFixed(6));
                            put('lng', p.coords.longitude.toFixed(6));
                            put('acc', Math.round(p.coords.accuracy || 0));
                        }, function () {}, { enableHighAccuracy: true, timeout: 15000, maximumAge: 300000 });
                    })();
                </script>

