{{-- ⭐ E8 (8 Jan 2028) — পণ্যের প্রশ্নের সারি: অপেক্ষায় আগে; উত্তর দেওয়া বা লুকানো ([[QuestionController::index()]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $canAnswer = auth()->user()?->can('commerce.question.answer') ?? false;

    $columns = [
        ['key' => 'product', 'label' => __('commerce::question.product'), 'width' => '13rem',
         'render' => fn ($q) => new HtmlString(e($q->product?->name_en ?? '#'.$q->product_id).'<br><span class="text-xs text-(--color-ink-muted)">'.e($q->storefront?->code).'</span>')],
        ['key' => 'body', 'label' => __('commerce::question.question'), 'width' => '18rem', 'wrap' => true,
         'render' => fn ($q) => new HtmlString(e($q->body).($q->answer ? '<span class="block text-xs text-(--color-ink-muted)">'.e(__('commerce::question.answer').': '.$q->answer).'</span>' : ''))],
        ['key' => 'customer', 'label' => __('commerce::question.customer'), 'width' => '12rem',
         'render' => fn ($q) => new HtmlString(e($q->customer?->nameWithPoint()).'<br><span class="text-xs text-(--color-ink-muted)">'.e($q->created_at?->format('d M Y')).'</span>')],
        ['key' => 'status', 'label' => __('commerce::question.status_label'), 'width' => '8rem', 'render' => fn ($q) => __('commerce::question.status.'.$q->status)],
    ];
    if ($canAnswer) {
        $columns[] = ['key' => 'answer', 'label' => __('commerce::question.act.answer'), 'width' => '22rem', 'render' => fn ($q) => view('commerce::question.partials.answer', ['q' => $q])];
    }
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('core.list_filter.date'))]);
    $rowMenu = fn ($q) => CommerceRowMenu::menu((string) ($q->product?->name_en ?? '#'.$q->product_id), __('commerce::question.status.'.$q->status), null, null, [
        $canAnswer && $q->status !== 'hidden'
            ? ['label' => __('commerce::question.act.hide'), 'icon' => 'x', 'tone' => 'danger', 'url' => route('commerce.question.decide', $q), 'method' => 'post', 'fields' => ['act' => 'hide']] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::question.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <form method="GET" action="{{ route('commerce.question.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="status" :label="__('commerce::question.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(['pending', 'answered', 'hidden'])->mapWithKeys(fn ($s) => [$s => __('commerce::question.status.'.$s)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::question.show') }}</x-ui.button>
        </form>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::question.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::question.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
