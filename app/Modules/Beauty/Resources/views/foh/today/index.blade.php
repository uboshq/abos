{{-- ⭐ বিউটি — রিসেপশনের আজকের দিন ([[FrontDeskController]]); অবস্থা কেবল BookingFlow দিয়ে --}}
@php
    $canCheckout = (bool) auth()->user()?->can('beauty.checkout');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::foh.today.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::foh.today.title').' · '.$day->format('d/m/Y')" :subtitle="__('beauty::foh.today.hint')"
        :more="[['label' => __('beauty::foh.today.print'), 'url' => route('beauty.today.print', ['day' => $day->toDateString()])]]" />

    @include('beauty::foh._settle-stuck')
    @error('state') <p role="alert" class="mb-3 text-sm text-(--color-danger)" data-today-error>{{ $message }}</p> @enderror
    @error('reason') <p role="alert" class="mb-3 text-sm text-(--color-danger)">{{ $message }}</p> @enderror
    @if ($shortages->isNotEmpty())
        @php
            $shortNames = \App\Modules\Inventory\Models\Product::query()->whereIn('id', $shortages->pluck('product_id'))->get(['id', 'code', 'name_en'])->keyBy('id');
        @endphp
        <section data-boxed data-backbar-short class="mb-3 rounded-(--radius-card) border border-(--color-danger) bg-(--color-surface-card) p-3 text-sm" role="alert">
            <b>{{ __('beauty::foh.backbar.short_title') }}</b>
            <ul class="mt-1">
                @foreach ($shortages as $s)
                    <li>{{ $shortNames->get($s->product_id)?->code }} · {{ $shortNames->get($s->product_id)?->name_en }} — {{ rtrim(rtrim((string) $s->qty, '0'), '.') }} · {{ $s->note }}</li>
                @endforeach
            </ul>
        </section>
    @endif
    @error('amount') <p role="alert" class="mb-3 text-sm text-(--color-danger)" data-pay-link-error>{{ $message }}</p> @enderror
    @include('beauty::foh._receipt-link')
    @if (session('beauty_pay_link'))
        <p class="mb-3 text-sm text-(--color-success)" role="status" data-pay-link-sent>{{ session('status') }} <span class="break-all text-(--color-ink-muted)">{{ session('beauty_pay_link') }}</span></p>
    @endif

    <section data-boxed data-today-bookings class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.today.bookings') }} <x-ui.badge>{{ $bookings->count() }}</x-ui.badge></h2>
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($bookings as $b)
                @php $a = $b['model']; @endphp
                <li class="grid gap-2 py-2 md:grid-cols-[6rem_1fr_auto]" data-today-booking="{{ $a->id }}">
                    <span class="font-mono tabular-nums">{{ $b['at']->format('H:i') }}–{{ $b['until']->format('H:i') }}</span>
                    <span>
                        <b>{{ $b['customer']?->name() ?? '—' }}</b>
                        @include('beauty::customer._flags', ['flags' => $b['flags'] ?? null])
                        <span class="block text-xs text-(--color-ink-muted)">
                            {{ collect($b['lines'])->map(fn ($l) => $l['service'].' · '.($l['pro'] ?? __('beauty::foh.today.any_pro')))->implode(' + ') }}
                        </span>
                    </span>
                    {{-- ⓘ সারিতে কেবল অবস্থা + মূল একটা বোতাম + ⋮ (ডেমো অডিট, CO ২০ ডিসেম্বর ২০২৬); বাকি কাজ মেনুতে, লেখার ঘর লাগলে পাশের ড্রয়ারে --}}
                    @php
                        // ⛔ বিল কাউন্টারে গেছে কিন্তু টাকা এখনো নেওয়া হয়নি (খসড়া) — "শেষ · রসিদ ছাপুন" নয়, "কাউন্টারে · টাকা বাকি"
                        //   (গভীর অডিট, ২১ ডিসেম্বর ২০২৬: পার্লারে নিজে চালিয়ে দেখা)
                        $unpaid = $a->state === 'completed' && $a->sales_invoice_id
                            && ! in_array(\App\Modules\Sales\Models\SalesInvoice::query()->whereKey($a->sales_invoice_id)->value('status'), \App\Core\Support\DocumentStatus::POSTED, true);
                        $primary = match (true) {
                            $a->state === 'confirmed' => 'arrive',
                            $a->state === 'arrived' => 'start',
                            ($a->state === 'in_service' || ($a->state === 'completed' && ! $a->sales_invoice_id)) && $canCheckout => 'bill',
                            $a->state === 'completed' && $a->sales_invoice_id && ! $unpaid && $canCheckout => 'receipt',
                            default => null,
                        };
                    @endphp
                    <span class="flex flex-wrap items-center gap-1">
                        @if ($unpaid)
                            <x-ui.badge tone="pending" data-today-unpaid>{{ __('beauty::foh.today.at_counter_unpaid') }}</x-ui.badge>
                        @else
                            <x-ui.badge :tone="in_array($a->state, ['cancelled', 'no_show'], true) ? 'danger' : ($a->state === 'completed' ? 'success' : 'pending')">{{ __('beauty::foh.today.state_is.'.$a->state) }}</x-ui.badge>
                        @endif
                        {{-- ⭐ সময় পেরিয়ে গেছে, অতিথি আসেননি — ১৫ মিনিট পরে লাল; "আসেননি" ⋮-এ (গভীর অডিট, ২১ ডিসেম্বর ২০২৬) --}}
                        @if ($a->state === 'confirmed' && $b['at']->lt(now()->subMinutes(15)))
                            <x-ui.badge tone="danger" data-today-late>{{ __('beauty::foh.today.late_badge', ['n' => (int) $b['at']->diffInMinutes(now())]) }}</x-ui.badge>
                        @endif
                        @if (in_array($primary, ['arrive', 'start'], true))
                            <form method="POST" action="{{ route('beauty.today.move', $a->id) }}">
                                @csrf <input type="hidden" name="action" value="{{ $primary }}">
                                <x-ui.button type="submit" tone="primary" data-today-action="{{ $primary }}">{{ __('beauty::foh.today.'.$primary) }}</x-ui.button>
                            </form>
                        @elseif ($primary === 'bill')
                            <x-ui.button tone="primary" :href="route('beauty.checkout.booking', $a->public_id)" data-today-action="bill">{{ __('beauty::foh.today.bill') }}</x-ui.button>
                        @elseif ($primary === 'receipt')
                            <x-ui.button :href="route('beauty.checkout.receipt', $a->sales_invoice_id)" target="_blank" data-today-action="receipt">{{ __('beauty::foh.receipt.print') }}</x-ui.button>
                        @endif
                        @include('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::today($a, $primary, $canCheckout, $canCheckout && $a->customer_id !== null)])
                    </span>
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::foh.today.empty') }}</li>
            @endforelse
        </ul>
    </section>

    {{-- ⭐ পাশের ড্রয়ার (`:target`) — দেরির খবর, পে-লিংক, কারণসহ বাতিল; সারির ⋮ এখানে আনে, বন্ধ = "#" --}}
    @foreach ($bookings as $b)
        @php $a = $b['model']; $who = $b['customer']?->name() ?? '—'; @endphp
        @if (in_array($a->state, ['arrived', 'in_service'], true))
            <aside id="late-{{ $a->id }}" role="dialog" aria-label="{{ __('beauty::foh.today.late') }} — {{ $who }}" data-today-drawer
                   class="fixed inset-y-0 end-0 z-50 hidden w-full max-w-sm overflow-y-auto border-s border-(--color-border) bg-(--color-surface-card) p-4 shadow-lg target:block">
                <div class="mb-3 flex items-start justify-between gap-2"><p class="font-semibold">{{ $who }} · {{ $b['at']->format('H:i') }}</p><x-ui.button tone="secondary" href="#">{{ __('beauty::calendar.close') }}</x-ui.button></div>
                <form method="POST" action="{{ route('beauty.today.late', $a->id) }}" class="space-y-3" data-today-late="{{ $a->id }}">
                    @csrf
                    <x-ui.select name="minutes" :id="'late-min-'.$a->id" :label="__('beauty::foh.today.late')" :options="collect(\App\Modules\Beauty\Http\Controllers\FrontDeskController::LATE_MINUTES)->mapWithKeys(fn ($m) => [$m => __('beauty::foh.today.late_min', ['n' => $m])])->all()" />
                    <x-ui.button type="submit" tone="primary" data-today-action="late">{{ __('beauty::foh.today.late_send') }}</x-ui.button>
                </form>
            </aside>
        @endif
        @if (in_array($a->state, ['requested', 'confirmed', 'arrived', 'in_service'], true))
            <aside id="pay-{{ $a->id }}" role="dialog" aria-label="{{ __('beauty::foh.pay_link.title') }} — {{ $who }}" data-today-drawer
                   class="fixed inset-y-0 end-0 z-50 hidden w-full max-w-sm overflow-y-auto border-s border-(--color-border) bg-(--color-surface-card) p-4 shadow-lg target:block">
                <div class="mb-3 flex items-start justify-between gap-2"><p class="font-semibold">{{ $who }} · {{ $b['at']->format('H:i') }}</p><x-ui.button tone="secondary" href="#">{{ __('beauty::calendar.close') }}</x-ui.button></div>
                @include('beauty::foh._pay-link', ['appointment' => $a, 'purpose' => in_array($a->state, ['requested', 'confirmed'], true) ? 'deposit' : 'balance'])
            </aside>
        @endif
        @if (in_array($a->state, ['confirmed', 'requested', 'arrived'], true))
            <aside id="cancel-{{ $a->id }}" role="dialog" aria-label="{{ __('beauty::foh.today.cancel_reason') }} — {{ $who }}" data-today-drawer
                   class="fixed inset-y-0 end-0 z-50 hidden w-full max-w-sm overflow-y-auto border-s border-(--color-border) bg-(--color-surface-card) p-4 shadow-lg target:block">
                <div class="mb-3 flex items-start justify-between gap-2"><p class="font-semibold">{{ $who }} · {{ $b['at']->format('H:i') }}</p><x-ui.button tone="secondary" href="#">{{ __('beauty::calendar.close') }}</x-ui.button></div>
                <form method="POST" action="{{ route('beauty.today.move', $a->id) }}" class="space-y-3">
                    @csrf
                    <x-ui.field name="reason" :id="'reason-'.$a->id" :label="__('beauty::foh.today.reason')" />
                    <div class="flex flex-wrap gap-2">
                        @if ($a->state === 'confirmed')
                            <x-ui.button type="submit" tone="secondary" name="action" value="no_show">{{ __('beauty::foh.today.no_show') }}</x-ui.button>
                        @endif
                        <x-ui.button type="submit" tone="danger" name="action" value="cancel">{{ __('beauty::foh.today.cancel') }}</x-ui.button>
                    </div>
                </form>
            </aside>
        @endif
    @endforeach

    <section data-boxed data-today-walkins class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.today.walkins') }} <x-ui.badge>{{ $walkins->count() }}</x-ui.badge></h2>
        <ul class="divide-y divide-(--color-border) text-sm">
            @foreach ($walkins as $t)
                <li class="flex justify-between gap-2 py-2"><span class="font-mono">{{ $t->token() }}</span><span>{{ $t->servicesText() }}</span><span class="text-(--color-ink-muted)">{{ __('beauty::foh.queue.'.($t->state === 'done' ? 'finished' : ($t->state === 'left' ? 'leave' : ($t->state === 'serving' ? 'serving' : 'waiting')))) }}</span></li>
            @endforeach
        </ul>
    </section>
</x-layouts.app>
