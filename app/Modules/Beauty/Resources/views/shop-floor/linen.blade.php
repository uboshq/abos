{{-- ⭐ বিউটি — তোয়ালে আর লন্ড্রি ([[LinenController]], [[LinenBook]]): পরিষ্কার/ময়লা/লন্ড্রিতে, আজ কতটা গেল-এল, কম পড়লে সতর্কতা (§13-70) --}}
@php
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $box = 'mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm';
    $canManage = auth()->user()?->can('beauty.linen.manage') ?? false;
    $active = $items->where('active', true);
    $sum = fn (string $box) => $active->sum(fn ($i) => (int) ($stocks->get($i->id)?->{$box} ?? 0));
    $stockColumns = [
        ['key' => 'name', 'label' => __('beauty::linen.f.item'), 'width' => '12rem'],
        ['key' => 'clean', 'label' => __('beauty::linen.boxes.clean'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($i) => (int) ($stocks->get($i->id)?->clean ?? 0)],
        ['key' => 'dirty', 'label' => __('beauty::linen.boxes.dirty'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($i) => (int) ($stocks->get($i->id)?->dirty ?? 0)],
        ['key' => 'at_laundry', 'label' => __('beauty::linen.boxes.at_laundry'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($i) => (int) ($stocks->get($i->id)?->at_laundry ?? 0)],
        ['key' => 'min_clean', 'label' => __('beauty::linen.f.min_clean'), 'width' => '6rem', 'numeric' => true],
        ['key' => 'today', 'label' => __('beauty::linen.f.today'), 'width' => '14rem', 'wrap' => true,
         'render' => fn ($i) => collect($today->get($i->id, []))->map(fn ($q, $k) => __('beauty::linen.kinds.'.$k).' '.$q)->implode(' · ') ?: '—'],
        ['key' => 'state', 'label' => __('beauty::linen.f.state'), 'width' => '7rem',
         'render' => fn ($i) => \App\Modules\Beauty\Linen\LinenBook::low($i, $stocks->get($i->id))
            ? view('beauty::shop-floor._badge', ['tone' => 'danger', 'text' => __('beauty::linen.low')])
            : view('beauty::shop-floor._badge', ['tone' => 'success', 'text' => __('beauty::linen.ok')])],
    ];
    $columns = [
        ['key' => 'day', 'label' => __('beauty::linen.f.day'), 'width' => '8rem', 'render' => fn ($m) => \Carbon\CarbonImmutable::parse((string) $m->day)->format('d/m/Y')],
        ['key' => 'item', 'label' => __('beauty::linen.f.item'), 'width' => '12rem', 'render' => fn ($m) => $m->item?->name],
        ['key' => 'kind', 'label' => __('beauty::linen.f.kind'), 'width' => '10rem', 'render' => fn ($m) => __('beauty::linen.kinds.'.$m->kind)],
        ['key' => 'qty', 'label' => __('beauty::linen.f.qty'), 'width' => '6rem', 'numeric' => true],
        ['key' => 'note', 'label' => __('beauty::linen.f.note'), 'width' => '14rem', 'wrap' => true, 'render' => fn ($m) => $m->note ?? '—'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::linen.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::linen.title')" :subtitle="($branches[$branch] ?? '').' · '.$day->format('d/m/Y')" />

    <x-ui.errors />

    @if ($low > 0)
        <p data-linen-low class="mb-3"><x-ui.badge tone="danger">{{ __('beauty::linen.low_alert', ['n' => $low]) }}</x-ui.badge></p>
    @endif

    <section data-boxed data-linen-stock class="{{ $box }}">
        <h2 class="border-b border-(--color-border) px-4 py-2 font-semibold">{{ __('beauty::linen.stock') }}</h2>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::linen.no_items')" :rows="$active->values()" :compact="\App\Core\Support\Ui::compact()" :columns="$stockColumns"
                    :row-attributes="fn ($i) => ['data-linen-item' => $i->public_id]"
                    :row-menu="fn ($i) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::linenItem($i, \App\Modules\Beauty\Linen\LinenBook::low($i, $stocks->get($i->id)))])" />
        <x-ui.list-totals :rows="$active->count()" :totals="[['label' => __('beauty::linen.boxes.clean'), 'value' => (string) $sum('clean'), 'tone' => 'ok'], ['label' => __('beauty::linen.boxes.dirty'), 'value' => (string) $sum('dirty')], ['label' => __('beauty::linen.boxes.at_laundry'), 'value' => (string) $sum('at_laundry')], ['label' => __('beauty::linen.low'), 'value' => (string) $low, 'tone' => 'bad']]" />
    </section>

    @if ($active->isNotEmpty())
        <section id="linen-move" data-boxed data-linen-move class="{{ $box }} p-4">
            <h2 class="mb-2 font-semibold">{{ __('beauty::linen.new_move') }}</h2>
            <form method="POST" action="{{ route('beauty.linen.move') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $branch }}">
                <x-ui.select name="item_id" :label="__('beauty::linen.f.item')" :options="$active->pluck('name', 'id')->all()" :selected="old('item_id', request('item'))" required />
                <x-ui.select name="kind" :label="__('beauty::linen.f.kind')" :selected="old('kind', request('kind', 'use'))" required
                    :options="collect(array_keys(\App\Modules\Beauty\Linen\LinenBook::EFFECT))->mapWithKeys(fn ($k) => [$k => __('beauty::linen.kinds.'.$k)])->all()" />
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::linen.f.qty') }}</span><input type="number" name="qty" min="1" max="10000" required value="{{ old('qty') }}" class="{{ $field }} w-28"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::linen.f.note') }}</span><input name="note" maxlength="200" value="{{ old('note') }}" class="{{ $field }}"></label>
                <x-ui.button type="submit" tone="primary">{{ __('beauty::linen.save') }}</x-ui.button>
            </form>
        </section>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-linen-history class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-linen-filter>
            <x-ui.toolbar :title="__('beauty::linen.history')" :count="(string) $rows->total()" :columns="$columns" :search="false" :sort="['recent' => __('beauty::lists.sort.recent'), 'oldest' => __('beauty::lists.sort.oldest')]" :facets="$filters" view />
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::linen.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($m) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::linenMove($m)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>

    @if ($canManage)
        <section data-boxed data-linen-items class="{{ $box }} p-4">
            <h2 class="mb-2 font-semibold">{{ __('beauty::linen.items') }}</h2>
            <ul class="mb-3 grid gap-2">
                @foreach ($items as $item)
                    <li id="linen-item-{{ $item->public_id }}">
                        <form method="POST" action="{{ route('beauty.linen.items.update', ['item' => $item->public_id]) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <span class="min-w-40 font-medium">{{ $item->name }}</span>
                            <input type="number" name="min_clean" min="0" max="10000" value="{{ $item->min_clean }}" aria-label="{{ __('beauty::linen.f.min_clean') }} — {{ $item->name }}" class="{{ $field }} w-24">
                            <label class="flex items-center gap-1"><input type="checkbox" name="active" value="1" @checked($item->active)> {{ __('beauty::linen.f.active') }}</label>
                            <x-ui.button type="submit" tone="secondary">{{ __('beauty::linen.save') }}</x-ui.button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('beauty.linen.items.store') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::linen.f.item') }}</span><input name="name" required maxlength="80" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::linen.f.min_clean') }}</span><input type="number" name="min_clean" min="0" max="10000" required value="0" class="{{ $field }} w-24"></label>
                <x-ui.button type="submit" tone="primary">{{ __('beauty::linen.add_item') }}</x-ui.button>
            </form>
        </section>
    @endif
</x-layouts.app>
