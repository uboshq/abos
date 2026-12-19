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

        @php
            $columns = [
                ['key' => 'customer', 'label' => __('crm::outlet.customer'),
                 'render' => fn ($row) => isset($names[$row['customer_id']])
                    ? new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('customer.show', $names[$row['customer_id']])).'">'.e($names[$row['customer_id']]->nameWithPoint()).'</a>')
                    : '—'],
                ['key' => 'why', 'label' => __('crm::outlet.why'), 'wrap' => true,
                 'render' => fn ($row) => view('crm::outlet.why', ['row' => $row, 'view' => $view, 'categories' => $categories, 'areas' => $areas])],
            ];
            // ⓘ বাকির দৃশ্যে টাকার কলাম, সর্বমোট সব পাতার বাকির (OutletBoard); অন্য দুই দৃশ্যে টাকা নেই
            if ($view === 'dues') {
                $columns[] = ['key' => 'amount', 'label' => __('crm::outlet.views.dues'), 'numeric' => true, 'width' => '9rem',
                    'render' => fn ($row) => \App\Core\Support\Money::format($row['amount']), 'total' => 'money', 'raw' => fn ($row) => $row['amount']];
            }
        @endphp
        {{-- ⭐ ABOS-এর তালিকার ছাঁচ — প্যানেলে দৃশ্য (চুপচাপ, বাকি, ফাঁক), বার (কলাম), ⋮ থেকে গ্রাহক খোলা, পাতা, সর্বমোট (ba3) --}}
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$filters" :title="__('crm::outlet.views.' . $view, ['n' => $knobs['crm.outlet.quiet_days']])" :columns="$columns" :share="false" :print="false" :search="false" />
            </form>
            <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($row) => ['data-outlet-row' => $view]"
                        :grand="$view === 'dues' ? ['amount' => $totals['dues_amount']] : []"
                        :view-url="fn ($row) => isset($names[$row['customer_id']]) ? route('customer.show', $names[$row['customer_id']]) : null" :empty="__('crm::outlet.none')" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
        <x-ui.list-totals :rows="$rows" />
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
