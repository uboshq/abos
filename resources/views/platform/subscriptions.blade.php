{{-- ⭐ প্ল্যাটফর্ম › সাবস্ক্রিপশন — কে কোন প্ল্যানে, চক্র, দাম, ছাড়, শেষ বিল, বকেয়া, মেয়াদ (১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $fl = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.subs.title') }}</x-slot:title>
    @include('platform._nav')
    <div class="mb-4 flex flex-wrap items-end gap-3">
        <h1 data-page-title class="text-xl font-semibold">{{ __('platform.subs.title') }}</h1>
        <div class="{{ $card }} ms-auto py-2"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.subs.mrr') }}</p><p class="text-xl font-bold"><x-ui.amount :value="$mrr" /></p></div>
    </div>
    {{-- ⭐ এক-লাইনের বার — খোঁজা · ছাঁকনি · সাজানো · প্রিন্ট · Excel (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
    @php
        $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
        $subColumns = [
            ['key' => 'company', 'label' => __('platform.col_company'),
                'render' => fn ($c) => new \Illuminate\Support\HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('platform.company.show', $c)).'">'.e($c->name()).'</a>')],
            ['key' => 'status', 'label' => __('platform.col_status'), 'width' => '8rem',
                'render' => fn ($c) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-platform-status :status="$s" />', ['s' => (string) $c->platform_status]))],
            ['key' => 'plan', 'label' => __('platform.col_plan'), 'render' => fn ($c) => $c->platformPlan?->name() ?? '—'],
            ['key' => 'cycle', 'label' => __('platform.edit.billing_cycle'), 'width' => '7rem', 'render' => fn ($c) => __('platform.edit.'.($c->billing_cycle ?: 'monthly'))],
            ['key' => 'price', 'label' => __('platform.subs.price'), 'numeric' => true, 'total' => 'money',
                'raw' => fn ($c) => (string) ($c->monthly_price ?? $c->platformPlan?->monthly_price ?? '0'),
                'render' => fn ($c) => $money($c->monthly_price ?? $c->platformPlan?->monthly_price ?? '0').($c->monthly_price !== null ? ' · '.__('platform.subs.own') : '')],
            ['key' => 'discount', 'label' => __('platform.discount.title'), 'render' => fn ($c) => ($discounts[$c->id] ?? collect())
                ->map(fn ($d) => ($d->kind === 'percent' ? rtrim(rtrim((string) $d->value, '0'), '.').'%' : '৳'.$d->value).' → '.($d->ends_on?->translatedFormat('j M Y') ?? '∞'))->join(', ') ?: '—'],
            ['key' => 'last_bill', 'label' => __('platform.subs.last_bill'), 'width' => '9rem', 'render' => function ($c) use ($lastBill) {
                $lb = $lastBill[$c->id] ?? null;

                return $lb ? new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('platform.billing.show', $lb)).'">'.e($lb->period).'</a> <span class="text-xs text-(--color-ink-muted)">'.e(__('platform.bill.status_'.$lb->status)).'</span>') : '—';
            }],
            ['key' => 'due', 'label' => __('platform.bill.due'), 'numeric' => true, 'total' => 'money',
                'raw' => fn ($c) => (string) ($due[$c->id] ?? '0'), 'render' => fn ($c) => $money($due[$c->id] ?? '0')],
            ['key' => 'until', 'label' => __('platform.subs.until'), 'render' => fn ($c) => $c->platform_status === 'trial' && $c->trial_ends_at
                ? __('platform.trial_until').': '.\Illuminate\Support\Carbon::parse($c->trial_ends_at)->translatedFormat('j M Y')
                : (($c->paid_until ?? null) ? __('platform.paid_until').': '.\Illuminate\Support\Carbon::parse($c->paid_until)->translatedFormat('j M Y') : '—')],
        ];
    @endphp
    <section data-platform-subscriptions>
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest'])" :facets="$filters" :columns="$subColumns" />
            </form>
            <x-ui.table :rows="$companies" :columns="$subColumns" :empty="__('platform.dash.none')" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$companies" /></div>
        <x-ui.list-totals :rows="$companies" :columns="$subColumns" />
    </section>
    @include('platform._audit', ['actions' => ['plan', 'price', 'discount', 'discount_revoked']])
</x-layouts.app>
