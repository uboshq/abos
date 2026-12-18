{{-- ⭐ CRM পঞ্চম ফাঁক ৩৩ — দোকানের CRM ([[OutletController]], [[OutletBoard]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::outlet.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::outlet.title')" :subtitle="__('crm::outlet.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif

    @if (! $on)
        <x-ui.empty-state :message="__('crm::outlet.sales_off')" />
    @else
        <section data-boxed data-outlet-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::outlet.views.quiet', ['n' => $knobs['crm.outlet.quiet_days']]) }}</p><p class="font-semibold tabular-nums">{{ $totals['quiet'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::outlet.views.dues') }}</p><p class="font-semibold tabular-nums">{{ $totals['dues'] }} · {{ \App\Core\Support\Money::format($totals['dues_amount']) }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::outlet.views.gaps') }}</p><p class="font-semibold tabular-nums">{{ $totals['gaps'] }}</p></div>
        </section>

        <nav class="mb-4 flex flex-wrap gap-4 text-sm" aria-label="{{ __('crm::outlet.title') }}">
            @foreach (\App\Modules\Crm\Http\Controllers\OutletController::VIEWS as $v)
                <a href="{{ route('crm.outlet.index', ['view' => $v]) }}" @class(['underline', 'font-semibold' => $v === $view]) @if ($v === $view) aria-current="page" @endif>{{ __('crm::outlet.views.' . $v, ['n' => $knobs['crm.outlet.quiet_days']]) }}</a>
            @endforeach
        </nav>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <x-ui.empty-state :message="__('crm::outlet.none')" />
            @else
                <table class="ui-list w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-left">{{ __('crm::outlet.customer') }}</th>
                            <th scope="col" class="text-left">{{ __('crm::outlet.why') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr data-outlet-row="{{ $view }}">
                                <td>
                                    @if (isset($names[$row['customer_id']]))
                                        <a class="text-(--color-link) underline" href="{{ route('customer.show', $names[$row['customer_id']]) }}">{{ $names[$row['customer_id']]->nameWithPoint() }}</a>
                                    @endif
                                </td>
                                <td>
                                    @if ($view === 'quiet')
                                        <x-ui.badge tone="pending">{{ __('crm::outlet.why_quiet', ['n' => $row['days'], 'date' => $row['last_on']]) }}</x-ui.badge>
                                    @elseif ($view === 'dues')
                                        <x-ui.badge tone="danger">{{ __('crm::outlet.why_dues', ['n' => $row['bills'], 'amount' => \App\Core\Support\Money::format($row['amount'])]) }}</x-ui.badge>
                                    @else
                                        <x-ui.badge tone="info">{{ $categories[$row['category_id']] ?? '' }}</x-ui.badge>
                                        <span class="text-xs">{{ __('crm::outlet.why_gap', ['pct' => $row['pct'], 'area' => $areas[$row['area_id']] ?? '', 'category' => $categories[$row['category_id']] ?? '']) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-ui.pager :rows="$rows" />
            @endif
        </section>
    @endif

    @if ($canManage)
        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('crm::outlet.settings') }}</h2>
            <form method="POST" action="{{ route('crm.outlet.settings') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                @foreach (\App\Modules\Crm\Services\OutletBoard::SETTINGS as $key => $range)
                    <x-ui.field :name="str_replace('.', '_', $key)" type="number" :min="$range[1]" :max="$range[2]" :label="__('crm::outlet.knobs.' . \Illuminate\Support\Str::afterLast($key, '.'))" :value="old(str_replace('.', '_', $key), $knobs[$key])" required />
                @endforeach
                <x-ui.button type="submit">{{ __('crm::outlet.save') }}</x-ui.button>
            </form>
        </section>
    @endif
</x-layouts.app>
