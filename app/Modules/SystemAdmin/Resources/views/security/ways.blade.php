{{--
    ⭐ লগইন নিরাপত্তা › লগইনের উপায় — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৮ ("প্রতিটা কোম্পানি নিজে
    ঠিক করে — কোডে নয়")। [[LoginWaysController]] · [[LoginWays]]

    ⓘ সারির ক্রম নমুনার। সারি চার রকম: চালু-বন্ধ করা যায় (`switch`), তালাবদ্ধ (`fixed`), অন্য পাতায় বদলায় (`link`), আর
    কোম্পানির নিজের Google / Microsoft / SSO অ্যাপ (`sso`) — অবস্থা সারিতে, চাবি নিচের নিজের ঘরে ([[LoginWaysController::saveSso()]])।

    @param bool $passkey  @param bool $qr  @param bool $appPin  @param bool $rememberDefault  @param bool $mayRemember
    @param int  $idleMinutes  @param int $lockTries  @param int $lockMinutes
    @param array{warn: int, close: int, never: int}|null $idleLogin
    @param list<string> $networks  @param string $myIp
    @param \Illuminate\Support\Collection<string, \App\Models\SsoApp> $apps  @param array<string, bool> $appsReady  @param string $backUrl
--}}
@php
    $rows = [
        ['key' => 'passkey', 'kind' => 'switch', 'on' => $passkey, 'note' => __('system_admin::security.ways_passkey_note')],
        ['key' => 'qr', 'kind' => 'switch', 'on' => $qr, 'note' => __('system_admin::security.ways_qr_note')],
        ['key' => 'authenticator', 'kind' => 'link', 'note' => __('system_admin::security.ways_authenticator_note'),
            'href' => route('system_admin.login-security'), 'link' => __('system_admin::security.ways_who_must')],
        ['key' => 'google', 'kind' => 'sso'],
        ['key' => 'microsoft', 'kind' => 'sso'],
        ['key' => 'oidc', 'kind' => 'sso'],
        ['key' => 'app_pin', 'kind' => 'switch', 'on' => $appPin, 'note' => __('system_admin::security.ways_app_pin_note', ['digits' => \App\Core\Security\AppPin::DIGITS, 'tries' => \App\Core\Security\AppPin::TRIES])],
        // ⓘ গোটা ব্যবস্থার — সব কোম্পানির মালিক ছাড়া অন্যের কাছে কেবল অবস্থা, আর কেন, ব্যাখ্যার লাইনেই (ফোনেও জায়গা পায়)
        ['key' => 'remember_default', 'kind' => $mayRemember ? 'switch' : 'owner', 'on' => $rememberDefault,
            'note' => __('system_admin::security.ways_remember_note').($mayRemember ? '' : ' · '.__('system_admin::security.ways_owner_only'))],
        ['key' => 'lock', 'kind' => 'fixed', 'note' => __('system_admin::security.ways_lock_note', ['tries' => $lockTries, 'minutes' => $lockMinutes])],
        // ⭐ office network ([[OfficeNetwork]]) - the state here, the addresses in their own form below
        ['key' => 'networks', 'kind' => 'link', 'href' => '#office-network', 'link' => __('system_admin::security.change'), 'note' => $networks === []
            ? __('system_admin::security.networks_off') : trans_choice('system_admin::security.networks_on', count($networks), ['count' => count($networks)])],
        ['key' => 'idle', 'kind' => 'link', 'note' => $idleMinutes > 0
            ? __('system_admin::security.minutes', ['n' => $idleMinutes]) : __('system_admin::security.never'),
            'href' => route('system_admin.control-panel', ['find' => __('system_admin::settings.auto_logout_minutes')]), 'link' => __('system_admin::security.change')],
        // ⭐ অচল লগইন ([[IdleLogins]]) — অবস্থা এখানে, বদল কন্ট্রোল প্যানেলে
        ['key' => 'idle_login', 'kind' => 'link', 'note' => $idleLogin === null ? __('system_admin::security.idle_login_off') : __('system_admin::security.idle_login_state', $idleLogin),
            'href' => route('system_admin.control-panel', ['find' => __('system_admin::settings.idle_login_on')]), 'link' => __('system_admin::security.change')],
        ['key' => 'password', 'kind' => 'fixed', 'note' => __('system_admin::security.ways_password_note')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('system_admin::security.ways_title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('system_admin::security.ways_title')" :info="__('system_admin::security.ways_info')">
            <x-slot:actions>
                <x-ui.button tone="primary" type="submit" form="ways-form">{{ __('system_admin::security.ways_save') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>

    <x-ui.errors />

    <x-ui.saved from="status" />

    <form id="ways-form" method="POST" action="{{ route('system_admin.login-ways.update') }}" data-login-ways>
        @csrf
        @method('PUT')

        <div data-boxed class="divide-y divide-(--color-border) overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            @foreach ($rows as $row)
                <div class="flex min-h-14 items-center justify-between gap-4 px-4 py-3" data-way="{{ $row['key'] }}" data-way-kind="{{ $row['kind'] }}">
                    <div class="min-w-0">
                        <p id="way-{{ $row['key'] }}-title" class="text-sm font-semibold text-(--color-ink)">{{ __('system_admin::security.ways_'.$row['key']) }}</p>
                        @if ($row['kind'] === 'sso')
                            @php
                                $app = $apps->get($row['key']);
                                $row['note'] = $app === null ? __('system_admin::security.sso_not_set')
                                    : (! ($appsReady[$row['key']] ?? false) ? __('system_admin::security.sso_off')
                                    : ($app->domain ? __('system_admin::security.sso_domain_is', ['domain' => $app->domain]) : __('system_admin::security.sso_no_domain')));
                            @endphp
                        @endif
                        <p id="way-{{ $row['key'] }}-note" class="mt-0.5 text-xs text-(--color-ink-muted)">{{ $row['note'] }}</p>
                    </div>

                    @if ($row['kind'] === 'sso')
                        <span class="flex shrink-0 items-center gap-3">
                            @if ($appsReady[$row['key']] ?? false)
                                <span class="rounded-full bg-(--color-badge-success-bg) px-2 py-0.5 text-2xs font-semibold text-(--color-badge-success-ink)">{{ __('system_admin::security.sso_on') }}</span>
                            @endif
                            <a href="#sso-{{ $row['key'] }}" aria-describedby="way-{{ $row['key'] }}-title"
                               class="text-sm font-semibold text-(--color-link) underline-offset-2 hover:underline">{{ $apps->has($row['key']) ? __('system_admin::security.change') : __('system_admin::security.sso_set') }}</a>
                        </span>
                    @elseif ($row['kind'] === 'link')
                        <a href="{{ $row['href'] }}" aria-describedby="way-{{ $row['key'] }}-title"
                           class="shrink-0 text-sm font-semibold text-(--color-link) underline-offset-2 hover:underline">{{ $row['link'] }}</a>
                    @else
                        <span class="flex shrink-0 items-center gap-2">
                            @if ($row['kind'] === 'fixed')
                                <x-ui.icon name="lock" :size="14" class="text-(--color-ink-muted)" />
                            @endif

                            {{-- ⓘ চেকবক্সটাই সুইচ (role="switch") — বন্ধ থাকলে লুকানো ঘরের 0 যায় ([[notification::party.partials.auto-switch]]-এর একই ছাঁচ);
                                 অচল সারিতে নাম নেই, তাই কিছুই পাঠায় না --}}
                            <label class="relative inline-flex shrink-0 items-center {{ $row['kind'] === 'switch' ? 'cursor-pointer' : 'cursor-not-allowed' }}">
                                @if ($row['kind'] === 'switch')
                                    <input type="hidden" name="ways[{{ $row['key'] }}]" value="0">
                                @endif
                                <input type="checkbox" role="switch" class="peer sr-only"
                                       @if ($row['kind'] === 'switch') name="ways[{{ $row['key'] }}]" value="1" @else disabled @endif
                                       @checked($row['kind'] === 'fixed' || ($row['on'] ?? false))
                                       aria-labelledby="way-{{ $row['key'] }}-title" aria-describedby="way-{{ $row['key'] }}-note">
                                <span aria-hidden="true"
                                      class="h-6 w-11 rounded-full bg-(--color-border-strong) transition-colors peer-checked:bg-(--color-brand-600) peer-disabled:opacity-50
                                             peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-(--color-brand-500)"></span>
                                <span aria-hidden="true"
                                      class="absolute start-0.5 size-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5 rtl:peer-checked:-translate-x-5"></span>
                            </label>
                        </span>
                    @endif
                </div>
            @endforeach
        </div>
    </form>

    {{-- ⭐ The office network ([[OfficeNetwork]]) - scroll-mt as below: the row's link jumps here under the sticky bars --}}
    <section id="office-network" class="mt-6 scroll-mt-28" aria-labelledby="networks-title">
        <h2 id="networks-title" class="text-base font-semibold text-(--color-ink)">{{ __('system_admin::security.networks_title') }}</h2>
        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('system_admin::security.networks_lead') }}</p>
        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('system_admin::security.networks_who') }}</p>

        <form method="POST" action="{{ route('system_admin.login-ways.networks') }}" data-office-network
              class="mt-3 space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
            @csrf
            @method('PUT')
            <div>
                <label for="networks" class="mb-1 block text-sm font-medium">{{ __('system_admin::security.networks_field') }}</label>
                <textarea name="networks" id="networks" rows="4" spellcheck="false" translate="no" autocomplete="off"
                          aria-describedby="networks-hint{{ $errors->has('networks') ? ' networks-error' : '' }}" @if ($errors->has('networks')) aria-invalid="true" @endif
                          class="w-full rounded-(--radius-field) border bg-(--color-surface-card) px-3 py-1.5 font-mono text-xs {{ $errors->has('networks') ? 'border-(--color-danger)' : 'border-(--color-border)' }}">{{ old('networks', implode("\n", $networks)) }}</textarea>
                <p id="networks-hint" class="mt-1 text-2xs text-(--color-ink-muted)">{{ __('system_admin::security.networks_hint', ['ip' => $myIp]) }}</p>
                @error('networks')<p id="networks-error" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p>@enderror
            </div>
            <x-ui.button tone="primary" type="submit">{{ __('system_admin::security.ways_save') }}</x-ui.button>
        </form>
    </section>

    {{--
        ⭐ কোম্পানির নিজের Google / Microsoft / অফিসের SSO অ্যাপ (নমুনা, পর্দা ২৮; [[SingleSignOn]])। ⓘ প্রতিটা নিজের ফর্মে
        (উপরের ফর্মের ভিতরে ফর্ম বসে না); ⛔ গোপন চাবি কখনো ফেরে না — ঘর খালি, "বসানো আছে" লেখা।
    --}}
    <section class="mt-6" aria-labelledby="sso-title">
        <h2 id="sso-title" class="text-base font-semibold text-(--color-ink)">{{ __('system_admin::security.sso_title') }}</h2>
        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('system_admin::security.sso_lead') }}</p>
        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('system_admin::security.sso_back_url') }} <code class="select-all break-all rounded bg-(--color-surface-sunken) px-1">{{ $backUrl }}</code></p>

        <div class="mt-3 space-y-3">
            @foreach (\App\Models\SsoApp::PROVIDERS as $p)
                @php
                    $app = $apps->get($p);
                @endphp
                {{-- ⓘ উপরের "বসান/বদলান" লিংক এখানে লাফায় — scroll-mt-28 (112px) যাতে সারির মাথা sticky মাথার বার আর
                     মডিউল বারের নিচে না ঢাকে (নীল চেহারা ৭৬৮-এ দুটো মিলে 98px; axe target-size, samlfinal ১১ ডিসেম্বর) --}}
                <details id="sso-{{ $p }}" class="scroll-mt-28 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)" @if ($errors->has($p.'.*')) open @endif>
                    <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-(--color-ink)">{{ __('system_admin::security.ways_'.$p) }}</summary>
                    <form method="POST" action="{{ route('system_admin.login-ways.sso', $p) }}" class="grid gap-3 border-t border-(--color-border) px-4 py-3 sm:grid-cols-2">
                        @csrf
                        @method('PUT')
                        {{-- ⭐ অফিসের SSO — OpenID Connect না SAML 2.0 (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬; [[SamlSignOn]]); বোতাম আর জোড়া একই --}}
                        @if ($p === 'oidc')
                            <x-ui.select :name="$p.'[protocol]'" :id="'sso-'.$p.'-protocol'" :label="__('system_admin::security.sso_protocol')"
                                         :options="['oidc' => __('system_admin::security.sso_protocol_oidc'), 'saml' => __('system_admin::security.sso_protocol_saml')]"
                                         :selected="old($p.'.protocol', $app?->protocol ?? 'oidc')" required />
                        @endif
                        {{-- ⓘ অফিসের ঘরে চাবি কেবল OpenID Connect-এ লাগে — SAML-এ সনদ; তাই এখানে বাধ্যতামূলক বলে সার্ভার, ভাষা দেখে --}}
                        <x-ui.field :name="$p.'[client_id]'" :id="'sso-'.$p.'-client'" :error-key="$p.'.client_id'" :label="__('system_admin::security.sso_client_id')"
                                    :value="old($p.'.client_id', $app?->client_id)" autocomplete="off" spellcheck="false" translate="no" :required="$p !== 'oidc'" />
                        <x-ui.field :name="$p.'[client_secret]'" :id="'sso-'.$p.'-secret'" :error-key="$p.'.client_secret'" type="password" :label="__('system_admin::security.sso_client_secret')"
                                    :hint="$app?->client_secret ? __('system_admin::security.sso_secret_kept') : null" :required="$app === null && $p !== 'oidc'" autocomplete="new-password" />
                        @if ($p === 'microsoft')
                            <x-ui.field :name="$p.'[tenant]'" :id="'sso-'.$p.'-tenant'" :error-key="$p.'.tenant'" :label="__('system_admin::security.sso_tenant')"
                                        :value="old($p.'.tenant', $app?->tenant)" :hint="__('system_admin::security.sso_tenant_hint')" autocomplete="off" spellcheck="false" required />
                        @endif
                        @if ($p === 'oidc')
                            <x-ui.field :name="$p.'[issuer]'" :id="'sso-'.$p.'-issuer'" :error-key="$p.'.issuer'" type="url" :label="__('system_admin::security.sso_issuer')"
                                        :value="old($p.'.issuer', $app?->speaksSaml() ? null : $app?->issuer)" :hint="__('system_admin::security.sso_issuer_hint')" autocomplete="off" spellcheck="false" />
                            {{-- ── SAML 2.0 — IdP-র তিনটা কথা, আর IdP-তে বসানোর এই কোম্পানির দুই ঠিকানা ── --}}
                            <x-ui.field :name="$p.'[saml_entity]'" :id="'sso-'.$p.'-saml-entity'" :error-key="$p.'.saml_entity'" :label="__('system_admin::security.saml_entity')"
                                        :value="old($p.'.saml_entity', $app?->speaksSaml() ? $app?->issuer : null)" :hint="__('system_admin::security.saml_entity_hint')" autocomplete="off" spellcheck="false" translate="no" />
                            <x-ui.field :name="$p.'[saml_sso_url]'" :id="'sso-'.$p.'-saml-url'" :error-key="$p.'.saml_sso_url'" type="url" :label="__('system_admin::security.saml_sso_url')"
                                        :value="old($p.'.saml_sso_url', $app?->saml_sso_url)" autocomplete="off" spellcheck="false" />
                            {{-- ⓘ সনদের ঘর [[x-ui.field]]-এর মতোই — লেবেল, সাহায্য, ভুল (aria-invalid + aria-describedby) একই ধাঁচে; field-এ textarea নেই বলে হাতে --}}
                            <div class="sm:col-span-2">
                                <label for="sso-{{ $p }}-saml-cert" class="mb-1 block text-sm font-medium">{{ __('system_admin::security.saml_cert') }}</label>
                                <textarea name="{{ $p }}[saml_cert]" id="sso-{{ $p }}-saml-cert" rows="4" spellcheck="false" translate="no" autocomplete="off"
                                          aria-describedby="sso-{{ $p }}-saml-cert-hint{{ $errors->has($p.'.saml_cert') ? ' sso-'.$p.'-saml-cert-error' : '' }}" @if ($errors->has($p.'.saml_cert')) aria-invalid="true" @endif
                                          class="w-full rounded-(--radius-field) border bg-(--color-surface-card) px-3 py-1.5 font-mono text-xs {{ $errors->has($p.'.saml_cert') ? 'border-(--color-danger)' : 'border-(--color-border)' }}">{{ old($p.'.saml_cert', $app?->saml_cert) }}</textarea>
                                <p id="sso-{{ $p }}-saml-cert-hint" class="mt-1 text-2xs text-(--color-ink-muted)">{{ __('system_admin::security.saml_cert_hint') }}</p>
                                @error($p.'.saml_cert')<p id="sso-{{ $p }}-saml-cert-error" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p>@enderror
                            </div>
                            <x-ui.field :name="$p.'[saml_email_attr]'" :id="'sso-'.$p.'-saml-email'" :error-key="$p.'.saml_email_attr'" :label="__('system_admin::security.saml_email_attr')"
                                        :value="old($p.'.saml_email_attr', $app?->saml_email_attr)" :hint="__('system_admin::security.saml_email_attr_hint')" autocomplete="off" spellcheck="false" translate="no" />
                            <p class="text-sm text-(--color-ink-muted) sm:col-span-2">
                                {{ __('system_admin::security.saml_sp') }}<br>
                                {{ __('system_admin::security.saml_metadata') }} <code translate="no" class="select-all break-all rounded bg-(--color-surface-sunken) px-1">{{ $samlMetadata }}</code><br>
                                {{ __('system_admin::security.saml_acs') }} <code translate="no" class="select-all break-all rounded bg-(--color-surface-sunken) px-1">{{ $samlAcs }}</code>
                            </p>
                        @endif
                        <x-ui.field :name="$p.'[domain]'" :id="'sso-'.$p.'-domain'" :error-key="$p.'.domain'" :label="__('system_admin::security.sso_domain')"
                                    :value="old($p.'.domain', $app?->domain)" :hint="__('system_admin::security.sso_domain_hint')" autocomplete="off" spellcheck="false" />
                        <label class="flex items-center gap-2 text-sm text-(--color-ink) sm:col-span-2">
                            <input type="hidden" name="{{ $p }}[enabled]" value="0">
                            <input type="checkbox" name="{{ $p }}[enabled]" value="1" @checked(old($p.'.enabled', $app?->enabled ?? true))>
                            {{ __('system_admin::security.sso_enabled') }}
                        </label>
                        <div class="sm:col-span-2">
                            <x-ui.button tone="primary" type="submit">{{ __('system_admin::security.ways_save') }}</x-ui.button>
                        </div>
                    </form>
                </details>
            @endforeach
        </div>
    </section>
</x-layouts.app>
