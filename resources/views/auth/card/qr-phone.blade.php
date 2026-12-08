{{--
    ⭐ ফোনে — কম্পিউটারে ঢোকার অনুমোদন (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২২-এর দ্বিতীয় ফোন:
    ব্রাউজার · কোথা থেকে · কোম্পানি · সময়, তিনটা সংখ্যা, "না, আমি নই" · "অনুমোদন")। দরজা [[QrSignInController]]।

    ⓘ সংখ্যা তিনটা রেডিও-বোতাম — একটা বাছা না হলে "অনুমোদন" পাঠায় না (required)। ⛔ ভুল সংখ্যা মানে বাতিল, দ্বিতীয় চেষ্টা
    নেই ([[QrSignIn::approve()]])।
    ⓘ নমুনার তৃতীয় ফোন ("ফোনে আঙুল দিন") অ্যাপের নিজের তালা — ধাপ ছ (অ্যাপের PIN/আঙুল)। ওয়েবের পাতায় মানুষটা আগে থেকেই
    ঢোকা, আর সংখ্যা মেলানোই চুরি-ঠেকানোর তালা।

    @param \App\Models\User $who
    @param string           $token
    @param array            $seen    [[QrSignIn::scan()]]-এর উত্তর
    @param string|null      $result  approved | wrong | denied | expired (অনুমোদন/বাতিলের পরে)
--}}
@php
    $ended = $result ?? (($seen['ok'] ?? false) ? null : ($seen['reason'] ?? 'expired'));
    $endings = [
        'approved' => ['green', 'qr_done'],
        'wrong' => ['red', 'qr_wrong'],
        'denied' => ['red', 'qr_denied'],
        'expired' => ['plain', 'qr_expired'],
        'off' => ['plain', 'qr_off'],
        'taken' => ['red', 'qr_taken'],
    ];
    [$tone, $key] = $endings[$ended] ?? $endings['expired'];
@endphp

<div class="sig-who">
    <span class="sig-av" aria-hidden="true">{{ mb_substr(trim((string) $who->name), 0, 1) ?: '?' }}</span>
    <div class="sig-who-name">
        <b>{{ $who->name }}</b>
        <small>{{ $who->login_id ?: $who->email }}</small>
    </div>
</div>

@if ($ended === null)
    <h2 class="sig-tt">{{ __('auth.card.qr_phone_title') }}</h2>

    <dl class="sig-facts">
        <div><dt>{{ __('auth.card.qr_browser') }}</dt><dd>{{ $seen['browser'] }}</dd></div>
        <div><dt>{{ __('auth.card.qr_where') }}</dt><dd>{{ $seen['place'] ?: __('auth.card.qr_where_unknown') }}</dd></div>
        <div><dt>{{ __('auth.card.qr_company') }}</dt><dd>{{ $seen['company'] }}</dd></div>
        <div><dt>{{ __('auth.card.qr_time') }}</dt><dd>{{ __('auth.card.qr_now') }}</dd></div>
    </dl>

    <form method="POST" action="{{ route('qr.approve', ['token' => $token]) }}" id="qr-approve">
        @csrf
        <fieldset class="sig-pick">
            <legend class="sig-sub">{{ __('auth.card.qr_which') }}</legend>
            <div class="sig-pick-row">
                @foreach ($seen['choices'] as $n)
                    <label class="sig-pick-n">
                        <input type="radio" name="number" value="{{ $n }}" required>
                        <span>{{ $n }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    </form>

    <div class="sig-pair">
        <form method="POST" action="{{ route('qr.deny', ['token' => $token]) }}">
            @csrf
            <button type="submit" class="sig-ghost">{{ __('auth.card.qr_not_me') }}</button>
        </form>
        <button type="submit" form="qr-approve" class="sig-go">{{ __('auth.card.qr_approve') }}</button>
    </div>
@else
    <div class="sig-state" role="status">
        <div class="sig-bigic {{ $tone === 'green' ? 'sig-bigic--green' : ($tone === 'red' ? 'sig-bigic--red' : '') }}" aria-hidden="true">
            @if ($tone === 'green')
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            @else
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/></svg>
            @endif
        </div>
        <h2 class="sig-tt">{{ __('auth.card.'.$key.'_title') }}</h2>
        <p class="sig-ts">{{ __('auth.card.'.$key.'_lead') }}</p>
    </div>
    @if ($ended === 'denied' || $ended === 'wrong' || $ended === 'taken')
        <p class="sig-ql"><a href="{{ route('me.devices') }}" class="sig-link">{{ __('auth.card.devices_path') }}</a></p>
    @endif
    <a href="{{ route('dashboard') }}" class="sig-ghost">{{ __('auth.card.go_dashboard') }}</a>
@endif
