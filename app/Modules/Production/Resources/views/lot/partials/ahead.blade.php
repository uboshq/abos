{{-- ⭐ সামনের গাছের এক গিঁট — লট কোন আদেশে ঢুকল (আর সেই আদেশের তৈরি লটের গাছ এক ধাপ ভেতরে), আর মজুদ থেকে কোথায় বেরোল --}}
@php($q = fn ($v) => rtrim(rtrim((string) $v, '0'), '.'))
<div class="text-sm" data-lot-node="{{ $node['batch']->batch_no }}">
    <p class="font-semibold">{{ $node['batch']->product?->name() }} · {{ $node['batch']->batch_no }}</p>
    @foreach ($node['used_in'] as $used)
        <div class="mt-1 border-l-2 border-(--color-border) ps-3">
            <p class="text-(--color-ink-muted)">
                {{ __('production::report.lot_in_order') }}
                <a href="{{ route('production.order.show', $used['order']) }}" class="underline" data-lot-order>{{ $used['order']->document_no }}</a>
                · <span class="num">{{ $q($used['qty']) }}</span>
            </p>
            <ul class="mt-1 space-y-2">
                @foreach ($used['outputs'] as $output)
                    <li>
                        @if ($output['tree'])
                            @include('production::lot.partials.ahead', ['node' => $output['tree']])
                        @else
                            <p>{{ $output['lot']->product?->name() }} · {{ $output['lot']->batch?->batch_no }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
    @foreach ($node['went_out'] as $out)
        <p class="mt-1 border-l-2 border-(--color-border) ps-3 text-(--color-ink-muted)" data-lot-out="{{ $out['document_no'] }}">
            {{ __('production::report.lot_out') }} · {{ $out['document_no'] ?: \Illuminate\Support\Str::headline($out['source_type']) }}
            · {{ \App\Core\Support\DateFormat::format($out['date']) }} · <span class="num">{{ $q($out['qty']) }}</span>
        </p>
    @endforeach
    @if ($node['used_in'] === [] && $node['went_out'] === [])
        <p class="text-2xs text-(--color-ink-muted)" data-lot-unused>{{ __('production::report.lot_never_used') }}</p>
    @endif
</div>
