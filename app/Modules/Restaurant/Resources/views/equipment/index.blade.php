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
        ['key' => 'act', 'label' => '', 'width' => '9rem', 'render' => fn ($e) => $canEdit && $e->status !== Equipment::RETIRED
            ? new HtmlString('<form method="POST" action="'.e(route('restaurant.equipment.serviced', ['equipment' => $e->id])).'">'.\Illuminate\Support\Facades\Blade::render('@csrf')
                .'<button type="submit" class="text-sm text-(--color-link) hover:underline">'.e(__('restaurant::screen.eq_serviced')).'</button></form>')
            : null],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.equipment') }}</x-slot:title>
    @include('restaurant::partials.saved')

    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <x-ui.toolbar :title="__('restaurant::menu.equipment')" :count="(string) $items->count()" :columns="$columns">
                <x-slot:actions>
                    <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                        <input type="checkbox" name="retired" value="1" @checked(request()->boolean('retired')) class="size-4" data-submit-on-change>
                        {{ __('restaurant::screen.eq_show_retired') }}
                    </label>
                    @if ($canEdit)
                        <x-ui.button tone="primary" icon="plus" :href="route('restaurant.equipment.create')">{{ __('restaurant::screen.eq_new') }}</x-ui.button>
                    @endif
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="__('restaurant::screen.eq_none')" :rows="$items" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
</x-layouts.app>
