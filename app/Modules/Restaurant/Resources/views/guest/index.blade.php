{{-- ⭐ অতিথি ব্যবস্থাপনা ([[GuestController]]) — অ্যালার্জি লাল রঙে, যাতে পরিবেশক চোখ এড়াতে না পারেন --}}
@php
    use Illuminate\Support\HtmlString;

    $canEdit = auth()->user()?->can('restaurant.guest.manage');
    $columns = [
        ['key' => 'customer', 'label' => __('restaurant::screen.gu_customer'), 'width' => '14rem', 'render' => fn ($g) => $canEdit
            ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('restaurant.guest.edit', ['guest' => $g->id])).'">'.e($g->customer?->name() ?? '—').'</a>')
            : $g->customer?->name()],
        ['key' => 'phone', 'label' => __('restaurant::screen.gu_phone'), 'width' => '9rem', 'render' => fn ($g) => $g->customer?->phone],
        ['key' => 'diet', 'label' => __('restaurant::screen.gu_diet'), 'width' => '9rem', 'render' => fn ($g) => $g->diet ? __('restaurant::screen.gu_diet_is.'.$g->diet) : null],
        ['key' => 'allergies', 'label' => __('restaurant::screen.gu_allergies'), 'width' => '12rem', 'render' => fn ($g) => filled($g->allergies)
            ? new HtmlString('<span class="font-medium text-(--color-badge-danger-ink)">'.e($g->allergies).'</span>') : null],
        ['key' => 'likes', 'label' => __('restaurant::screen.gu_likes'), 'width' => '12rem'],
        ['key' => 'seating', 'label' => __('restaurant::screen.gu_seating'), 'width' => '9rem'],
        ['key' => 'note', 'label' => __('restaurant::screen.note'), 'width' => '12rem'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.guests') }}</x-slot:title>
    @include('restaurant::partials.saved')

    <x-ui.page-header :title="__('restaurant::menu.guests')" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('restaurant::menu.guests')" :count="(string) $guests->total()" :columns="$columns" :search-placeholder="__('restaurant::screen.gu_search')"
                :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['recent', 'oldest'])" :facets="$filters">
                <x-slot:actions>
                    @if ($canEdit)
                        <x-ui.button tone="primary" icon="plus" :href="route('restaurant.guest.create')">{{ __('restaurant::screen.gu_new') }}</x-ui.button>
                    @endif
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="__('restaurant::screen.gu_none')" :rows="$guests" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($g) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::guest($g)])" />
        <x-ui.list-totals :rows="$guests" />
        <x-ui.pager :rows="$guests" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
