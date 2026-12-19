{{-- ⭐ বিউটি — একটা কোটেশন (সারি 52; [[QuoteController::show()]]): কাগজ, গ্রাহক রাজি, কিস্তি ধরে পে-লিংক --}}
@php
    use App\Core\Engines\Quote\QuoteEngine;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::quote.title') }} · {{ $quote->number }}</x-slot:title>
    {{-- ⭐ মাথা আর "⋯" — ছাপা, নতুন করে বানানো, দলের বুকিং, ইতিহাস (Tab2-এর ফর্ম-পাহারা, 19 Dec 2026) --}}
    <x-ui.page-header :more="array_values(array_filter([
        ['label' => __('beauty::quote.print'), 'icon' => 'paper', 'url' => route('beauty.quote.paper', $quote->public_id), 'blank' => true],
        $quote->state !== QuoteEngine::REPLACED && bccomp($paid, '0', 4) === 0 ? ['label' => __('beauty::quote.remake'), 'icon' => 'edit', 'url' => route('beauty.quote.create', $appointment->public_id)] : null,
        ['label' => __('beauty::quote.back'), 'icon' => 'list', 'url' => route('beauty.group.index')],
        ...\App\Core\Support\RowMenu::look(null, (string) $quote->number, 'beauty'),
    ]))" :title="__('beauty::quote.title').' · '.$quote->number" />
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
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @include('beauty::foh.quote._paper', ['canSend' => $quote->state === QuoteEngine::ACCEPTED])
    </section>
</x-layouts.app>
