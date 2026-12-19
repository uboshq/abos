{{-- ⭐ যন্ত্রপাতি ([[EquipmentController]]) — সার্ভিস কাছে বা পেরোনো সারি উপরে আর রঙে --}}
@php
    use App\Modules\Restaurant\Models\Equipment;
    use Illuminate\Support\HtmlString;

    $canEdit = auth()->user()?->can('restaurant.equipment.manage');
    $today = \Carbon\CarbonImmutable::today();
    $columns = [
        ['key' => 'name', 'label' => __('restaurant::screen.name'), 'width' => '14rem', 'render' => fn ($e) => $canEdit
            ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('restaurant.equipment.edit', ['equipment' => $e->id])).'">'.e($e->name).'</a>')
            : $e->name],
        ['key' => 'code', 'label' => __('restaurant::screen.code'), 'width' => '7rem'],
        ['key' => 'location', 'label' => __('restaurant::screen.location'), 'width' => '9rem'],
        ['key' => 'branch', 'label' => __('restaurant::screen.branch'), 'width' => '9rem', 'render' => fn ($e) => $e->branch?->name()],
        ['key' => 'status', 'label' => __('restaurant::screen.status'), 'width' => '7rem', 'render' => fn ($e) => new HtmlString('<span class="rounded-(--radius-field) px-1.5 py-0.5 text-xs '
            .match ($e->status) { Equipment::WORKING => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)', Equipment::DOWN => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)', default => 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)' }
            .'">'.e(__('restaurant::screen.eq_status.'.$e->status)).'</span>')],
        ['key' => 'last_serviced_on', 'label' => __('restaurant::screen.eq_last'), 'width' => '8rem', 'render' => fn ($e) => $e->last_serviced_on?->format('d/m/Y')],
        ['key' => 'next', 'label' => __('restaurant::screen.eq_next'), 'width' => '12rem', 'render' => function ($e) use ($warn, $today) {
            $next = $e->nextServiceOn();
            if ($next === null || $e->status === Equipment::RETIRED) {
                return $next?->format('d/m/Y');
            }
            $late = $next->lt($today);
            $soon = $e->serviceDueWithin($warn);

            return new HtmlString(e($next->format('d/m/Y')).($late || $soon
                ? ' <span class="ms-1 rounded-(--radius-field) px-1.5 py-0.5 text-xs '.($late ? 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)' : 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)').'">'
                    .e(__($late ? 'restaurant::screen.eq_overdue' : 'restaurant::screen.eq_due')).'</span>'
                : ''));
        }],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.equipment') }}</x-slot:title>
    @include('restaurant::partials.saved')

    <x-ui.page-header :title="__('restaurant::menu.equipment')" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            @if (request()->boolean('retired'))<input type="hidden" name="retired" value="1">@endif
            <x-ui.toolbar :title="__('restaurant::menu.equipment')" :count="(string) $items->total()" :columns="$columns" search :search-placeholder="__('restaurant::screen.name')"
                :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['due', 'name', 'recent'])" :facets="$filters">
                <x-slot:actions>
                    @if ($canEdit)
                        <x-ui.button tone="primary" icon="plus" :href="route('restaurant.equipment.create')">{{ __('restaurant::screen.eq_new') }}</x-ui.button>
                    @endif
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="__('restaurant::screen.eq_none')" :rows="$items" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($e) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::equipment($e)])" />
        <x-ui.list-totals :rows="$items" />
        <x-ui.pager :rows="$items" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
