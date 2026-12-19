{{-- ⭐ CRM তৃতীয় ফাঁক ১৫ — ক্রস-সেলের ফাঁকা ঘর ([[CrossSellController]], [[CrossSell]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::crosssell.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::crosssell.title')" :subtitle="__('crm::crosssell.title_note', ['pct' => \App\Modules\Crm\Services\CrossSell::MIN_PCT, 'n' => \App\Modules\Crm\Services\CrossSell::MIN_BUYERS, 'months' => \App\Modules\Crm\Services\CrossSell::MONTHS])" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif

    @if (! $on)
        <x-ui.empty-state :message="__('crm::crosssell.sales_off')" />
    @else
        <section data-boxed data-crosssell-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::crosssell.buyers') }}</p><p class="font-semibold tabular-nums">{{ $totals['customers'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::crosssell.with_ideas') }}</p><p class="font-semibold tabular-nums">{{ $totals['with_ideas'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::crosssell.ideas') }}</p><p class="font-semibold tabular-nums">{{ $totals['ideas'] }}</p></div>
        </section>

        <form method="GET" action="{{ route('crm.crosssell.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
            <x-ui.select name="category" :label="__('crm::crosssell.category')"
                :options="['' => __('crm::crosssell.every_category')] + collect($categories)->map(fn ($c) => $c['name'] . ' (' . $c['buyers'] . ')')->all()"
                :selected="$category" />
            <x-ui.button type="submit" tone="secondary">{{ __('crm::crosssell.show') }}</x-ui.button>
        </form>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <x-ui.empty-state :message="__('crm::crosssell.none')" />
            @else
                <table class="ui-list w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-left">{{ __('crm::crosssell.customer') }}</th>
                            <th scope="col" class="text-right">{{ __('crm::crosssell.bought') }}</th>
                            <th scope="col" class="text-left">{{ __('crm::crosssell.offer') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr data-crosssell="{{ $names->get($row['id'])?->public_id ?? $row['id'] }}">
                                <td>
                                    <a class="text-(--color-link) underline" href="{{ route('customer.show', $row['id']) }}">{{ $names->get($row['id'])?->name() }}</a>
                                    <p class="text-xs text-(--color-ink-muted)">{{ collect(array_keys($row['bought']))->map(fn ($id) => $categories[$id]['name'] ?? '')->join(' · ') }}</p>
                                </td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($row['total']) }}</td>
                                <td>
                                    @foreach ($row['ideas'] as $idea)
                                        <div class="mb-1 flex flex-wrap items-center gap-2">
                                            <x-ui.badge tone="info">{{ $categories[$idea['category_id']]['name'] }}</x-ui.badge>
                                            <span class="text-xs">{{ __('crm::crosssell.because', ['pct' => $idea['pct'], 'have' => $categories[$idea['because']]['name'], 'gap' => $categories[$idea['category_id']]['name']]) }}</span>
                                            @if ($canTask)
                                                <form method="POST" action="{{ route('crm.crosssell.task') }}">
                                                    @csrf
                                                    <input type="hidden" name="customer_id" value="{{ $row['id'] }}">
                                                    <input type="hidden" name="category_id" value="{{ $idea['category_id'] }}">
                                                    <x-ui.button type="submit" tone="secondary">{{ __('crm::crosssell.make_task') }}</x-ui.button>
                                                </form>
                                            @endif
                                        </div>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-ui.pager :rows="$rows" />
            @endif
        </section>
    @endif
</x-layouts.app>
