{{-- ⭐ পেছনের গাছের এক গিঁট — লট, যে আদেশে বানানো, তার কাঁচামালের লট (প্রতিটার নিজের গাছ এক ধাপ ভেতরে) --}}
@php($q = fn ($v) => rtrim(rtrim((string) $v, '0'), '.'))
<div class="text-sm" data-lot-node="{{ $node['batch']->batch_no }}">
    <p class="font-semibold">{{ $node['batch']->product?->name() }} · {{ $node['batch']->batch_no }}</p>
    @forelse ($node['made_by'] as $made)
        <div class="mt-1 border-l-2 border-(--color-border) ps-3">
            <p class="text-(--color-ink-muted)">
                {{ __('production::report.lot_made_in') }}
                <a href="{{ route('production.order.show', $made['order']) }}" class="underline" data-lot-order>{{ $made['order']->document_no }}</a>
                · <span class="num">{{ $q($made['qty']) }}</span>
            </p>
            <ul class="mt-1 space-y-2">
                @foreach ($made['inputs'] as $input)
                    <li>
                        @if ($input['tree'])
                            @include('production::lot.partials.back', ['node' => $input['tree']])
                        @else
                            <p>{{ $input['lot']->product?->name() }} · {{ $input['lot']->batch?->batch_no }}</p>
                        @endif
                        <p class="text-2xs text-(--color-ink-muted)">{{ __('production::report.lot_in_order') }} · <span class="num">{{ $q($input['lot']->qty) }}</span></p>
                    </li>
                @endforeach
                @foreach ($made['unlotted'] as $plain)
                    <li data-lot-unlotted>
                        <p>{{ $plain['product']?->name() }} · <span class="text-(--color-ink-muted)">{{ __('production::report.lot_no_lot') }}</span></p>
                        <p class="text-2xs text-(--color-ink-muted)">{{ __('production::report.lot_in_order') }} · <span class="num">{{ $q($plain['qty']) }}</span></p>
                    </li>
                @endforeach
            </ul>
        </div>
    @empty
        <p class="text-2xs text-(--color-ink-muted)" data-lot-bought>{{ __('production::report.lot_bought') }}</p>
    @endforelse
</div>
