{{-- ⭐ গ্যাপ ১৩ — প্রতিষ্ঠানের নিজের ক্যাটালগ ([[TradeCatalogController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::trade_catalog.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::trade_catalog.intro') }}</p>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::trade_catalog.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::trade_catalog.col.shop') }}</th>
                            <th scope="col">{{ __('commerce::trade_catalog.col.customer') }}</th>
                            <th scope="col">{{ __('commerce::trade_catalog.col.list') }}</th>
                            <th scope="col">{{ __('commerce::trade_catalog.col.scope') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::trade_catalog.col.items') }}</th>
                            <th scope="col">{{ __('commerce::trade_catalog.col.state') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::trade_catalog.edit') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $c)
                            <tr>
                                <td>{{ $c->storefront?->code }}</td>
                                <td>{{ $c->customer?->code }} · {{ $c->customer?->nameWithPoint() }}</td>
                                <td>{{ $c->priceList?->code ?? __('commerce::trade_catalog.shop_list') }}</td>
                                <td>{{ $c->only_listed ? __('commerce::trade_catalog.only_listed') : __('commerce::trade_catalog.whole_shop') }}</td>
                                <td class="text-right tabular-nums">{{ $c->items_count }}</td>
                                <td>{{ $c->is_active ? __('commerce::trade_catalog.active') : __('commerce::trade_catalog.stopped_state') }}</td>
                                @if ($canManage)
                                    <td><a href="{{ route('commerce.trade_catalog.index', ['edit' => $c->id]) }}" class="underline">{{ __('commerce::trade_catalog.edit') }}</a></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $rows->links() }}
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>

        @if ($canManage)
            <section data-boxed aria-labelledby="catalog-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="catalog-form-h" class="font-semibold">{{ $editing ? __('commerce::trade_catalog.edit_title') : __('commerce::trade_catalog.new_title') }}</h2>
                @if ($shops->isEmpty())
                    <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::trade_catalog.no_trade_shop') }}</p>
                @else
                    <form method="POST" action="{{ route('commerce.trade_catalog.store') }}" class="space-y-3">
                        @csrf
                        <div class="grid gap-3 md:grid-cols-3">
                            <x-ui.select name="storefront_id" :label="__('commerce::trade_catalog.col.shop')" :options="$shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()"
                                         :selected="old('storefront_id', $editing?->storefront_id)" required />
                            <x-ui.field name="customer_code" :label="__('commerce::trade_catalog.field.customer_code')" :value="old('customer_code', $editing?->customer?->code)" maxlength="40" required spellcheck="false"
                                        :hint="$editing ? $editing->customer?->nameWithPoint() : null" />
                            <x-ui.select name="price_list_id" :label="__('commerce::trade_catalog.col.list')"
                                         :options="['' => __('commerce::trade_catalog.shop_list')] + $lists->mapWithKeys(fn ($l) => [$l->id => $l->code.' · '.$l->name_en])->all()"
                                         :selected="old('price_list_id', $editing?->price_list_id)" />
                        </div>
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="only_listed" value="0">
                            <input type="checkbox" name="only_listed" value="1" class="size-4" @checked(old('only_listed', $editing?->only_listed ?? false))>
                            {{ __('commerce::trade_catalog.field.only_listed') }}
                        </label>
                        <label class="block text-sm">
                            <span class="mb-1 block font-medium">{{ __('commerce::trade_catalog.field.codes') }}</span>
                            <textarea name="codes" rows="6" spellcheck="false" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 font-mono text-sm">{{ old('codes', $codes) }}</textarea>
                            <span class="mt-1 block text-xs text-(--color-ink-muted)">{{ __('commerce::trade_catalog.field.codes_hint') }}</span>
                        </label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::trade_catalog.save') }}</x-ui.button>
                    </form>
                    @if ($editing && $editing->is_active)
                        <form method="POST" action="{{ route('commerce.trade_catalog.destroy', $editing) }}">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" tone="secondary">{{ __('commerce::trade_catalog.stop') }}</x-ui.button>
                        </form>
                    @endif
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
