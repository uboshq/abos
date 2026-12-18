{{-- ⭐ বিউটি B1 — চেয়ার/রুম/যন্ত্র ([[ResourceController]]); নিচে ধরনের তালিকা আর নতুন ধরন --}}
@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\HtmlString;

    $typeOf = $types->keyBy('id');
    $columns = [
        ['key' => 'name', 'label' => __('beauty::master.resource.name'), 'width' => '12rem', 'render' => fn ($r) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.resource.edit', $r->public_id)).'">'.e($r->name).'</a>')],
        ['key' => 'type', 'label' => __('beauty::master.resource.type'), 'width' => '10rem', 'render' => fn ($r) => ($typeOf->get($r->type_id)?->name ?? '').' · '.__('beauty::master.kind.'.($typeOf->get($r->type_id)?->kind ?? 'chair'))],
        ['key' => 'branch_id', 'label' => __('beauty::master.branch_word'), 'width' => '9rem', 'render' => fn ($r) => $branches->get($r->branch_id)?->name()],
        ['key' => 'capacity', 'label' => __('beauty::master.resource.capacity'), 'width' => '6rem', 'align' => 'end'],
        ['key' => 'state', 'label' => __('beauty::master.resource.state'), 'width' => '12rem', 'render' => fn ($r) => ! $r->active ? __('beauty::master.inactive')
            : ($r->out_of_service_until && Carbon::parse((string) $r->out_of_service_until)->isFuture()
                ? __('beauty::master.resource.repair_until', ['at' => Carbon::parse((string) $r->out_of_service_until)->format('d/m/Y H:i')]) : __('beauty::master.resource.ready'))],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.resources') }}</x-slot:title>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <div data-boxed data-resource-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('beauty::menu.resources')" :count="(string) $rows->total()" :columns="$columns">
            <x-slot:actions>
                <x-ui.button tone="primary" icon="plus" :href="route('beauty.resource.create')">{{ __('beauty::master.resource.new') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.toolbar>
        <x-ui.table :empty="__('beauty::master.resource.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$rows" />
        <x-ui.pager :rows="$rows" />
    </div>

    <section data-boxed data-resource-types class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::master.resource.types') }}</h2>
        <ul class="divide-y divide-(--color-border)">
            @forelse ($types as $t)
                <li class="py-2">{{ $t->name }} · {{ __('beauty::master.kind.'.$t->kind) }}</li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::master.nothing_yet') }}</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('beauty.resource.type.store') }}" class="mt-3 grid items-end gap-3 sm:grid-cols-3" data-type-add>
            @csrf
            <div>
                <x-ui.field name="name" :label="__('beauty::master.resource.type_name')" required />
                @include('beauty::masters._dup', ['field' => 'name'])
            </div>
            <x-ui.select name="kind" :label="__('beauty::master.resource.kind')" :options="collect(\App\Modules\Beauty\Http\Controllers\Masters\ResourceController::KINDS)->mapWithKeys(fn ($k) => [$k => __('beauty::master.kind.'.$k)])->all()" required />
            <x-ui.button type="submit" tone="primary" icon="plus">{{ __('beauty::master.add') }}</x-ui.button>
        </form>
    </section>
</x-layouts.app>
