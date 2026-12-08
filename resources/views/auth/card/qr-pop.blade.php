{{--
    ⭐ "ফোন দিয়ে ঢুকুন" — কম্পিউটারের পপআপ (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২১; স্ক্যানের পরে পর্দা ২২-এর
    কম্পিউটার: বড় সংখ্যা, "ফোনের অপেক্ষায়…")। চালায় [[signin-qr.js]], দরজা [[QrSignInController]]।

    ⓘ নেটিভ <dialog> — Esc, ফোকাস আটকে রাখা আর পেছনের পর্দা ঢাকা ব্রাউজার নিজেই করে। বন্ধ হলে (`close` ইভেন্ট) অপেক্ষা থামে।
    ⓘ ধাপের লেখা নমুনার থেকে একটু আলাদা: নমুনায় "মেনু › কম্পিউটারে ঢুকুন › স্ক্যান" — ABOS অ্যাপে সেই মেনু এখনো নেই, তাই
    ফোনের ক্যামেরা (যেকোনো ফোনে চলে) আর অ্যাপ দুটোই লেখা। ⛔ যে মেনু নেই, তার কথা পর্দায় নয়।
--}}
<dialog x-ref="dialog" class="sig-qrpop" aria-labelledby="sig-qr-title" @close="closed">
    <button type="button" class="sig-qrx" @click="close" aria-label="{{ __('auth.card.qr_close') }}">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
    <h2 id="sig-qr-title" class="sig-tt">{{ __('auth.card.qr_title') }}</h2>

    {{-- ⓘ QR — সার্ভারের বানানো SVG ([[QrCode::svg()]]); আনার মুহূর্তে চাকা --}}
    <div class="sig-qr sig-qr--pop" x-show="showQr">
        {{-- ⓘ মাঝখানে ABOS-এর চিহ্ন (নমুনার মতো) — কোডের ~৪% ঢাকে, M স্তরের ভুল-সারাই (~১৫%) তার চেয়ে বেশি; ফোন তবু পড়ে --}}
        <div class="sig-qr-img" x-show="waiting">
            <div x-ref="qr"></div>
            <span class="sig-qr-mark" aria-hidden="true"><img src="{{ asset('brand/abos-icon-transparent.png') }}" alt="" width="26" height="26"></span>
        </div>
        <span class="sig-spin" aria-hidden="true" x-show="loading"></span>
    </div>
    <p class="sig-qrtick" x-show="waiting">
        <span class="sig-ring" aria-hidden="true"></span><span x-text="newIn" data-template="{{ __('auth.card.qr_new_in') }}"></span>
    </p>
    <ol class="sig-qrsteps" x-show="showQr">
        <li>{{ __('auth.card.qr_step_1') }}</li>
        <li>{{ __('auth.card.qr_step_2') }}</li>
        <li>{{ __('auth.card.qr_step_3') }}</li>
    </ol>

    {{-- ⭐ স্ক্যানের পরে — বড় সংখ্যা, ফোনে সেটাই বাছতে হবে (number matching) --}}
    <div class="sig-qrnum" x-show="scanned" x-cloak>
        <p class="sig-qrbig" x-text="number"></p>
        <p class="sig-ts">{{ __('auth.card.qr_pick') }}</p>
        <div class="sig-wait"><span class="sig-spin" aria-hidden="true"></span><span>{{ __('auth.card.qr_waiting_phone') }}</span></div>
    </div>

    {{-- ⓘ চাকা আর বড় সংখ্যা চোখে দেখা যায়; পর্দা-পাঠকের জন্য একই কথা এই ঘোষণার জায়গায় (web-design-guidelines: async = aria-live) --}}
    <div role="status" aria-live="polite" class="sig-qrmsg">
        <p class="sr-only" x-show="loading" x-cloak>{{ __('auth.card.qr_loading') }}</p>
        <p class="sr-only" x-show="scanned" x-cloak><span>{{ __('auth.card.qr_pick') }}:</span> <span x-text="number"></span></p>
        <p class="sig-err" x-show="denied" x-cloak>{{ __('auth.card.qr_denied') }}</p>
        <p class="sig-err" x-show="failed" x-cloak>{{ __('auth.card.qr_failed') }}</p>
        <p class="sig-info" x-show="tired" x-cloak>{{ __('auth.card.qr_tired') }}</p>
    </div>
    <button type="button" class="sig-go" x-show="stopped" x-cloak @click="again">{{ __('auth.card.qr_again') }}</button>
</dialog>
