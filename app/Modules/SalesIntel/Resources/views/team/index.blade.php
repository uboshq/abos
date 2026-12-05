{{--
    ⭐ বিক্রয় দল — তালিকা (সেলস ইন্টেলিজেন্স ধাপ ২; নমুনা "এলাকা ও দল" পর্দা ৩, মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ পদ রঙিন চিপে, উঁচু পদ গাঢ়; নাম, উপরওয়ালা আর এলাকা লিংক; লগইন আছে কিনা; নিচের পট্টিতে পদ ধরে কতজন।
--}}
@php
    $edit = fn ($m) => route('sales_intel.team.edit', $m);
    $link = fn (string $url, string $text, string $extra = '') => '<a class="text-(--color-link) underline-offset-2 hover:underline'.($extra ? ' '.$extra : '').'" href="'.e($url).'">'.e($text).'</a>';
    $chip = [
        'ceo' => 'bg-(--color-brand-500) text-(--color-brand-ink)', 'gm' => 'bg-(--color-brand-500) text-(--color-brand-ink)',
        'nsm' => 'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)',
        'dsm' => 'bg-(--color-badge-info-bg) text-(--color-badge-info-ink)', 'ddsm' => 'bg-(--color-badge-info-bg) text-(--color-badge-info-ink)',
        'rsm' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'am' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
        'sr' => 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)',
    ];
    $columns = [
        ['key' => 'code', 'label' => __('sales_intel::field.code'), 'width' => '7rem',
         'render' => fn ($m) => new \Illuminate\Support\HtmlString($link($edit($m), $m->code, 'num font-semibold'))],
        ['key' => 'name', 'label' => __('sales_intel::field.name'),
         'render' => fn ($m) => new \Illuminate\Support\HtmlString($link($edit($m), $m->name, 'font-semibold'))],
        ['key' => 'position', 'label' => __('sales_intel::team.position'), 'width' => '6rem',
         'render' => fn ($m) => new \Illuminate\Support\HtmlString('<span class="rounded-full px-2 py-0.5 text-xs font-semibold '.($chip[$m->position] ?? '').'">'.e(__('sales_intel::team.position_'.$m->position)).'</span>')],
        ['key' => 'boss', 'label' => __('sales_intel::team.boss'),
         'render' => fn ($m) => $m->boss ? new \Illuminate\Support\HtmlString($link($edit($m->boss), $m->boss->name)) : '—'],
        ['key' => 'area', 'label' => __('sales_intel::team.area'),
         'render' => fn ($m) => $m->geoUnit ? new \Illuminate\Support\HtmlString($link(route('sales_intel.geography.edit', $m->geoUnit), $m->geoUnit->name_bn)) : '—'],
        ['key' => 'phone', 'label' => __('sales_intel::field.phone'), 'width' => '9rem',
         'render' => fn ($m) => $m->phone ?: '—'],
        ['key' => 'login', 'label' => __('sales_intel::team.login'), 'width' => '6rem',
         'render' => fn ($m) => new \Illuminate\Support\HtmlString($m->user_id
             ? '<span class="rounded-full bg-(--color-badge-success-bg) px-2 py-0.5 text-xs font-semibold text-(--color-badge-success-ink)" title="'.e((string) $m->user?->email).'">'.e(__('sales_intel::team.has_login')).'</span>'
             : '<span class="text-(--color-ink-muted)">'.e(__('sales_intel::team.no_login')).'</span>')],
        ['key' => 'joined_on', 'label' => __('sales_intel::team.joined_on'), 'width' => '7rem',
         'render' => fn ($m) => $m->joined_on ? \App\Core\Support\DateFormat::format($m->joined_on) : '—'],
        ['key' => 'status', 'label' => __('sales_intel::field.status'), 'width' => '6rem',
         'render' => fn ($m) => $m->is_active ? __('sales_intel::message.active') : __('sales_intel::message.inactive')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::team.title') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::team.title')"
                :count="trans_choice('sales_intel::team.count', $members->total(), ['count' => $members->total()])"
                :columns="$columns"
                :search-placeholder="__('sales_intel::team.search')"
                :sort="['rank' => __('sales_intel::team.sort_rank'), ...\App\Core\ListFilter\ListSort::labels(['name_az', 'code', 'newest'])]"
                :facets="$filters"
                view>
                <x-slot:actions>
                    @can('sales_intel.master.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('sales_intel.team.create')">
                            {{ __('sales_intel::team.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :view-url="$edit"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::team.none')"
            :rows="$members"
            :columns="$columns" />

        <x-ui.pager :rows="$members" />
        <x-ui.list-totals :rows="$members" :totals="$positionCounts" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
