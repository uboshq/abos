{{--
    ⭐ প্রোফাইল › আমার ডিভাইস ও লগইন (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৭)।

    ⓘ এক তালিকায় সব দরজা: আঙুল/মুখের চাবি, অ্যাপের ফোন, "৩০ দিন কোড চাইবে না" কম্পিউটার, আর Authenticator। নিচে ব্যাকআপ কোড
    আর পাসওয়ার্ড। ⛔ কিছুই নতুন করে লেখা নয় — প্রতিটা সারির কাজ নিজের পুরনো জায়গায় ([[PasskeyController]]-এর মাথার নোট)।

    ⓘ নমুনার সাথে তফাত: "পাসওয়ার্ড শেষ বদলানো: ১২ নভে" নেই — খাতায় পাসওয়ার্ড বদলের তারিখের কোনো ঘর নেই, আর বানানো তারিখ
    দেখানো মিথ্যা হত; কেবল "পাসওয়ার্ড বদলান"। ফোনের "যোগ" তারিখও খাতায় নেই (টোকেন নবায়নে বদলায়) → "—"।

    @param \Illuminate\Support\Collection $passkeys
    @param list<array>                    $phones     [[MeDevicesController::listFor()]]
    @param \Illuminate\Support\Collection $computers  [[TrustedComputers::liveFor()]]
    @param bool                           $twoStep
    @param int                            $codesLeft
    @param bool                           $notMe      "এটা আমি নই" থেকে এলেন (পর্দা ১৯)
    @param \Illuminate\Support\Collection $ssoLinks   নিজের Google / Microsoft / SSO জোড়া ([[SingleSignOn::linksOf()]])
    @param list<string>                   $ssoWays    এই কোম্পানিতে চালু provider — "যুক্ত করুন" কেবল এগুলোর
--}}
@php
    $facts = app(\App\Core\Services\ProfileFacts::class);
    $day = fn ($at) => $at ? $at->translatedFormat('j M') : __('auth.devices.never');
    $seen = fn ($at) => $at ? $facts->ago($at) : __('auth.devices.never');
    $user = auth()->user();
@endphp

<div class="sig-board">
    <div class="sig-bh">
        <h1><a href="{{ route('me.profile') }}" class="sig-link">{{ __('profile.title') }}</a> › <b>{{ __('auth.devices.title') }}</b></h1>
        {{-- ⓘ কোম্পানির নীতি আঙুল/মুখ বন্ধ রাখলে "যোগ করুন" নেই ([[LoginWays]], পর্দা ২৮) --}}
        @if ($passkeyAllowed ?? true)
        <div x-data="passkeyAdd" data-passkey-add
             data-options="{{ route('passkey.options') }}" data-store="{{ route('passkey.store', ['from' => 'devices']) }}">
            <button type="button" class="sig-bb" @click="add" :aria-busy="busy" :disabled="waiting">
                <span x-show="! waiting">{{ __('auth.devices.add') }}</span>
                <span x-show="waiting" x-cloak>{{ __('auth.devices.adding') }}</span>
            </button>
            <p role="alert" class="sig-bb-err" x-show="failed" x-cloak>
                <span x-show="! unsupported">{{ __('auth.card.passkey_add_failed') }}</span>
                <span x-show="unsupported">{{ __('auth.devices.unsupported') }}</span>
            </p>
        </div>
        @endif
    </div>

    @if ($notMe ?? false)
        <p role="alert" class="sig-warnbar"><b>{{ __('auth.devices.not_me_title') }}</b> {{ __('auth.devices.not_me_lead') }}</p>
    @endif

    @if (session('status'))
        <p role="status" class="sig-ok-note sig-board-note">{{ session('status') }}</p>
    @endif

    <div class="sig-table">
        {{-- ⓘ `ui-list` — থিমের পাহারার নাম; চেহারা নমুনার, signin-glass.css ফেরায় --}}
        <table class="ui-list">
            <thead>
                <tr>
                    <th scope="col">{{ __('auth.devices.col_device') }}</th>
                    <th scope="col">{{ __('auth.devices.col_kind') }}</th>
                    <th scope="col">{{ __('auth.devices.col_added') }}</th>
                    <th scope="col">{{ __('auth.devices.col_used') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('auth.devices.col_action') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($passkeys as $key)
                    <tr>
                        <td>{{ $key->label }}</td>
                        <td><span class="sig-chip">{{ __('auth.devices.kind_passkey') }}</span></td>
                        <td>{{ $day($key->created_at) }}</td>
                        <td>{{ $seen($key->last_used_at) }}</td>
                        <td>
                            <form method="POST" action="{{ route('me.passkeys.forget', $key->public_id) }}"
                                  data-confirm="{{ __('auth.devices.remove_confirm') }}" data-confirm-tone="danger">
                                @csrf @method('DELETE')
                                <button type="submit" class="sig-rd">{{ __('auth.devices.remove') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach

                @foreach ($phones as $phone)
                    <tr>
                        <td>{{ $phone['name'] }}</td>
                        <td><span class="sig-chip">{{ __('auth.devices.kind_phone') }}{{ $phone['app_version'] ? ' · '.$phone['app_version'] : '' }}{{ ($phone['pin'] ?? false) ? ' · '.__('auth.pin.device') : '' }}</span></td>
                        <td>{{ __('auth.devices.never') }}</td>
                        <td>{{ $seen($phone['last_used_at']) }}</td>
                        <td>
                            <form method="POST" action="{{ route('me.devices.sign_out', $phone['id']) }}"
                                  data-confirm="{{ __('profile.remove_phone_confirm') }}" data-confirm-tone="danger">
                                @csrf @method('DELETE')
                                <button type="submit" class="sig-rd">{{ __('auth.devices.sign_out') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach

                @foreach ($computers as $computer)
                    <tr>
                        <td>{{ $computer->label }}</td>
                        <td><span class="sig-chip">{{ __('auth.devices.kind_trusted', ['days' => \App\Core\Security\TrustedComputers::DAYS]) }}</span></td>
                        <td>{{ $day($computer->created_at) }}</td>
                        <td>{{ $seen($computer->last_used_at) }}</td>
                        <td>
                            <form method="POST" action="{{ route('me.computers.forget', $computer->public_id) }}"
                                  data-confirm="{{ __('auth.devices.remove_confirm') }}" data-confirm-tone="danger">
                                @csrf @method('DELETE')
                                <button type="submit" class="sig-rd">{{ __('auth.devices.remove') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach

                <tr>
                    <td>{{ __('auth.devices.authenticator') }}</td>
                    <td><span class="sig-chip">{{ __('auth.devices.kind_authenticator') }}</span></td>
                    <td>{{ $twoStep ? $day($user?->mfa_confirmed_at) : __('auth.devices.never') }}</td>
                    <td>{{ __('auth.devices.never') }}</td>
                    <td><a href="{{ route('mfa') }}" class="sig-rd sig-rd--go">{{ $twoStep ? __('auth.devices.change') : __('auth.devices.turn_on') }}</a></td>
                </tr>
            </tbody>
        </table>
        @if ($passkeys->isEmpty() && $phones === [] && $computers->isEmpty())
            <p class="sig-board-note">{{ __('auth.devices.empty') }}</p>
        @endif
    </div>

    {{--
        ⭐ Google · Microsoft · অফিসের SSO — নিজের অ্যাকাউন্ট জোড়া ও খোলা ([[SingleSignOnController]])। ⛔ দুটোতেই আবার
        পাসওয়ার্ড; লগইন পাতায় মানুষ খোঁজা কেবল এই জোড়া দিয়ে, ইমেইল দিয়ে কখনো নয়।
    --}}
    @if (($ssoLinks ?? collect())->isNotEmpty() || ($ssoWays ?? []) !== [] || $errors->has('sso') || $errors->has('sso_password'))
        <section class="sig-sso-box" aria-labelledby="sso-links-title">
            <h2 id="sso-links-title">{{ __('auth.sso.title') }}</h2>
            <p class="sig-board-note">{{ __('auth.sso.lead') }}</p>
            @error('sso')
                <p role="alert" class="sig-bb-err">{{ $message }}</p>
            @enderror
            @error('sso_password')
                <p role="alert" class="sig-bb-err">{{ $message }}</p>
            @enderror
            <ul class="sig-sso-list">
                @forelse ($ssoLinks as $link)
                    <li>
                        <span>@include('auth.card._sso-icon', ['way' => $link->provider])</span>
                        <span class="sig-sso-who">
                            <b translate="no">{{ __('auth.sso.name.'.$link->provider) }}</b>
                            <small>{{ $link->email ? $link->email.' · ' : '' }}{{ __('auth.sso.linked_on', ['date' => $day($link->created_at)]) }} · {{ __('auth.sso.used_on', ['date' => $seen($link->last_used_at)]) }}</small>
                        </span>
                        <details class="sig-codes-new">
                            <summary class="sig-rd">{{ __('auth.sso.unlink') }}</summary>
                            <form method="POST" action="{{ route('me.sso.unlink', $link->public_id) }}">
                                @csrf @method('DELETE')
                                <label for="sso-unlink-{{ $link->public_id }}">{{ __('auth.sso.password_again') }}</label>
                                <input id="sso-unlink-{{ $link->public_id }}" name="password" type="password" autocomplete="current-password" required>
                                <button type="submit" class="sig-bb">{{ __('auth.sso.unlink') }}</button>
                            </form>
                        </details>
                    </li>
                @empty
                    <li class="sig-board-note">{{ __('auth.sso.none') }}</li>
                @endforelse
            </ul>
            @foreach ($ssoWays ?? [] as $way)
                <details class="sig-codes-new">
                    <summary class="sig-link">{{ __('auth.sso.link', ['provider' => __('auth.sso.name.'.$way)]) }}</summary>
                    <form method="POST" action="{{ route('me.sso.link') }}">
                        @csrf
                        <input type="hidden" name="provider" value="{{ $way }}">
                        <label for="sso-link-{{ $way }}">{{ __('auth.sso.password_again') }}</label>
                        <input id="sso-link-{{ $way }}" name="password" type="password" autocomplete="current-password" required>
                        <button type="submit" class="sig-bb">{{ __('auth.sso.link', ['provider' => __('auth.sso.name.'.$way)]) }}</button>
                    </form>
                </details>
            @endforeach
        </section>
    @endif

    <div class="sig-bf">
        @if ($twoStep)
            <span>{{ trans_choice('auth.devices.codes_left', $codesLeft, ['count' => $codesLeft]) }}</span>
            <details class="sig-codes-new" @if ($errors->has('codes_password')) open @endif>
                <summary class="sig-link">{{ __('auth.devices.new_codes', ['count' => \App\Core\Security\MfaService::RECOVERY_CODES]) }}</summary>
                <form method="POST" action="{{ route('mfa.codes') }}">
                    @csrf
                    <label for="codes-password">{{ __('auth.devices.new_codes_confirm') }}</label>
                    <input id="codes-password" name="password" type="password" autocomplete="current-password" required
                           @if ($errors->has('codes_password')) aria-invalid="true" aria-describedby="codes-err" @endif>
                    <button type="submit" class="sig-bb">{{ __('auth.devices.make') }}</button>
                    @error('codes_password')
                        <span id="codes-err" role="alert" class="sig-bb-err">{{ $message }}</span>
                    @enderror
                </form>
            </details>
        @endif
        <a href="{{ route('profile') }}#password" class="sig-link">{{ __('auth.devices.change_password') }}</a>
    </div>
</div>
