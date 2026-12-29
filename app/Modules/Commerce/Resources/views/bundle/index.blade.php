{{-- ⭐ E3 (1 Jan 2028) — কিটের তালিকা আর ফর্ম ([[BundleController]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'name_en', 'label' => __('commerce::bundle.col.name'), 'width' => '14rem',
         'render' => fn ($b) => new HtmlString(e($b->name_en).($b->name_bn ? '<br><span class="text-xs text-(--color-ink-muted)">'.e($b->name_bn).'</span>' : ''))],
        ['key' => 'shop', 'label' => __('commerce::bundle.col.shop'), 'width' => '7rem', 'render' => fn ($b) => $b->storefront?->code],
        ['key' => 'items', 'label' => __('commerce::bundle.col.items'), 'width' => '18rem', 'wrap' => true,
         'render' => fn ($b) => $b->items->map(fn ($i) => ($i->product?->code ?? '#'.$i->product_id).' × '.rtrim(rtrim(\App\Core\Support\Money::round($i->qty, 4), '0'), '.'))->implode(' + ')],
        ['key' => 'is_active', 'label' => __('commerce::bundle.col.state'), 'width' => '7rem', 'render' => fn ($b) => $b->is_active ? __('commerce::bundle.on') : __('commerce::bundle.off')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($b) => CommerceRowMenu::menu((string) $b->name_en, $b->is_active ? __('commerce::bundle.on') : __('commerce::bundle.off'), null, (string) $b->name_en, [
        $canManage ? ['label' => __('commerce::bundle.edit'), 'icon' => 'edit', 'url' => route('commerce.bundle.index', ['edit' => $b->id])] : null,
        $canManage ? ['label' => __('commerce::bundle.delete'), 'icon' => 'trash', 'tone' => 'danger', 'url' => route('commerce.bundle.destroy', $b), 'method' => 'delete', 'confirm' => __('commerce::bundle.delete')] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::bundle.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::bundle.list_note') }}</p>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::bundle.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::bundle.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage)
            <section data-boxed aria-labelledby="bundle-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="bundle-form-h" class="font-semibold">{{ $editing ? __('commerce::bundle.edit_title', ['name' => $editing->name_en]) : __('commerce::bundle.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.bundle.save', $editing?->id) }}" class="space-y-3">
                    @csrf
                    <div class="grid gap-3 md:grid-cols-3">
                        <x-ui.select name="storefront_id" :label="__('commerce::bundle.col.shop')" :options="$shops" :selected="old('storefront_id', $editing?->storefront_id)" required />
                        <x-ui.field name="name_en" :label="__('commerce::bundle.field.name_en')" :value="old('name_en', $editing?->name_en)" maxlength="120" required />
                        <x-ui.field name="name_bn" :label="__('commerce::bundle.field.name_bn')" :value="old('name_bn', $editing?->name_bn)" maxlength="120" />
                    </div>
                    <label for="ta-items" class="block space-y-1 text-sm">
                        <span class="font-medium">{{ __('commerce::bundle.col.items') }}</span>
                        <textarea id="ta-items" name="items" rows="5" maxlength="2000" spellcheck="false" aria-describedby="items-hint" required
                                  class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 font-mono">{{ old('items', $editing?->items->map(fn ($i) => $i->product?->code.' '.rtrim(rtrim(\App\Core\Support\Money::round($i->qty, 4), '0'), '.'))->implode("\n")) }}</textarea>
                        <span id="items-hint" class="block text-xs text-(--color-ink-muted)">{{ __('commerce::bundle.field.items_hint', ['max' => \App\Modules\Commerce\Models\Bundle::MAX_ITEMS]) }}</span>
                        @error('items')<span class="block text-xs text-(--color-badge-danger-ink)">{{ $message }}</span>@enderror
                    </label>
                    <div class="flex flex-wrap items-end gap-4">
                        <x-ui.field name="sort" type="number" :label="__('commerce::bundle.field.sort')" :value="old('sort', $editing?->sort ?? 0)" min="0" max="9999" />
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $editing?->is_active ?? true))>
                            {{ __('commerce::bundle.on') }}
                        </label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::bundle.save') }}</x-ui.button>
                    </div>
                </form>
                @if ($editing)
                    <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('commerce.bundle.destroy', $editing) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::bundle.delete') }}</x-ui.button>
                    </form>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
