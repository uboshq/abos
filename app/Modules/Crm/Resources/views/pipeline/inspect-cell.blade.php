{{-- ⓘ পরিদর্শনের এক ডিলের ঘর — দাম কত থেকে কত, বন্ধের তারিখ সরা, ধাপের পথ --}}
@if ($part === 'value')
    @if ($d['value'] !== null && $fieldGuard->seesValue())
        {{ \App\Core\Support\Money::format($d['value'][0] ?? '0') }} → {{ \App\Core\Support\Money::format($d['value'][1] ?? '0') }}
        <x-ui.badge :tone="bccomp($d['value_change'], '0', 2) < 0 ? 'danger' : 'success'">{{ \App\Core\Support\Money::format($d['value_change']) }}</x-ui.badge>
    @endif
@elseif ($part === 'close')
    @if ($d['close'] !== null)
        {{ $d['close'][0] ?? '—' }} → {{ $d['close'][1] ?? '—' }}
        @if ($d['close_way'])
            <x-ui.badge :tone="$d['close_way'] === 'pushed' ? 'pending' : 'info'">{{ __('crm::pipeline.' . $d['close_way']) }}</x-ui.badge>
        @endif
    @endif
@else
    @foreach ($d['path'] as [$fromStage, $toStage, $won, $lost])
        <span class="block">{{ $fromStage ?? __('crm::pipeline.new') }} → {{ $toStage ?? '—' }}@if ($won) <x-ui.badge tone="success">{{ __('crm::pipeline.won') }}</x-ui.badge>@elseif ($lost) <x-ui.badge tone="danger">{{ __('crm::pipeline.lost') }}</x-ui.badge>@endif</span>
    @endforeach
@endif
