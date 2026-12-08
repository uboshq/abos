{{--
    ⭐ লগইন নিরাপত্তা › লগইনের উপায় — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৮ ("প্রতিটা কোম্পানি নিজে
    ঠিক করে — কোডে নয়")। [[LoginWaysController]] · [[LoginWays]]

    ⓘ সারির ক্রম নমুনার। সুইচ তিন রকম: চালু-বন্ধ করা যায় (`input`), "শীঘ্রই আসছে" (বন্ধ, অচল), আর তালাবদ্ধ বা অন্য পাতায়
    বদলায় (লিংক)। ⛔ যা বানানো হয়নি তা কখনো চালু-যোগ্য সুইচের মতো দেখায় না (সমন্বয়ক, ৮ ডিসেম্বর ২০২৬)।

    @param bool $passkey  @param bool $qr  @param bool $rememberDefault  @param bool $mayRemember
    @param int  $idleMinutes  @param int $lockTries  @param int $lockMinutes
--}}
@php
    $rows = [
        ['key' => 'passkey', 'kind' => 'switch', 'on' => $passkey, 'note' => __('system_admin::security.ways_passkey_note')],
        ['key' => 'qr', 'kind' => 'switch', 'on' => $qr, 'note' => __('system_admin::security.ways_qr_note')],
        ['key' => 'authenticator', 'kind' => 'link', 'note' => __('system_admin::security.ways_authenticator_note'),
            'href' => route('system_admin.login-security'), 'link' => __('system_admin::security.ways_who_must')],
        ['key' => 'google', 'kind' => 'soon', 'note' => __('system_admin::security.ways_sso_note')],
        ['key' => 'microsoft', 'kind' => 'soon', 'note' => __('system_admin::security.ways_sso_note')],
        ['key' => 'app_pin', 'kind' => 'soon', 'note' => __('system_admin::security.ways_app_pin_note')],
        // ⓘ গোটা ব্যবস্থার — সব কোম্পানির মালিক ছাড়া অন্যের কাছে কেবল অবস্থা, আর কেন, ব্যাখ্যার লাইনেই (ফোনেও জায়গা পায়)
        ['key' => 'remember_default', 'kind' => $mayRemember ? 'switch' : 'owner', 'on' => $rememberDefault,
            'note' => __('system_admin::security.ways_remember_note').($mayRemember ? '' : ' · '.__('system_admin::security.ways_owner_only'))],
        ['key' => 'lock', 'kind' => 'fixed', 'note' => __('system_admin::security.ways_lock_note', ['tries' => $lockTries, 'minutes' => $lockMinutes])],
        ['key' => 'idle', 'kind' => 'link', 'note' => $idleMinutes > 0
            ? __('system_admin::security.minutes', ['n' => $idleMinutes]) : __('system_admin::security.never'),
            'href' => route('system_admin.control-panel', ['find' => __('system_admin::settings.auto_logout_minutes')]), 'link' => __('system_admin::security.change')],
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

    @if (session('status'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('status') }}
        </div>
    @endif

    <form id="ways-form" method="POST" action="{{ route('system_admin.login-ways.update') }}" data-login-ways>
        @csrf
        @method('PUT')

        <div data-boxed class="divide-y divide-(--color-border) overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            @foreach ($rows as $row)
                <div class="flex min-h-14 items-center justify-between gap-4 px-4 py-3" data-way="{{ $row['key'] }}" data-way-kind="{{ $row['kind'] }}">
                    <div class="min-w-0">
                        <p id="way-{{ $row['key'] }}-title" class="text-sm font-semibold text-(--color-ink)">{{ __('system_admin::security.ways_'.$row['key']) }}</p>
                        <p id="way-{{ $row['key'] }}-note" class="mt-0.5 text-xs text-(--color-ink-muted)">{{ $row['note'] }}</p>
                    </div>

                    @if ($row['kind'] === 'link')
                        <a href="{{ $row['href'] }}" aria-describedby="way-{{ $row['key'] }}-title"
                           class="shrink-0 text-sm font-semibold text-(--color-link) underline-offset-2 hover:underline">{{ $row['link'] }}</a>
                    @else
                        <span class="flex shrink-0 items-center gap-2">
                            @if ($row['kind'] === 'soon')
                                <span class="rounded-full bg-(--color-surface-sunken) px-2 py-0.5 text-2xs font-semibold text-(--color-ink-muted)">{{ __('system_admin::security.ways_soon') }}</span>
                            @elseif ($row['kind'] === 'fixed')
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
</x-layouts.app>
