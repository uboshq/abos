{{-- ⭐ CRM পঞ্চম ফাঁক ৩৪ — কোহর্ট রিপোর্ট ([[CohortController]], [[Cohort]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::cohort.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::cohort.title')" :subtitle="__('crm::cohort.title_note')" />
    </x-slot:header>

    <nav class="mb-4 flex flex-wrap gap-4 text-sm" aria-label="{{ __('crm::cohort.span') }}">
        @foreach (\App\Modules\Crm\Services\Cohort::SPANS as $s)
            <a href="{{ route('crm.cohort.index', ['months' => $s]) }}" @class(['underline', 'font-semibold' => $s === $span]) @if ($s === $span) aria-current="page" @endif>{{ __('crm::cohort.months', ['n' => $s]) }}</a>
        @endforeach
    </nav>

    @if (! $report['on'])
        <x-ui.empty-state :message="__('crm::cohort.sales_off')" />
    @else
        <section data-boxed data-cohort-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::cohort.new_customers') }}</p><p class="font-semibold tabular-nums">{{ $report['totals']['customers'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::cohort.came_back') }}</p><p class="font-semibold tabular-nums">{{ $report['totals']['came_back'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::cohort.came_back_pct') }}</p><p class="font-semibold tabular-nums">{{ $report['totals']['pct'] }}%</p></div>
        </section>

        @php
            // ⓘ ছক — প্রথম বিলের মাস, দলের মাপ, তারপর +k মাসে কতজন আবার কিনলেন (শতাংশ; ঘরের উপর রাখলে সংখ্যা)
            $columns = [
                ['key' => 'month', 'label' => __('crm::cohort.first_month'), 'render' => fn ($row) => $row['month']],
                ['key' => 'size', 'label' => __('crm::cohort.size'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($row) => (string) $row['size']],
            ];
            for ($k = 1; $k < $span; $k++) {
                $columns[] = ['key' => 'after_'.$k, 'label' => __('crm::cohort.after', ['n' => $k]), 'numeric' => true,
                    'render' => fn ($row) => ($row['cells'][$k] ?? null) !== null && $row['size'] > 0
                        ? new \Illuminate\Support\HtmlString('<span title="'.e((string) $row['cells'][$k]['n']).'">'.e((string) $row['cells'][$k]['pct']).'%</span>') : ''];
            }
        @endphp
        {{-- ⭐ ABOS-এর তালিকার ছাঁচ — প্যানেলে কত মাস, বার (কলাম), ⋮ থেকে দলের গ্রাহকের তালিকা (ba3, 20 Dec 2026) --}}
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$filters" :title="__('crm::cohort.months', ['n' => $span])" :columns="$columns" :share="false" :print="false" :search="false" />
            </form>
            @if ($report['totals']['customers'] === 0)
                <x-ui.empty-state :message="__('crm::cohort.none')" />
            @else
                <x-ui.table :rows="$report['rows']" :columns="$columns" :row-attributes="fn ($row) => ['data-cohort-row' => $row['month']]"
                            :view-url="fn ($row) => $row['size'] > 0 ? route('crm.cohort.month', ['month' => $row['month'], 'months' => $span]) : null" />
            @endif
        </div>
        </x-ui.filter-layout>
    @endif
</x-layouts.app>
