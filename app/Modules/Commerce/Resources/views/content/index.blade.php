{{-- ⭐ দোকানের নিজের পাতা — তালিকা আর ফর্ম ([[ContentPageController]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $address = fn ($p) => $p->is_published && $p->storefront ? route('commerce.storefront.page', [$p->storefront->public_id, $p->slug]) : null;
    $state = fn ($p) => ($p->is_published ? __('commerce::content.published') : __('commerce::content.draft')).($p->in_footer ? ' · '.__('commerce::content.in_footer') : '');
    $columns = [
        ['key' => 'title_en', 'label' => __('commerce::content.col.title'), 'width' => '14rem',
         'render' => fn ($p) => new HtmlString(e($p->title_en).($p->title_bn ? '<br><span class="text-xs text-(--color-ink-muted)">'.e($p->title_bn).'</span>' : ''))],
        ['key' => 'shop', 'label' => __('commerce::content.col.shop'), 'width' => '7rem', 'render' => fn ($p) => $p->storefront?->code],
        ['key' => 'slug', 'label' => __('commerce::content.col.address'), 'width' => '12rem', 'render' => fn ($p) => $address($p)
            ? new HtmlString('<a href="'.e($address($p)).'" class="underline" target="_blank" rel="noopener">/page/'.e($p->slug).'</a>')
            : '/page/'.$p->slug],
        ['key' => 'state', 'label' => __('commerce::content.col.state'), 'width' => '11rem', 'render' => $state],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($p) => CommerceRowMenu::menu((string) $p->title_en, $state($p), null, (string) $p->slug, [
        $canManage ? ['label' => __('commerce::content.edit'), 'icon' => 'edit', 'url' => route('commerce.content.index', ['edit' => $p->id])] : null,
        $address($p) ? ['label' => '/page/'.$p->slug, 'icon' => 'eye', 'url' => $address($p), 'blank' => true] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::content.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::content.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::content.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage)
            <section data-boxed aria-labelledby="content-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="content-form-h" class="font-semibold">{{ $editing ? __('commerce::content.edit_title', ['name' => $editing->title_en]) : __('commerce::content.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.content.save', $editing?->id) }}" class="space-y-3">
                    @csrf
                    <div class="grid gap-3 md:grid-cols-3">
                        <x-ui.select name="storefront_id" :label="__('commerce::content.col.shop')" :options="$shops" :selected="old('storefront_id', $editing?->storefront_id)" required />
                        <x-ui.field name="slug" :label="__('commerce::content.field.slug')" :value="old('slug', $editing?->slug)" maxlength="80" required spellcheck="false"
                                    :hint="__('commerce::content.field.slug_hint')" />
                        <x-ui.field name="sort" type="number" :label="__('commerce::content.field.sort')" :value="old('sort', $editing?->sort ?? 0)" min="0" max="9999" />
                        <x-ui.field name="title_en" :label="__('commerce::content.field.title_en')" :value="old('title_en', $editing?->title_en)" maxlength="160" required />
                        <x-ui.field name="title_bn" :label="__('commerce::content.field.title_bn')" :value="old('title_bn', $editing?->title_bn)" maxlength="160" />
                        <x-ui.field name="seo_description" :label="__('commerce::content.field.seo')" :value="old('seo_description', $editing?->seo_description)" maxlength="300" />
                    </div>
                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach (['body_en', 'body_bn'] as $body)
                            <label for="ta-{{ $body }}" class="block space-y-1 text-sm">
                                <span class="font-medium">{{ __('commerce::content.field.'.$body) }}</span>
                                <textarea id="ta-{{ $body }}" name="{{ $body }}" rows="10" maxlength="20000" aria-describedby="body-hint"
                                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2">{{ old($body, $editing?->{$body}) }}</textarea>
                                @error($body)<span class="block text-xs text-(--color-badge-danger-ink)">{{ $message }}</span>@enderror
                            </label>
                        @endforeach
                    </div>
                    <p id="body-hint" class="text-xs text-(--color-ink-muted)">{{ __('commerce::content.field.body_hint') }}</p>
                    <label for="ta-products" class="block space-y-1 text-sm">
                        <span class="font-medium">{{ __('commerce::content.field.products') }}</span>
                        <textarea id="ta-products" name="products" rows="3" maxlength="1000" spellcheck="false" aria-describedby="products-hint"
                                  class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 font-mono">{{ old('products', implode("\n", array_values($codes))) }}</textarea>
                        <span id="products-hint" class="block text-xs text-(--color-ink-muted)">{{ __('commerce::content.field.products_hint', ['max' => \App\Modules\Commerce\Models\ContentPage::MAX_PRODUCTS]) }}</span>
                        @error('products')<span class="block text-xs text-(--color-badge-danger-ink)">{{ $message }}</span>@enderror
                    </label>
                    <div class="flex flex-wrap items-end gap-4">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="is_published" value="0">
                            <input type="checkbox" name="is_published" value="1" class="size-4" @checked(old('is_published', $editing?->is_published ?? false))>
                            {{ __('commerce::content.published') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="in_footer" value="0">
                            <input type="checkbox" name="in_footer" value="1" class="size-4" @checked(old('in_footer', $editing?->in_footer ?? false))>
                            {{ __('commerce::content.in_footer') }}
                        </label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::content.save') }}</x-ui.button>
                    </div>
                </form>
                @if ($editing)
                    <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('commerce.content.destroy', $editing) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::content.delete') }}</x-ui.button>
                    </form>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
