{{--
    ⭐ ডিস্ট্রিবিউটরের তালিকা — সেলস ইন্টেলিজেন্স ধাপ ২ (নমুনা v2-এর পর্দা ৫, মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ পুরো মান-বার: খোঁজা, ছাঁকনি (ডান প্যানেল), সাজানো, দেখা, কলাম, ডাউনলোড; সারির কাজ কেবল ⋯।
    ⓘ লিফটিং/সেকেন্ডারি/লক্ষ্য % কলাম ধাপ ৩-এর এন্ট্রির সাথে আসবে — তথ্য ছাড়া কলাম মানে মিথ্যা শূন্য।
--}}
@php
    $money = fn ($v) => $v === null ? '—' : \App\Core\Support\Money::format($v);
    $columns = [
        ['key' => 'code', 'label' => __('sales_intel::field.code'), 'width' => '8rem',
         'render' => fn ($d) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.distributors.edit', $d)).'">'.e($d->code).'</a>')],
        ['key' => 'name', 'label' => __('sales_intel::field.name'),
         'render' => fn ($d) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.distributors.edit', $d)).'">'.e($d->name).'</a>')],
        ['key' => 'owner', 'label' => __('sales_intel::field.owner_phone'),
         'render' => fn ($d) => trim(($d->owner_name ?? '').($d->phone ? ' · '.$d->phone : ''), ' ·') ?: '—'],
        ['key' => 'territory', 'label' => __('sales_intel::field.territory'), 'width' => '12rem',
         'render' => fn ($d) => $d->territory?->name_bn ?? $d->territory?->name_en ?? '—'],
        ['key' => 'abos', 'label' => __('sales_intel::field.abos_linked'), 'width' => '8rem',
         'render' => fn ($d) => new \Illuminate\Support\HtmlString($d->abos_linked
             ? '<span class="rounded-full bg-(--color-badge-success-bg) px-2 py-0.5 text-xs font-semibold text-(--color-badge-success-ink)">'.e(__('sales_intel::message.linked')).'</span>'
             : e(__('sales_intel::message.not_linked')))],
        ['key' => 'credit_limit', 'total' => 'money', 'label' => __('sales_intel::field.credit_limit'), 'numeric' => true, 'width' => '10rem',
         'render' => fn ($d) => $money($d->credit_limit)],
        ['key' => 'opening_due', 'total' => 'money', 'label' => __('sales_intel::field.opening_due'), 'numeric' => true, 'width' => '10rem',
         'render' => fn ($d) => $money($d->opening_due)],
        ['key' => 'status', 'label' => __('sales_intel::field.status'), 'width' => '7rem',
         'render' => fn ($d) => $d->is_active ? __('sales_intel::message.active') : __('sales_intel::message.inactive')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.distributors') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.distributors')"
                :count="trans_choice('sales_intel::message.distributor_count', $distributors->total(), ['count' => $distributors->total()])"
                :columns="$columns"
                :search-placeholder="__('sales_intel::message.distributor_search')"
                :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'code', 'newest'])"
                :facets="$filters"
                view>
                <x-slot:actions>
                    @can('sales_intel.master.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('sales_intel.distributors.create')">
                            {{ __('sales_intel::action.new_distributor') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :grand="$grand"
            :view-url="fn ($d) => route('sales_intel.distributors.edit', $d)"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::message.no_distributors')"
            :rows="$distributors"
            :columns="$columns" />

        <x-ui.pager :rows="$distributors" />
        <x-ui.list-totals :rows="$distributors" :grand="$grand" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
