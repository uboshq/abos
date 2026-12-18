{{-- ⭐ গ্যাপ ১৮ — একসাথে তোলার তালিকা আর প্যাকিং স্লিপ ([[PickListController]]) --}}
@php($query = array_filter(['shop' => $filters['shop'], 'fulfilment' => $filters['fulfilment']]))
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::pick_list.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::pick_list.intro', ['max' => $max]) }}</p>

        <form method="GET" action="{{ route('commerce.order.pick_list') }}" class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <x-ui.select name="shop" :label="__('commerce::pick_list.shop')" :options="['' => __('commerce::pick_list.all')] + $shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()"
                         :selected="$filters['shop'] ?? ''" />
            <x-ui.select name="fulfilment" :label="__('commerce::pick_list.fulfilment')"
                         :options="['' => __('commerce::pick_list.all')] + collect(\App\Modules\Commerce\Support\Fulfilment::cases())->mapWithKeys(fn ($f) => [$f->value => __('commerce::order.fulfilment.'.$f->value)])->all()"
                         :selected="$filters['fulfilment'] ?? ''" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::pick_list.show') }}</x-ui.button>
            @if ($orders->isNotEmpty())
                <a href="{{ route('commerce.order.pick_list.print', $query + ['kind' => 'pick']) }}" target="_blank" rel="noopener" class="underline">{{ __('commerce::pick_list.print_pick') }}</a>
                <a href="{{ route('commerce.order.pick_list.print', $query + ['kind' => 'slips']) }}" target="_blank" rel="noopener" class="underline">{{ __('commerce::pick_list.print_slips') }}</a>
            @endif
        </form>

        <section data-boxed aria-labelledby="pick-h" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="pick-h" class="mb-3 font-semibold">{{ __('commerce::pick_list.count', ['n' => $orders->count()]) }}</h2>
            @if ($picks === [])
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::pick_list.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::pick_list.col.product') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::pick_list.col.qty') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::pick_list.col.orders') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($picks as $p)
                            <tr>
                                <td>{{ $p['code'] }} · {{ $p['name'] }}</td>
                                <td class="text-right tabular-nums">{{ rtrim(rtrim(\App\Core\Support\Money::round($p['qty'], 4), '0'), '.') }}</td>
                                <td class="text-right tabular-nums">{{ $p['orders'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.app>
