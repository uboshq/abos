{{-- ⭐ D6 Flow (29 Dec 2026) — নিয়মের তালিকা আর শেষ চলাগুলো ([[FlowController::index()]]) --}}
@php($canManage = auth()->user()?->can('commerce.flow.manage') ?? false)
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'name', 'label' => __('commerce::flow.name'), 'width' => '13rem',
         'render' => fn ($f) => new HtmlString(($canManage ? '<a href="'.e(route('commerce.flow.edit', $f)).'" class="underline">'.e($f->name).'</a>' : e($f->name))
             .'<br><span class="text-xs text-(--color-ink-muted)">'.e($f->storefront?->code ?? __('commerce::flow.all_shops')).'</span>')],
        ['key' => 'trigger', 'label' => __('commerce::flow.when'), 'width' => '11rem', 'render' => fn ($f) => __('commerce::flow.trigger.'.str_replace('.', '_', $f->trigger))],
        ['key' => 'conditions', 'label' => __('commerce::flow.if'), 'width' => '14rem', 'wrap' => true,
         'render' => fn ($f) => collect($f->conditions)->map(fn ($c) => __('commerce::flow.field.'.$c['field']).' '.__('commerce::flow.op.'.$c['op']).' '.$c['value'])->implode(' · ') ?: '—'],
        ['key' => 'actions', 'label' => __('commerce::flow.then'), 'width' => '12rem', 'wrap' => true,
         'render' => fn ($f) => collect($f->actions)->map(fn ($a) => __('commerce::flow.action.'.$a['type']))->implode(' · ')],
        ['key' => 'runs', 'label' => __('commerce::flow.runs'), 'width' => '5rem', 'align' => 'end', 'render' => fn ($f) => (string) $f->runs],
        ['key' => 'is_active', 'label' => __('commerce::flow.active'), 'width' => '6rem', 'render' => fn ($f) => $f->is_active ? __('commerce::flow.on') : __('commerce::flow.off')],
    ];
    $runColumns = [
        ['key' => 'created_at', 'label' => __('commerce::flow.at'), 'width' => '8rem', 'render' => fn ($r) => $r->created_at?->format('d M H:i')],
        ['key' => 'flow', 'label' => __('commerce::flow.name'), 'width' => '12rem', 'render' => fn ($r) => $r->flow?->name],
        ['key' => 'order', 'label' => __('commerce::flow.order'), 'width' => '9rem',
         'render' => fn ($r) => new HtmlString('<a href="'.e(route('commerce.order.show', $r->online_order_id)).'" class="underline">'.e($r->order?->salesOrder?->document_no).'</a>')],
        ['key' => 'status', 'label' => __('commerce::flow.result'), 'width' => '14rem', 'wrap' => true,
         'render' => fn ($r) => __('commerce::flow.status.'.$r->status).($r->note ? ' · '.$r->note : '')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($f) => CommerceRowMenu::menu((string) $f->name, $f->is_active ? __('commerce::flow.on') : __('commerce::flow.off'), null, (string) $f->name, [
        $canManage ? ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('commerce.flow.edit', $f)] : null,
    ]);
    $runMenu = fn ($r) => CommerceRowMenu::menu((string) ($r->order?->salesOrder?->document_no ?? $r->flow?->name), __('commerce::flow.status.'.$r->status),
        route('commerce.order.show', $r->online_order_id), $r->order?->salesOrder?->document_no);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::flow.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::flow.note') }}</p>
            @if ($canManage)
                <x-ui.button tone="primary" :href="route('commerce.flow.create')">{{ __('commerce::flow.add') }}</x-ui.button>
            @endif
        </div>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::flow.list')" :count="(string) $flows->count()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::flow.none')" :rows="$flows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$flows" />
        </div>

        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::flow.recent')" :count="(string) $runs->count()" :columns="$runColumns" />
            <x-ui.table :row-menu="$runMenu" :empty="__('commerce::flow.none')" :rows="$runs" :compact="\App\Core\Support\Ui::compact()" :columns="$runColumns" />
            <x-ui.list-totals :rows="$runs" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
