{{-- ⭐ D6ঘ (28 Dec 2026) — Daraz/Shopify/WooCommerce জোড়া আর শেষ অর্ডারগুলো ([[MarketplaceController::index()]]); ⛔ চাবি কখনো ফেরত দেখানো নয় --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $canManage = auth()->user()?->can('commerce.shop.manage') ?? false;

    $state = fn ($l) => ($l->is_active ? __('commerce::marketplace.on') : __('commerce::marketplace.off'));
    $columns = [
        ['key' => 'name', 'label' => __('commerce::marketplace.name'), 'width' => '13rem',
         'render' => fn ($l) => new HtmlString(($canManage ? '<a href="'.e(route('commerce.marketplace.index', ['link' => $l->id])).'" class="underline">'.e($l->name).'</a>' : e($l->name))
             .'<br><span class="text-xs text-(--color-ink-muted)">'.e(__('commerce::marketplace.kind.'.$l->kind)).'</span>')],
        ['key' => 'shop', 'label' => __('commerce::marketplace.shop'), 'width' => '7rem', 'render' => fn ($l) => $l->storefront?->code],
        ['key' => 'customer', 'label' => __('commerce::marketplace.customer'), 'width' => '13rem', 'render' => fn ($l) => trim(($l->customer?->code ?? '').' · '.($l->customer?->nameWithPoint() ?? ''), ' ·')],
        ['key' => 'hook', 'label' => __('commerce::marketplace.hook'), 'width' => '16rem', 'wrap' => true,
         'render' => fn ($l) => $l->kind === 'daraz' ? __('commerce::marketplace.pulled')
             : ($canManage ? new HtmlString('<span class="break-all font-mono text-xs">'.e(route('api.commerce.marketplace.hook', $l->hook_token)).'</span>') : '—')],
        ['key' => 'state', 'label' => __('commerce::marketplace.state'), 'width' => '14rem', 'wrap' => true,
         'render' => fn ($l) => new HtmlString(e($state($l).' · '.__('commerce::marketplace.last_push').': '.($l->last_push_at?->format('d M H:i') ?? '—'))
             .($l->last_error ? '<span class="block text-(--color-badge-danger-ink)">'.e($l->last_error).'</span>' : ''))],
    ];
    $orderUrl = fn ($r) => $r->onlineOrder ? route('commerce.order.show', $r->onlineOrder) : null;
    $recentColumns = [
        ['key' => 'link', 'label' => __('commerce::marketplace.name'), 'width' => '12rem', 'render' => fn ($r) => $r->link?->name],
        ['key' => 'external_id', 'label' => __('commerce::marketplace.external'), 'width' => '12rem'],
        ['key' => 'state', 'label' => __('commerce::marketplace.state'), 'width' => '16rem', 'wrap' => true, 'render' => fn ($r) => $r->onlineOrder
            ? new HtmlString('<a href="'.e($orderUrl($r)).'" class="underline">'.e($r->onlineOrder->salesOrder?->document_no ?? '#'.$r->onlineOrder->id).'</a>')
            : new HtmlString('<span class="text-(--color-badge-danger-ink)">'.e(__('commerce::marketplace.refused').': '.$r->reason).'</span>')],
        ['key' => 'created_at', 'label' => __('commerce::marketplace.when'), 'width' => '8rem', 'render' => fn ($r) => $r->created_at?->format('d M H:i')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($l) => CommerceRowMenu::menu((string) $l->name, $state($l), null, (string) $l->name, [
        $canManage ? ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('commerce.marketplace.index', ['link' => $l->id])] : null,
    ]);
    $recentMenu = fn ($r) => CommerceRowMenu::menu((string) $r->external_id, $r->onlineOrder ? (string) ($r->onlineOrder->salesOrder?->document_no ?? '') : __('commerce::marketplace.refused'),
        $orderUrl($r), $r->onlineOrder?->salesOrder?->document_no);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::marketplace.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::marketplace.note') }}</p>
        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::marketplace.title')" :count="(string) $links->count()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::marketplace.none')" :rows="$links" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$links" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage)
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 text-sm font-semibold">{{ $edit ? __('commerce::marketplace.edit', ['name' => $edit->name]) : __('commerce::marketplace.add') }}</h2>
                <form method="POST" action="{{ route('commerce.marketplace.save') }}" class="space-y-3">
                    @csrf
                    @if ($edit)<input type="hidden" name="id" value="{{ $edit->id }}">@endif
                    <div class="grid gap-3 md:grid-cols-2">
                        @if ($edit)
                            <p class="text-sm">{{ __('commerce::marketplace.kind.'.$edit->kind) }}</p>
                        @else
                            <x-ui.select name="kind" :label="__('commerce::marketplace.kind_label')" :selected="old('kind', 'daraz')" required
                                         :options="collect(\App\Modules\Commerce\Models\MarketplaceLink::KINDS)->mapWithKeys(fn ($k) => [$k => __('commerce::marketplace.kind.'.$k)])->all()" />
                        @endif
                        <x-ui.field name="name" :label="__('commerce::marketplace.name')" :value="old('name', $edit?->name)" required maxlength="80" />
                        <x-ui.select name="storefront_id" :label="__('commerce::marketplace.shop')" :selected="old('storefront_id', $edit?->storefront_id)" required :options="$shops"
                                     :hint="__('commerce::marketplace.shop_hint')" />
                        <x-ui.field name="customer_code" :label="__('commerce::marketplace.customer')" :value="old('customer_code', $edit?->customer?->code)" required maxlength="40"
                                    :hint="__('commerce::marketplace.customer_hint')" />
                    </div>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::marketplace.keys_note') }}</p>
                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach (\App\Modules\Commerce\Models\MarketplaceLink::FIELDS as $kind => $fields)
                            @if (! $edit || $edit->kind === $kind)
                                @foreach ($fields as $f)
                                    @php($plain = in_array($f, \App\Modules\Commerce\Models\MarketplaceLink::PLAIN, true))
                                    <x-ui.field :name="'cred['.$f.']'" :type="$plain ? 'text' : 'password'" autocomplete="off" maxlength="2000"
                                                :label="__('commerce::marketplace.kind.'.$kind).' · '.__('commerce::marketplace.field.'.$f)"
                                                :value="$plain ? ($edit?->credentials[$f] ?? null) : null" />
                                @endforeach
                            @endif
                        @endforeach
                    </div>
                    <div class="flex flex-wrap gap-4 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($edit?->is_active ?? true)> {{ __('commerce::marketplace.on') }}</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="push_stock" value="1" @checked($edit?->push_stock ?? true)> {{ __('commerce::marketplace.push_stock') }}</label>
                    </div>
                    <x-ui.button type="submit" tone="primary">{{ __('commerce::marketplace.save') }}</x-ui.button>
                </form>
            </section>
        @endif

        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::marketplace.recent')" :count="(string) $recent->count()" :columns="$recentColumns" />
            <x-ui.table :row-menu="$recentMenu" :empty="__('commerce::marketplace.none_orders')" :rows="$recent" :compact="\App\Core\Support\Ui::compact()" :columns="$recentColumns" />
            <x-ui.list-totals :rows="$recent" />
        </div>
    </div>
</x-layouts.app>
