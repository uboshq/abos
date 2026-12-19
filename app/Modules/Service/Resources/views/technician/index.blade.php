@php
    use App\Modules\Service\Models\Technician;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'user_id', 'label' => __('service::field.technician'), 'width' => '14rem',
         'render' => fn ($t) => auth()->user()?->can('update', $t)
             ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.technician.edit', ['technician' => $t->id])).'">'.e($t->name()).'</a>')
             : $t->name()],
        ['key' => 'skills', 'label' => __('service::field.skills'), 'width' => '16rem',
         'render' => fn ($t) => collect($t->skills ?? [])->map(fn ($s) => __('service::field.skill_is.'.$s)
             .($t->skillExpired($s) ? ' ('.__('service::field.skill_expired').')' : ''))->implode(', ')],
        ['key' => 'bench', 'label' => __('service::field.bench'), 'width' => '7rem'],
        // ⭐ ফাঁক ১২২
        ['key' => 'grade', 'label' => __('service::field.grade'), 'width' => '9rem',
         'render' => fn ($t) => __('service::field.grade_is.'.($t->grade ?? 'standard')).($t->ratePercent() > 100 ? ' · '.$t->ratePercent().'%' : '')],
        ['key' => 'branch_id', 'label' => __('service::field.branch'), 'width' => '9rem', 'render' => fn ($t) => $t->branch?->name() ?? '—'],
        ['key' => 'open_jobs', 'label' => __('service::field.open_jobs'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($t) => (string) $t->open_jobs],
        ['key' => 'minutes', 'label' => __('service::field.hours_30d'), 'width' => '9rem', 'align' => 'end',
         'render' => fn ($t) => number_format(((int) $t->minutes) / 60, 1)],
        ['key' => 'is_active', 'label' => __('service::field.active'), 'width' => '6rem', 'render' => fn ($t) => $t->is_active ? '✓' : '—'],
        ['key' => 'off_until', 'label' => __('service::field.off_until'), 'width' => '8rem', 'render' => fn ($t) => $t->onLeave() ? $t->off_until->format('d/m/Y') : '—'],
        // ⭐ ফাঁক ৭৯ — ভ্যানের মজুদ
        ['key' => 'van_warehouse_id', 'label' => __('service::field.van_link'), 'width' => '6rem',
         'render' => fn ($t) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.technician.van', ['technician' => $t->id])).'">'.e(__('service::field.van_link')).'</a>')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($t) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build($t->name(), $t->is_active ? __('service::field.active') : '—', null, $t->name(), [
            auth()->user()?->can('update', $t) ? ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('service.technician.edit', ['technician' => $t->id])] : null,
            ['label' => __('service::field.van_link'), 'url' => route('service.technician.van', ['technician' => $t->id])],
        ]));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.technicians') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::menu.technicians')" :count="(string) $technicians->count()" :columns="$columns">
            <x-slot:actions>
                @can('create', Technician::class)
                    <x-ui.button tone="primary" icon="plus" :href="route('service.technician.create')">{{ __('service::menu.technicians') }}</x-ui.button>
                @endcan
            </x-slot:actions>
        </x-ui.toolbar>
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_technicians')" :rows="$technicians" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
