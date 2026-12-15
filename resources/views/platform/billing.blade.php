{{-- ⭐ প্ল্যাটফর্ম › বিল ও আদায় — মাসিক বিলের তালিকা, ছাঁকনি, এই মাসের বিল বানানো (১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.bill.title') }}</x-slot:title>
    @include('platform._nav')

    @can('platform.plans')
        <form id="bill-run" method="POST" action="{{ route('platform.billing.run') }}" hidden>@csrf</form>
    @endcan

    <div class="mb-4 grid gap-3 sm:grid-cols-3" data-platform-bill-kpis data-figures>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.bill.this_month') }}</p><p class="text-2xl font-bold"><x-ui.amount :value="$thisMonth" /></p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.bill.due_total') }}</p><p class="text-2xl font-bold"><x-ui.amount :value="$due" /></p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.bill.overdue_count') }}</p><p @class(['text-2xl font-bold tabular-nums', 'text-(--color-danger)' => $overdueCount > 0])>{{ $overdueCount }}</p></div>
    </div>

    {{-- ⭐ এক-লাইনের বার — খোঁজা · ছাঁকনি · সাজানো · প্রিন্ট · Excel (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
    @php
        $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
        $billColumns = [
            ['key' => 'number', 'label' => __('platform.bill.no'), 'width' => '9rem',
                'render' => fn ($i) => new \Illuminate\Support\HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('platform.billing.show', $i)).'">'.e($i->number).'</a>')],
            ['key' => 'company', 'label' => __('platform.bill.company'),
                'render' => fn ($i) => $i->company ? new \Illuminate\Support\HtmlString('<a class="hover:underline" href="'.e(route('platform.company.show', $i->company)).'">'.e($i->company->name()).'</a>') : '—'],
            ['key' => 'period', 'label' => __('platform.bill.period'), 'width' => '7rem'],
            ['key' => 'due_on', 'label' => __('platform.bill.due_on'), 'width' => '8rem', 'render' => fn ($i) => $i->due_on?->translatedFormat('j M Y')],
            ['key' => 'total', 'label' => __('platform.bill.total'), 'numeric' => true, 'total' => 'money', 'render' => fn ($i) => $money($i->total)],
            ['key' => 'paid', 'label' => __('platform.bill.paid'), 'numeric' => true, 'total' => 'money', 'render' => fn ($i) => $money($i->paid)],
            ['key' => 'due', 'label' => __('platform.bill.due'), 'numeric' => true, 'total' => 'money',
                'raw' => fn ($i) => $i->status === 'void' ? '0' : (string) $i->due(), 'render' => fn ($i) => $money($i->status === 'void' ? '0' : $i->due())],
            ['key' => 'status', 'label' => __('platform.bill.status'), 'width' => '8rem', 'render' => function ($i) {
                $late = $i->overdue();
                $tone = match (true) { $i->status === 'void' => 'draft', $i->status === 'paid' => 'success', $late => 'danger', default => 'pending' };

                return new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$t">{{ $l }}</x-ui.badge>',
                    ['t' => $tone, 'l' => $late ? __('platform.bill.status_overdue') : __('platform.bill.status_'.$i->status)]));
            }],
        ];
    @endphp
    <section data-platform-bills>
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'due_soon', 'amount_high', 'amount_low'])" :facets="$filters" :columns="$billColumns">
                    <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.bill.title') }}</h1></x-slot:start>
                    @can('platform.plans')
                        <x-slot:end><x-ui.button type="submit" form="bill-run" icon="plus" data-platform-bill-run>{{ __('platform.bill.run') }}</x-ui.button></x-slot:end>
                    @endcan
                </x-ui.toolbar>
            </form>
            <x-ui.table :rows="$invoices" :columns="$billColumns" :empty="__('platform.bill.none')"
                        :row-menu="fn ($i) => view('platform._row-post', ['items' => [
                            [__('platform.row.open'), route('platform.billing.show', $i), 'eye', 'get'],
                            [__('platform.row.print'), route('platform.billing.print', $i), 'download', 'get'],
                            in_array($i->status, ['open', 'partly'], true) ? [__('platform.row.take_pay'), route('platform.billing.show', $i).'#pay', 'wallet', 'get'] : null,
                            in_array($i->status, ['open', 'partly'], true) ? [__('platform.row.notify'), route('platform.billing.notify', $i), 'megaphone'] : null,
                        ]])" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$invoices" /></div>
        <x-ui.list-totals :rows="$invoices" :columns="$billColumns" />
    </section>
    @include('platform._audit', ['actions' => ['invoice', 'payment', 'invoice_void', 'dunning']])
</x-layouts.app>
