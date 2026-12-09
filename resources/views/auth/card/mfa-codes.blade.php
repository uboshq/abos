{{--
    ⭐ চালু হলো — আটটা ব্যাকআপ কোড (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১০: "ফোন হারালে এগুলো দিয়ে ঢোকা যায় · প্রতিটা
    একবারই চলে")।

    ⓘ কোডগুলো একবারই — খাতায় কেবল হ্যাশ ([[MfaService::confirm()]]), সেশনে এক অনুরোধের জন্য; পাতা ছাড়লে আর কোনোদিন দেখা যায় না।
    "কপি" আর "নামান (.txt)" ব্রাউজারের ভিতরেই ([[signin-card.js::signinCodes]]) — সার্ভারে কোনো ফাইল বা ঠিকানা নয়।
    "শেষ" খোলে কেবল "রেখেছি" টিক দিলে।

    @param list<string> $codes
--}}
<div class="sig-state">
    <div class="sig-bigic sig-bigic--green" aria-hidden="true">
        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3 5 6v5c0 4.5 3 8.3 7 10 4-1.7 7-5.5 7-10V6l-7-3z"/><path d="m9 12 2 2 4-4"/>
        </svg>
    </div>
    <h2 class="sig-tt">{{ __('auth.card.codes_title') }}</h2>
    <p class="sig-ts">{{ __('auth.card.codes_lead') }}</p>
</div>

<div x-data="signinCodes"
     data-codes="{{ implode("\n", $codes) }}"
     data-head="{{ __('auth.card.codes_file_head', ['app' => config('app.name'), 'date' => now()->format('d-m-Y')]) }}"
     data-file="{{ \Illuminate\Support\Str::slug((string) config('app.name')) }}-backup-codes.txt">
    <ul class="sig-codes" aria-label="{{ __('auth.card.codes_title') }}">
        @foreach ($codes as $code)
            <li><code translate="no">{{ $code }}</code></li>
        @endforeach
    </ul>

    <div class="sig-pair">
        <button type="button" class="sig-ghost" @click="copy">
            <span x-show="! copied">{{ __('auth.card.codes_copy') }}</span>
            <span x-show="copied" x-cloak>{{ __('auth.card.codes_copied') }}</span>
        </button>
        <button type="button" class="sig-ghost" @click="download">{{ __('auth.card.codes_download') }}</button>
    </div>
    {{-- ⓘ বোতামের ভিতরের লেখা বদল পর্দা-পাঠক বলে না — "কপি হয়েছে" আলাদা ঘোষণার ঘরে --}}
    <p class="sr-only" role="status" aria-live="polite"><span x-show="copied" x-cloak>{{ __('auth.card.codes_copied') }}</span></p>

    <label class="sig-ck">
        <input type="checkbox" @change="tick">
        <span>{{ __('auth.card.codes_saved') }}</span>
    </label>

    <form method="GET" action="{{ route('dashboard') }}">
        <button type="submit" class="sig-go" :disabled="locked" disabled>{{ __('auth.card.codes_done') }}</button>
    </form>

    <p class="sig-sub">{{ __('auth.card.codes_once') }}</p>
</div>
