{{-- ⭐ ফার্মেসির ডাক্তারের তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬; [[DoctorController]]) — Alpine নেই, CSP-নিরাপদ --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'name', 'label' => __('sales::doctor.name'), 'width' => '14rem',
         'render' => fn ($d) => $canManage
            ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('sales.doctor.edit', ['doctor' => $d->id])).'">'.e($d->name).'</a>')
            : $d->name],
        ['key' => 'designation', 'label' => __('sales::doctor.designation'), 'width' => '14rem', 'render' => fn ($d) => $d->designation ?? '—'],
        ['key' => 'specialty', 'label' => __('sales::doctor.specialty'), 'width' => '10rem', 'render' => fn ($d) => $d->specialty ?? '—'],
        ['key' => 'bmdc_no', 'label' => __('sales::doctor.bmdc_no'), 'width' => '8rem', 'render' => fn ($d) => $d->bmdc_no ?? '—'],
        ['key' => 'phone', 'label' => __('sales::doctor.phone'), 'width' => '9rem', 'render' => fn ($d) => $d->phone ?? '—'],
        ['key' => 'chamber', 'label' => __('sales::doctor.chamber'), 'width' => '12rem', 'render' => fn ($d) => $d->chamber ?? '—'],
        ['key' => 'is_active', 'label' => __('sales::doctor.status'), 'width' => '6rem',
         'render' => fn ($d) => view('sales::doctor.partials.status', ['doctor' => $d])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::doctor.title') }}</x-slot:title>

    <x-ui.saved from="status" />

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed data-doctor-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
        <x-ui.toolbar :title="__('sales::doctor.title')" :count="(string) $doctors->total()" :columns="$columns" :search-placeholder="__('sales::doctor.search')" :facets="$filters">
            <x-slot:actions>
                <x-ui.button tone="secondary" :href="route('sales.doctor.index', array_filter(['q' => request('q'), 'inactive' => $inactive ? null : 1]))"
                             aria-pressed="{{ $inactive ? 'true' : 'false' }}" data-doctor-inactive>
                    {{ $inactive ? __('sales::doctor.only_active') : __('sales::doctor.show_inactive') }}
                </x-ui.button>
                @if ($canManage)
                    <x-ui.button tone="primary" icon="plus" :href="route('sales.doctor.create')" data-doctor-new>{{ __('sales::doctor.new') }}</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.toolbar>
        </form>
        <x-ui.table :view-url="fn ($d) => $canManage ? route('sales.doctor.edit', ['doctor' => $d->id]) : null" :empty="__('sales::doctor.empty')" :rows="$doctors" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$doctors" />
        <x-ui.pager :rows="$doctors" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
