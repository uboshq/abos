{{-- ⭐ সার্ভিসের ফাঁক ১০৫ — অপেক্ষার ঘরের পর্দা ([[QueueScreenController]]); টিভির জন্য বড় লেখা, মেনু নেই, ৩০ সেকেন্ডে নিজে ফেরে --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="30">
    <title>{{ __('service::field.queue_screen') }}</title>
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)" data-queue-screen>
    <main class="grid min-h-screen grid-cols-1 gap-6 p-8 lg:grid-cols-2">
        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6" data-queue-working>
            <h1 class="mb-4 text-3xl font-semibold">{{ __('service::field.queue_working') }}</h1>
            <ul class="grid grid-cols-2 gap-3 text-2xl">
                @forelse ($working as $r)
                    <li class="rounded-(--radius-field) bg-(--color-surface-app) px-4 py-3"><b class="tabular-nums">{{ $r['no'] }}</b> <span class="text-(--color-ink-muted)">{{ $r['name'] }}</span></li>
                @empty
                    <li class="text-(--color-ink-muted)">—</li>
                @endforelse
            </ul>
        </section>
        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6" data-queue-ready>
            <h1 class="mb-4 text-3xl font-semibold text-(--color-badge-success-ink)">{{ __('service::field.queue_ready') }}</h1>
            <ul class="grid grid-cols-2 gap-3 text-2xl">
                @forelse ($ready as $r)
                    <li class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-4 py-3 text-(--color-badge-success-ink)"><b class="tabular-nums">{{ $r['no'] }}</b> <span>{{ $r['name'] }}</span></li>
                @empty
                    <li class="text-(--color-ink-muted)">—</li>
                @endforelse
            </ul>
        </section>
    </main>
</body>
</html>
