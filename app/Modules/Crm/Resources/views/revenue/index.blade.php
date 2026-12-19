{{-- ⭐ CRM তৃতীয় ফাঁক ১৭ — সামনের মাসগুলোর আয়ের কিস্তি ([[RevenueController]]) --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $monthRows = collect($months)->map(fn ($m, $ym) => $m + ['ym' => $ym])->values();
    $monthColumns = [
        ['key' => 'month', 'label' => __('crm::revenue.month'), 'render' => fn ($m) => \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $m['ym'].'-01')->translatedFormat('M Y')],
        ['key' => 'open', 'label' => __('crm::revenue.open'), 'numeric' => true, 'width' => '10rem', 'render' => fn ($m) => $money($m['open'])],
        ['key' => 'won', 'label' => __('crm::revenue.won'), 'numeric' => true, 'width' => '10rem', 'render' => fn ($m) => $money($m['won'])],
    ];
    $columns = [
        ['key' => 'deal', 'label' => __('crm::revenue.deal'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('crm.revenue.show', $r['id'])).'">'.e((string) $r['document_no']).'</a> · '.e((string) $r['title']))],
        ['key' => 'state', 'label' => __('crm::revenue.state'), 'width' => '8rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r['state'] === 'won' ? 'success' : 'pending', 'text' => __('crm::revenue.states.'.$r['state'])])],
        ['key' => 'in_window', 'label' => __('crm::revenue.in_window'), 'numeric' => true, 'width' => '10rem', 'render' => fn ($r) => $money($r['total'])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::revenue.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::revenue.title')" :subtitle="__('crm::revenue.title_note')" />
    </x-slot:header>

    <x-ui.errors />

    <div class="mb-4 flex flex-wrap items-end gap-4">
        <form method="GET" action="{{ route('crm.revenue.index') }}" class="flex items-end gap-2">
            <label class="flex flex-col gap-1 text-sm">{{ __('crm::revenue.from') }}
                <x-ui.month name="from" :value="$from->format('Y-m')" :ahead="36" />
            </label>
            <x-ui.button type="submit">{{ __('crm::revenue.show') }}</x-ui.button>
        </form>
        @can('crm.revenue.manage')
            <form method="POST" action="{{ route('crm.revenue.find') }}" class="flex items-end gap-2">
                @csrf
                <x-ui.field name="document_no" :label="__('crm::revenue.deal_no')" :value="old('document_no')" />
                <x-ui.button type="submit">{{ __('crm::revenue.open_deal') }}</x-ui.button>
            </form>
        @endcan
    </div>

    {{-- ⓘ মাস ধরে আয়ের কিস্তি — হিসাবের রিপোর্ট (RevenueSchedules থেকে গোনা), সারি মাস, রেকর্ড নয় --}}
    <section data-boxed class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :rows="$monthRows" :columns="$monthColumns" />
        <p class="flex justify-between border-t border-(--color-border) px-4 py-2 text-sm font-semibold">
            <span>{{ __('crm::revenue.total') }}</span><span class="tabular-nums">{{ $money($total) }}</span>
        </p>
    </section>

    {{-- ⓘ সময়ের ভেতরে কিস্তি পড়া চুক্তি — ⋮ থেকে চুক্তির কিস্তির পাতা --}}
    <section data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :rows="$rows" :columns="$columns" :view-url="fn ($r) => route('crm.revenue.show', $r['id'])" :empty="__('crm::revenue.none')" />
    </section>
    @if ($rows instanceof \Illuminate\Contracts\Pagination\Paginator)
        <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    @endif
</x-layouts.app>
