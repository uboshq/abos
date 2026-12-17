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
         'render' => fn ($d) => new HtmlString(\Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>',
            ['tone' => $d->is_active ? 'success' : 'draft', 'text' => $d->is_active ? __('sales::doctor.active') : __('sales::doctor.inactive')]))],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::doctor.title') }}</x-slot:title>

    @if (session('status'))
        <p class="mb-3 rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
    @endif

    <div data-boxed data-doctor-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('sales::doctor.title')" :count="(string) $doctors->total()" :columns="$columns" :search-placeholder="__('sales::doctor.search')">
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
        <x-ui.table :empty="__('sales::doctor.empty')" :rows="$doctors" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.pager :rows="$doctors" />
    </div>
</x-layouts.app>
