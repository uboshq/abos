{{--
    ⭐ "কতক্ষণ কিছু না করলে বেরিয়ে যাবেন?" — লগইনের পরে একবার (মালিক, ৮ ডিসেম্বর ২০২৬; NIST SP 800-63B AAL2, OWASP ASVS V3)।

    ⓘ পাঠায় [[AsksForIdleMinutesOnce]], রাখে [[IdleChoiceController]] — তারপর যেখানে যাচ্ছিলেন সেখানে। বাছাই কেবল কোম্পানির
      সর্বোচ্চ পর্যন্ত ([[IdleClock::choices()]]); শুরুতে বাছা ৩০ (প্রস্তাবিত), সর্বোচ্চ কম হলে সর্বোচ্চটা।
    ⓘ ঘরগুলো QR-এর সংখ্যা-বাছাইয়ের মতোই (`sig-pick`) — রেডিও, তাই কীবোর্ডে তীর-চাবি আর পর্দা-পাঠকে "৫টার ১টা"।

    @param \App\Models\User $who
    @param list<int>        $choices
    @param int              $current
    @param int              $companyMax
--}}
{{-- ⓘ কে — নাম আর পরিচয়; "বদলান" নেই, কারণ তিনি ঢুকে গেছেন (আঙুল/মুখের প্রস্তাবের কার্ডের মতো) --}}
<div class="sig-who">
    <span class="sig-av" aria-hidden="true">{{ mb_substr(trim((string) $who->name), 0, 1) ?: '?' }}</span>
    <div class="sig-who-name">
        <b>{{ $who->name }}</b>
        <small>{{ $who->login_id ?: $who->email }}</small>
    </div>
</div>

<h2 class="sig-tt">{{ __('auth.idle.choose_title') }}</h2>
<p class="sig-ts">{{ __('auth.idle.choose_lead') }}</p>

@if ($errors->any())
    <div role="alert" id="sig-err" class="sig-err">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('me.idle') }}" x-data="{ busy: false }"
      @submit="busy ? $event.preventDefault() : (busy = true)">
    @csrf
    <fieldset class="sig-pick">
        <legend class="sig-sub">{{ __('auth.idle.choose_legend') }}</legend>
        <div class="sig-pick-row sig-pick-row--min">
            @foreach ($choices as $n)
                <label class="sig-pick-n">
                    <input type="radio" name="minutes" value="{{ $n }}" required @checked($n === $current)
                           @if ($errors->has('minutes')) aria-invalid="true" aria-describedby="sig-err" @endif>
                    <span>{{ $n }}<small>{{ __('auth.idle.minutes_unit') }}</small></span>
                </label>
            @endforeach
        </div>
    </fieldset>
    <p class="sig-ts sig-ts--note">{{ __('auth.idle.company_max', ['n' => $companyMax]) }} {{ __('auth.idle.choose_later_note') }}</p>

    <button type="submit" class="sig-go" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
        <span x-show="!busy">{{ __('auth.idle.choose_save') }}</span>
        <span x-show="busy" x-cloak>{{ __('auth.idle.choose_saving') }}</span>
    </button>
</form>
