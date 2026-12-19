{{-- ⭐ বিউটি — দোকানের টিভি (নমুনা B0 ট্যাব ২-এর গাঢ় বাক্স; [[QueueScreenController::tv()]]); ⛔ শুধু টোকেন নম্বর, নাম-ফোন কখনো নয়; ২০ সেকেন্ডে নিজে ফেরে --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="20">
    <title>{{ __('beauty::foh.queue.title') }}</title>
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="min-h-screen bg-(--color-brand-700) text-(--color-brand-ink)" data-beauty-queue-tv>
    <h1 class="sr-only">{{ __('beauty::foh.queue.title') }}</h1>
    <main class="grid min-h-screen grid-cols-1 gap-8 p-10 lg:grid-cols-2">
        <section data-queue-calling>
            <h2 class="mb-6 text-3xl font-semibold">{{ __('beauty::foh.queue.tv_calling') }}</h2>
            <ul class="space-y-4">
                @forelse ($calling as $c)
                    <li class="flex items-baseline gap-6"><b class="font-mono text-7xl tabular-nums">{{ $c['token'] }}</b><span class="text-3xl">{{ $c['station'] }}</span></li>
                @empty
                    <li class="text-3xl">—</li>
                @endforelse
            </ul>
        </section>
        <section data-queue-next>
            <h2 class="mb-6 text-3xl font-semibold">{{ __('beauty::foh.queue.tv_next') }}</h2>
            <ul class="grid grid-cols-2 gap-4 text-4xl">
                @forelse ($next as $n)
                    <li class="flex items-baseline justify-between gap-3"><b class="font-mono tabular-nums">{{ $n['token'] }}</b><span class="text-2xl">{{ __('beauty::foh.queue.eta', ['n' => (int) $n['eta']]) }}</span></li>
                @empty
                    <li>—</li>
                @endforelse
            </ul>
            <p class="mt-8 text-2xl">📱 {{ __('beauty::foh.queue.tv_sms') }}</p>
        </section>
    </main>
</body>
</html>
