{{--
    ⭐ ব্যাকআপ কোড দিয়ে ঢোকা — ফোন হাতে নেই (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১৩: "ব্যবহারের পর কোডটা বাতিল ·
    কতগুলো বাকি বলে")।

    ⓘ একই দরজা (`login.code`) আর একই মেলানো ([[MfaService::verify()]]): ছয় অঙ্ক হলে অ্যাপের কোড, নইলে ব্যাকআপ কোড —
    মিললে সেটা খাতা থেকে মোছে, আর চলে না। ভুল কোড তালা বাড়ায়, ঠিক অ্যাপের কোডের মতো। ⓘ "৩০ দিন আর চাইবে না" এখানে নেই —
    ফোন হারানো কম্পিউটারকে বিশ্বাস দেওয়ার সময় নয়।

    @param \App\Models\User $who
    @param int              $codesLeft  এখন কয়টা বাকি
--}}
@include('auth.card._who')

<h2 class="sig-tt">{{ __('auth.card.backup_title') }}</h2>
<p class="sig-ts">{{ __('auth.card.backup_lead', ['total' => \App\Core\Security\MfaService::RECOVERY_CODES]) }}</p>

@error('code')
    @if ($message !== __('auth.code_needed'))
        <div role="alert" id="sig-err" class="sig-err">{{ $message }}</div>
    @endif
@enderror

@if ($codesLeft < 1)
    {{-- ⛔ একটাও বাকি নেই — ঘর দেখানো মানে মিথ্যা আশা; কী করতে হবে সেটা বলা --}}
    <p class="sig-info" role="status">{{ __('auth.card.backup_none') }}</p>
@else
    <form method="POST" action="{{ route('login.code') }}" x-data="{ busy: false }"
          @submit="busy ? $event.preventDefault() : (busy = true)">
        @csrf
        <input type="hidden" name="backup" value="1">
        <div class="sig-fl">
            <input id="code" name="code" type="text" placeholder=" " required autofocus maxlength="32"
                   autocomplete="one-time-code" spellcheck="false" autocapitalize="characters" class="sig-mono"
                   aria-describedby="sig-backup-after @if ($errors->has('code') && $errors->first('code') !== __('auth.code_needed')) sig-err @endif"
                   @if ($errors->has('code') && $errors->first('code') !== __('auth.code_needed')) aria-invalid="true" @endif>
            <label for="code">{{ __('auth.card.backup_label') }}</label>
        </div>

        <button type="submit" class="sig-go" :aria-busy="busy" :class="busy && 'pointer-events-none opacity-70'">
            <span x-show="!busy">{{ __('auth.card.enter') }}</span>
            <span x-show="busy" x-cloak>{{ __('auth.card.entering') }}</span>
        </button>
    </form>

    <p class="sig-info" id="sig-backup-after">{{ trans_choice('auth.card.backup_after', $codesLeft - 1, ['count' => $codesLeft - 1]) }}</p>
@endif

<p class="sig-ql"><a href="{{ route('login') }}" class="sig-link">{{ __('auth.card.backup_back') }}</a></p>
