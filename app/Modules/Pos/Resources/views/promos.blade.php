{{-- ⭐ Retail মেনুর প্রমোশনের পাতা — প্রমোশনের অফারের ছাঁকা তালিকা আর "নতুন" লিংক ([[RetailPromosController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'name', 'label' => __('pos::promos.offer'), 'width' => '16rem', 'render' => fn ($p) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('promotion.show', $p)).'">'.e($p->code ? $p->code.' · ' : '').e($p->name_bn ?: $p->name_en).'</a>')],
        ['key' => 'type', 'label' => __('pos::promos.type'), 'width' => '10rem', 'render' => fn ($p) => $p->type->label()],
        ['key' => 'period', 'label' => __('pos::promos.period'), 'width' => '11rem', 'render' => fn ($p) => $p->starts_on?->format('d/m/Y').' – '.$p->ends_on?->format('d/m/Y')],
        ['key' => 'status', 'label' => __('pos::promos.status'), 'width' => '8rem', 'render' => fn ($p) => $p->status->label()],
        ['key' => 'creator', 'label' => __('pos::promos.by'), 'width' => '9rem', 'render' => fn ($p) => $p->creator?->name],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.'.$page) }}</x-slot:title>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('pos::promos.hint.'.$page) }}</p>
        @if ($newUrl)
            @can('promotion.create')
                <x-ui.button :href="$newUrl" tone="primary">{{ __('pos::promos.new') }}</x-ui.button>
            @endcan
        @endif
    </div>
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('pos::menu.'.$page)" :count="(string) $rows->total()" :columns="$columns" />
        <x-ui.table :empty="__('pos::promos.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
    <x-ui.list-totals :rows="$rows" />
    <x-ui.pager :rows="$rows" />
</x-layouts.app>
