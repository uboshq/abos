{{-- ⭐ বিউটি — একটা কোটেশন (সারি 52; [[QuoteController::show()]]): কাগজ, গ্রাহক রাজি, কিস্তি ধরে পে-লিংক --}}
@php
    use App\Core\Engines\Quote\QuoteEngine;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::quote.title') }} · {{ $quote->number }}</x-slot:title>
    @if (session('status'))
        <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}
            @if (session('beauty_pay_link')) <span class="break-all text-(--color-ink-muted)" data-pay-link-sent>{{ session('beauty_pay_link') }}</span> @endif
        </p>
    @endif
    <x-ui.errors />

    <div class="mb-3 flex flex-wrap items-center gap-2" data-quote-actions>
        <span class="text-sm" data-quote-state="{{ $quote->state }}">{{ $expired ? __('beauty::quote.expired') : __('beauty::quote.state_is.'.$quote->state) }}</span>
        @if ($quote->state === QuoteEngine::OPEN && ! $expired)
            <form method="POST" action="{{ route('beauty.quote.accept', $quote->public_id) }}" data-quote-accept>
                @csrf
                <x-ui.button type="submit" icon="check">{{ __('beauty::quote.accept') }}</x-ui.button>
            </form>
        @endif
        <x-ui.button :href="route('beauty.quote.paper', $quote->public_id)" tone="secondary" icon="printer" target="_blank" data-quote-print>{{ __('beauty::quote.print') }}</x-ui.button>
        @if ($quote->state !== QuoteEngine::REPLACED && bccomp($paid, '0', 4) === 0)
            <x-ui.button :href="route('beauty.quote.create', $appointment->public_id)" tone="secondary">{{ __('beauty::quote.remake') }}</x-ui.button>
        @endif
        <x-ui.button :href="route('beauty.group.index')" tone="secondary">{{ __('beauty::quote.back') }}</x-ui.button>
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @include('beauty::foh.quote._paper', ['canSend' => $quote->state === QuoteEngine::ACCEPTED])
    </section>
</x-layouts.app>
