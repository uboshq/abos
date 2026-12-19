{{--
    বিক্রির পূর্বাভাস — এক মাস, জন প্রতি। কেবল-দেখার মানুষ নিজের সারি; manage চাবিতে সবার, বদল, তালা।
    নিয়ম [[Forecasts]]-এ; এখানে কেবল চেহারা।
--}}
@php
    $ym = $month->format('Y-m');
    $kinds = ['commit' => __('crm::forecast.kinds.commit'), 'best_case' => __('crm::forecast.kinds.best_case')];
    $cols = ['won', 'commit', 'best_case', 'pipeline', 'weighted'];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::forecast.forecast') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::forecast.forecast') . ' · ' . $month->format('M Y')" :subtitle="__('crm::forecast.forecast_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <form method="GET" action="{{ route('crm.forecast.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.month name="month" :value="$ym" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::forecast.show') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('crm.forecast.products', ['month' => $ym])">{{ __('crm::forecast.by_product') }}</x-ui.button>
        @if ($canManage)
            <x-ui.button tone="secondary" :href="route('crm.forecast.categories')">{{ __('crm::forecast.categories') }}</x-ui.button>
        @endif
    </form>

    @if ($locked)
        <p class="mb-4 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm" data-forecast-locked>
            {{ __('crm::forecast.locked') }}
        </p>
    @endif

    @php
        $money = fn ($v) => $v === null || bccomp((string) $v, '0', 2) === 0 ? '-' : \App\Core\Support\Money::format($v);
        $columns = array_merge(
            [['key' => 'name', 'label' => __('crm::forecast.person'), 'render' => fn ($r) => $r['name']]],
            array_map(fn ($col) => ['key' => 'f_'.$col, 'label' => __('crm::forecast.col.'.$col), 'numeric' => true, 'render' => fn ($r) => $money($r['figures'][$col]),
                'total' => 'money', 'raw' => fn ($r) => $r['figures'][$col]], $cols),
            [
                ['key' => 'own', 'label' => __('crm::forecast.own_call'), 'numeric' => true, 'render' => fn ($r) => $r['own'] ? $money($r['own']->amount) : '-',
                 'total' => 'money', 'raw' => fn ($r) => $r['own']?->amount],
                ['key' => 'adjusted', 'label' => __('crm::forecast.adjusted'), 'numeric' => true,
                 'render' => fn ($r) => $r['adjusted'] ? new \Illuminate\Support\HtmlString('<span title="'.e((string) $r['adjusted']->reason).'">'.e($money($r['adjusted']->amount)).'</span>') : '-',
                 'total' => 'money', 'raw' => fn ($r) => $r['adjusted']?->amount],
                ['key' => 'final', 'label' => __('crm::forecast.final'), 'numeric' => true,
                 'render' => fn ($r) => $r['final'] ? new \Illuminate\Support\HtmlString('<b>'.e($money($r['final']->final_amount)).'</b>') : '-',
                 'total' => 'money', 'raw' => fn ($r) => $r['final']?->final_amount],
            ],
            // ⓘ লক্ষ্য আর অর্জন Sales থেকে (SalesQuotas) — Sales বন্ধ থাকলে কলামগুলো নেই
            $hasQuotas ? [
                ['key' => 'quota', 'label' => __('crm::forecast.quota'), 'numeric' => true,
                 'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span data-quota>'.e($r['quota'] !== null ? \App\Core\Support\Money::format($r['quota']) : '-').'</span>'),
                 'total' => 'money', 'raw' => fn ($r) => $r['quota']],
                ['key' => 'achieved', 'label' => __('crm::forecast.achieved'), 'numeric' => true,
                 'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span data-achieved>'.e($money($r['achieved'])).'</span>'),
                 'total' => 'money', 'raw' => fn ($r) => $r['achieved']],
                ['key' => 'reach', 'label' => __('crm::forecast.reach'), 'numeric' => true,
                 'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span data-reach>'.e($r['reach_pct'] !== null ? $r['reach_pct'].'%' : '-').'</span>')],
            ] : [],
        );
        // ⓘ দলের সর্বমোট — পুরো মাসের সব সারি এই পাতায় (পাতা ভাগ নেই), তাই সারির যোগই গোটা তালিকার; হার (%) যোগ হয় না
        $teamGrand = collect($columns)->filter(fn ($c) => isset($c['raw']))
            ->mapWithKeys(fn ($c) => [$c['key'] => collect($rows)->reduce(fn ($s, $r) => bcadd($s, (string) (($c['raw'])($r) ?? '0'), 2), '0')])->all();
    @endphp
    {{-- ⓘ মাসের পূর্বাভাস, জন প্রতি — হিসাবের রিপোর্ট (Forecasts থেকে গোনা), সারি মানুষ, রেকর্ড নয়; ডাক দেওয়া নিচের ফর্মে --}}
    <section data-boxed class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" action="{{ route('crm.forecast.index') }}">
            <input type="hidden" name="month" value="{{ $ym }}">
            <x-ui.toolbar :title="__('crm::forecast.forecast')" :columns="$columns" :search="false" :filter="false" :share="false" />
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :grand="$teamGrand" :grand-label="__('crm::forecast.team_total')"
                    :row-attributes="fn ($r) => ['data-forecast-row' => $r['user_id']]" :empty="__('crm::forecast.none')" />
    </section>

    @unless ($locked)
        <div class="grid gap-4 lg:grid-cols-2">
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('crm::forecast.my_call') }}</h2>
                <form method="POST" action="{{ route('crm.forecast.call') }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="month" value="{{ $ym }}">
                    <x-ui.field name="amount" inputmode="decimal" :label="__('crm::forecast.amount')" required :value="old('amount')" />
                    <x-ui.select name="category" :label="__('crm::forecast.kind')" :options="$kinds" :selected="old('category', 'commit')" />
                    <x-ui.button type="submit" tone="primary">{{ __('crm::forecast.give_call') }}</x-ui.button>
                </form>
            </section>

            @if ($canManage)
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-3 font-semibold">{{ __('crm::forecast.adjust') }}</h2>
                    <form method="POST" action="{{ route('crm.forecast.call') }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="month" value="{{ $ym }}">
                        <x-ui.select name="subject_user_id" :label="__('crm::forecast.person')" :options="$team" required
                                     :placeholder="__('core.form.choose')" :selected="old('subject_user_id')" />
                        <x-ui.field name="amount" inputmode="decimal" :label="__('crm::forecast.amount')" required :value="old('amount')" />
                        <x-ui.select name="category" :label="__('crm::forecast.kind')" :options="$kinds" :selected="old('category', 'commit')" />
                        <x-ui.field name="reason" :label="__('crm::forecast.reason')" :hint="__('crm::forecast.adjust_hint')" :value="old('reason')" />
                        <x-ui.button type="submit" tone="secondary">{{ __('crm::forecast.give_call') }}</x-ui.button>
                    </form>

                    <form method="POST" action="{{ route('crm.forecast.lock') }}" class="mt-4 space-y-2 border-t border-(--color-border) pt-4">
                        @csrf
                        <input type="hidden" name="month" value="{{ $ym }}">
                        <p class="text-xs text-(--color-ink-muted)">{{ __('crm::forecast.lock_hint') }}</p>
                        <x-ui.button type="submit" tone="danger">{{ __('crm::forecast.lock') }}</x-ui.button>
                    </form>
                </section>
            @endif
        </div>
    @endunless
</x-layouts.app>
