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
                <table class="min-w-full border-collapse text-sm">
                    <caption class="sr-only">{{ __('production::menu.cost_whatif') }}</caption>
                    <thead class="text-2xs uppercase text-(--color-ink-muted)">
                        <tr>
                            <th scope="col" class="px-2 py-1 text-start">{{ __('production::field.bom') }}</th>
                            <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.unit_cost_now') }}</th>
                            <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.unit_cost_new') }}</th>
                            <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.unit_cost_diff') }}</th>
                            <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.planned_orders') }}</th>
                            <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.planned_impact') }}</th>
                            <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.frozen_orders') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr class="border-t border-(--color-border)" data-whatif-row="{{ $r['bom']->code }}" data-whatif-diff="{{ bcadd((string) $r['diff'], '0', 2) }}">
                                <td class="px-2 py-1">
                                    <a class="text-(--color-link)" href="{{ route('production.cost.bom', $r['bom']) }}">{{ $r['bom']->code }} v{{ $r['bom']->version }}</a>
                                    <span class="text-(--color-ink-muted)">· {{ $r['bom']->product?->name() }}</span>
                                </td>
                                <td class="num px-2 py-1 text-end">{{ $money($r['old']) }}</td>
                                <td class="num px-2 py-1 text-end">{{ $money($r['new']) }}</td>
                                <td @class(['num px-2 py-1 text-end', 'text-(--color-danger)' => bccomp((string) $r['diff'], '0', 4) > 0])>
                                    {{ bccomp((string) $r['diff'], '0', 4) > 0 ? '+' : '' }}{{ $money($r['diff']) }}
                                    @if ($r['percent'] !== null)<span class="text-(--color-ink-muted)">({{ $r['percent'] }}%)</span>@endif
                                </td>
                                <td class="num px-2 py-1 text-end">{{ $r['planned_orders'] }} · {{ $qty($r['planned_qty']) }}</td>
                                <td class="num px-2 py-1 text-end" data-whatif-impact="{{ bcadd((string) $r['planned_impact'], '0', 2) }}">{{ $money($r['planned_impact']) }}</td>
                                <td class="num px-2 py-1 text-end">{{ $r['frozen_orders'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-(--color-border) font-semibold">
                            <td class="px-2 py-1" colspan="5">{{ __('production::field.planned_impact_total') }}</td>
                            <td class="num px-2 py-1 text-end" data-whatif-total="{{ $total }}">{{ $money($total) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('production::message.whatif_frozen_note') }}</p>
            @endif
        </section>
    @endif
</x-layouts.app>
