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
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)" data-beauty-kiosk>
    <main class="mx-auto max-w-lg p-6">
        @if ($result)
            <section data-kiosk-result="{{ $result['kind'] }}" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-center" role="status">
                @if ($result['kind'] === 'ticket')
                    <h1 class="text-xl font-semibold">{{ __('beauty::foh.kiosk.ticket_title') }}</h1>
                    <p class="text-5xl font-semibold tabular-nums" data-kiosk-token>{{ $result['token'] }}</p>
                    <p class="text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.ticket_note') }}</p>
                @else
                    <h1 class="text-xl font-semibold">{{ $result['kind'] === 'arrived' ? __('beauty::foh.kiosk.arrived_title') : __('beauty::foh.kiosk.already_title') }}</h1>
                    @if ($result['at']) <p class="text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.your_time', ['at' => $result['at']]) }}</p> @endif
                @endif
                @if ($result['consent_url'])
                    <p>{{ __('beauty::foh.kiosk.consent_note') }}</p>
                    <div class="mx-auto w-56" data-kiosk-consent>{!! \App\Core\Support\QrCode::svg($result['consent_url'], scale: 6, quiet: 2, title: __('beauty::foh.kiosk.consent_open')) !!}</div>
                @endif
                <div><x-ui.button :href="$home">{{ __('beauty::foh.kiosk.next_guest') }}</x-ui.button></div>
            </section>
        @else
            <h1 class="mb-1 text-2xl font-semibold">{{ __('beauty::foh.kiosk.title') }}</h1>
            <p class="mb-4 text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.hint') }}</p>
            <x-ui.errors />
            <form method="POST" action="{{ $action }}" data-kiosk-form class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <x-ui.field name="phone" :label="__('beauty::foh.kiosk.phone')" inputmode="tel" autocomplete="off" required />
                <x-ui.field name="name" :label="__('beauty::foh.kiosk.name')" :hint="__('beauty::foh.kiosk.name_hint')" autocomplete="off" />
                <x-ui.field name="services" :label="__('beauty::foh.kiosk.services')" :hint="__('beauty::foh.queue.services_hint')" autocomplete="off" />
                <x-ui.button type="submit" tone="primary">{{ __('beauty::foh.kiosk.check_in') }}</x-ui.button>
            </form>
        @endif
    </main>
</body>
</html>
