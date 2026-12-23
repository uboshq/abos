{{--
    ⭐ দাম বদলালে কী হয় — [[CostController::whatIf()]] / [[CostRollup::whatIf()]]; প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬।
    ⓘ কয়েকটা কাঁচামালের নতুন দর → আজ চালু প্রতিটা BOM-এর একক খরচ আগে/পরে, আর পরিকল্পিত আদেশে মোট ফারাক।
    ⓘ GET ফর্ম — কিছু লেখে না, তাই CSRF লাগে না আর ঠিকানাটা পাঠানো/রাখা যায়।
--}}
@php
    use App\Core\Support\Money;

    $qty = fn ($v) => rtrim(rtrim(bcadd((string) $v, '0', 4), '0'), '.');
    $money = fn ($v) => Money::format(bcadd((string) $v, '0', 2));
    $picked = array_keys($prices);
    $slotRows = array_map(fn (int $i) => $picked[$i] ?? null, range(0, $slots - 1));
    $total = array_reduce($rows, fn (string $s, array $r) => bcadd($s, (string) $r['planned_impact'], 2), '0');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.cost_whatif') }}</x-slot:title>

    <x-ui.page-header :title="__('production::menu.cost_whatif')" :subtitle="__('production::message.whatif_lead')" />

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <form method="GET" action="{{ route('production.cost.whatif') }}" class="space-y-3" data-whatif-form>
            @foreach ($slotRows as $i => $pid)
                <div class="grid gap-3 sm:grid-cols-3 sm:items-end">
                    <label class="block text-sm">
                        <span class="text-2xs text-(--color-ink-muted)">{{ __('production::field.line_product') }}</span>
                        <select name="product[{{ $i }}]" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) px-2 py-1.5">
                            <option value="">—</option>
                            @foreach ($inputs as $p)
                                <option value="{{ $p->id }}" @selected($pid === (int) $p->id)>{{ $p->code }} · {{ $p->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm">
                        <span class="text-2xs text-(--color-ink-muted)">{{ __('production::field.new_rate') }}</span>
                        <input type="number" step="0.0001" min="0" name="price[{{ $i }}]" value="{{ $pid !== null ? $prices[$pid] : '' }}"
                               class="num mt-1 w-full rounded-(--radius-field) border border-(--color-border) px-2 py-1.5">
                    </label>
                    <p class="text-sm text-(--color-ink-muted)">
                        @if ($pid !== null && isset($current[$pid]))
                            {{ __('production::field.now_rate') }}: <span class="num">{{ $money($current[$pid]['rate']) }}</span>
                            ({{ __('production::field.cost_source_'.$current[$pid]['source']) }})
                        @endif
                    </p>
                </div>
            @endforeach
            <x-ui.button type="submit" tone="primary" icon="swap">{{ __('production::action.whatif_run') }}</x-ui.button>
        </form>
    </section>

    @if ($prices !== [])
        <section data-boxed class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-whatif-result>
            @if ($rows === [])
                <p class="text-sm text-(--color-ink-muted)">{{ __('production::message.whatif_none') }}</p>
            @else
                <div role="table" aria-label="{{ __('production::menu.cost_whatif') }}" class="grid text-sm" style="grid-template-columns: minmax(14rem, 2fr) 8rem 8rem 10rem 9rem 9rem 7rem; min-width: 66rem">
                        <div role="row" class="contents">
                            <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.bom') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.per_unit_now') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.per_unit_new') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.per_unit_diff') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.planned_orders') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.planned_impact') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.frozen_orders') }}</div>
                        </div>
                        @foreach ($rows as $r)
                            <div role="row" class="contents" data-whatif-row="{{ $r['bom']->code }}" data-whatif-diff="{{ bcadd((string) $r['diff'], '0', 2) }}">
                                <div role="cell" class="px-2 py-1 border-t border-(--color-border)">
                                    <a class="text-(--color-link)" href="{{ route('production.bom.cost', $r['bom']) }}">{{ $r['bom']->code }} v{{ $r['bom']->version }}</a>
                                    <span class="text-(--color-ink-muted)">· {{ $r['bom']->product?->name() }}</span>
                                </div>
                                <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $money($r['old']) }}</div>
                                <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $money($r['new']) }}</div>
                                <div role="cell" @class(['border-t border-(--color-border)', 'num px-2 py-1 text-end', 'text-(--color-danger)' => bccomp((string) $r['diff'], '0', 4) > 0])>
                                    {{ bccomp((string) $r['diff'], '0', 4) > 0 ? '+' : '' }}{{ $money($r['diff']) }}
                                    @if ($r['percent'] !== null)<span class="text-(--color-ink-muted)">({{ $r['percent'] }}%)</span>@endif
                                </div>
                                <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $r['planned_orders'] }} · {{ $qty($r['planned_qty']) }}</div>
                                <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)" data-whatif-impact="{{ bcadd((string) $r['planned_impact'], '0', 2) }}">{{ $money($r['planned_impact']) }}</div>
                                <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $r['frozen_orders'] }}</div>
                            </div>
                        @endforeach
                        <div role="row" class="contents">
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border) font-semibold" style="grid-column: span 5 / span 5">{{ __('production::field.planned_impact_total') }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border) font-semibold" data-whatif-total="{{ $total }}">{{ $money($total) }}</div>
                            <div role="cell" class="border-t border-(--color-border) font-semibold"></div>
                        </div>
                </div>
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('production::message.whatif_frozen_note') }}</p>
            @endif
        </section>
    @endif
</x-layouts.app>
