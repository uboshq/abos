{{-- ⭐ বিউটি — শাখার ট্যাবলেটে নিজে চেক-ইন, লগইন ছাড়া ([[KioskController]]); উত্তরের পরে নিজে থেকেই শুরুর পাতায় ফেরে --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @if ($result && ! $result['consent_url'])
        <meta http-equiv="refresh" content="15;url={{ $home }}">
    @endif
    <title>{{ __('beauty::foh.kiosk.title') }}</title>
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)" data-beauty-kiosk>
    @php
        // one heading for the page, whichever step it is on
        $heading = $result
            ? ($result['kind'] === 'ticket' ? __('beauty::foh.kiosk.ticket_title') : ($result['kind'] === 'arrived' ? __('beauty::foh.kiosk.arrived_title') : __('beauty::foh.kiosk.already_title')))
            : ($step && $step['rows'] !== [] ? __('beauty::foh.kiosk.pick_title') : __('beauty::foh.kiosk.title'));
    @endphp
    <main class="mx-auto max-w-lg p-6">
        <h1 data-page-title @class(['mb-3 font-semibold', 'text-center text-xl' => $result, 'text-xl' => ! $result && $step && $step['rows'] !== [], 'text-2xl' => ! $result && ! ($step && $step['rows'] !== [])])>{{ $heading }}</h1>
        @if ($result)
            <section data-kiosk-result="{{ $result['kind'] }}" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-center" role="status">
                @if ($result['kind'] === 'ticket')
                    <p class="text-5xl font-semibold tabular-nums" data-kiosk-token>{{ $result['token'] }}</p>
                    <p class="text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.ticket_note') }}</p>
                @else
                    @if ($result['at']) <p class="text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.your_time', ['at' => $result['at']]) }}</p> @endif
                @endif
                @if ($result['consent_url'])
                    <p>{{ __('beauty::foh.kiosk.consent_note') }}</p>
                    <div class="mx-auto w-56" data-kiosk-consent>{!! \App\Core\Support\QrCode::svg($result['consent_url'], scale: 6, quiet: 2, title: __('beauty::foh.kiosk.consent_open')) !!}</div>
                @endif
                <div><x-ui.button :href="$home">{{ __('beauty::foh.kiosk.next_guest') }}</x-ui.button></div>
            </section>
        @elseif ($step && $step['rows'] !== [])
            {{-- ⓘ ধাপ 2: ঢাকা নাম আর সময় — "হ্যাঁ, আমি" চাপলে তবেই "এসেছেন"; বুকিংয়ের id সেশনে, এখানে কেবল সারির ক্রম --}}
            <section data-kiosk-pick class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6">
                <p class="text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.pick_note') }}</p>
                <x-ui.errors />
                @foreach ($step['rows'] as $i => $row)
                    <form method="POST" action="{{ $pickAction }}" class="flex items-center justify-between gap-3 border-t border-(--color-border) pt-3" data-kiosk-pick-row>
                        @csrf
                        <input type="hidden" name="pick" value="{{ $i }}">
                        <span class="text-lg font-semibold tabular-nums">{{ $row['who'] }} · {{ $row['at'] }}</span>
                        <x-ui.button type="submit" tone="primary">{{ __('beauty::foh.kiosk.yes_me') }}</x-ui.button>
                    </form>
                @endforeach
                <div><x-ui.button :href="$home.'?new=1'" data-kiosk-start-over>{{ __('beauty::foh.kiosk.start_over') }}</x-ui.button></div>
            </section>
        @else
            <p class="mb-4 text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.hint') }}</p>
            <x-ui.errors />
            @if ($step)
                {{-- ⓘ না মিললে কেবল "পাওয়া যায়নি" — কয়টা বা কার, কিছু নয় --}}
                <section data-kiosk-none class="mb-4 space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" role="status">
                    <h2 class="text-lg font-semibold">{{ __('beauty::foh.kiosk.not_found') }}</h2>
                    <p class="text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.not_found_note') }}</p>
                    <form method="POST" action="{{ $walkInAction }}" data-kiosk-walk-in class="space-y-3">
                        @csrf
                        <x-ui.field name="name" :label="__('beauty::foh.kiosk.name')" :hint="__('beauty::foh.kiosk.name_hint')" autocomplete="off" />
                        <x-ui.field name="services" :label="__('beauty::foh.kiosk.services')" :hint="__('beauty::foh.queue.services_hint')" autocomplete="off" />
                        <x-ui.button type="submit" tone="primary">{{ __('beauty::foh.kiosk.take_token') }}</x-ui.button>
                    </form>
                </section>
            @endif
            <form method="POST" action="{{ $action }}" data-kiosk-form class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <x-ui.field name="phone" :label="__('beauty::foh.kiosk.phone')" inputmode="tel" autocomplete="off" required />
                <x-ui.button type="submit" tone="primary">{{ __('beauty::foh.kiosk.check_in') }}</x-ui.button>
            </form>
        @endif
    </main>
</body>
</html>
