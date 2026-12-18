{{-- ⭐ D6ঘ (28 Dec 2026) — Daraz/Shopify/WooCommerce জোড়া আর শেষ অর্ডারগুলো ([[MarketplaceController::index()]]); ⛔ চাবি কখনো ফেরত দেখানো নয় --}}
@php($canManage = auth()->user()?->can('commerce.shop.manage') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::marketplace.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('commerce::marketplace.note') }}</p>
            @if ($links->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::marketplace.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::marketplace.name') }}</th>
                            <th scope="col">{{ __('commerce::marketplace.shop') }}</th>
                            <th scope="col">{{ __('commerce::marketplace.customer') }}</th>
                            <th scope="col">{{ __('commerce::marketplace.hook') }}</th>
                            <th scope="col">{{ __('commerce::marketplace.state') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($links as $l)
                            <tr>
                                <td>
                                    @if ($canManage)<a href="{{ route('commerce.marketplace.index', ['link' => $l->id]) }}" class="underline">{{ $l->name }}</a>@else{{ $l->name }}@endif
                                    <br><span class="text-xs text-(--color-ink-muted)">{{ __('commerce::marketplace.kind.'.$l->kind) }}</span>
                                </td>
                                <td>{{ $l->storefront?->code }}</td>
                                <td>{{ $l->customer?->code }} · {{ $l->customer?->nameWithPoint() }}</td>
                                <td class="text-xs">
                                    @if ($l->kind === 'daraz')
                                        {{ __('commerce::marketplace.pulled') }}
                                    @elseif ($canManage)
                                        <span class="break-all font-mono">{{ route('api.commerce.marketplace.hook', $l->hook_token) }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-xs">
                                    {{ $l->is_active ? __('commerce::marketplace.on') : __('commerce::marketplace.off') }}
                                    · {{ __('commerce::marketplace.last_push') }}: {{ $l->last_push_at?->format('d M H:i') ?? '—' }}
                                    @if ($l->last_error)<span class="block text-(--color-badge-danger-ink)">{{ $l->last_error }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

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

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-sm font-semibold">{{ __('commerce::marketplace.recent') }}</h2>
            @if ($recent->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::marketplace.none_orders') }}</p>
            @else
                <table class="ui-list">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::marketplace.name') }}</th>
                            <th scope="col">{{ __('commerce::marketplace.external') }}</th>
                            <th scope="col">{{ __('commerce::marketplace.state') }}</th>
                            <th scope="col">{{ __('commerce::marketplace.when') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $r)
                            <tr>
                                <td>{{ $r->link?->name }}</td>
                                <td class="font-mono text-xs">{{ $r->external_id }}</td>
                                <td>
                                    @if ($r->onlineOrder)
                                        <a href="{{ route('commerce.order.show', $r->onlineOrder) }}" class="underline">{{ $r->onlineOrder->salesOrder?->document_no ?? '#'.$r->onlineOrder->id }}</a>
                                    @else
                                        <span class="text-(--color-badge-danger-ink)">{{ __('commerce::marketplace.refused') }}: {{ $r->reason }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-xs">{{ $r->created_at?->format('d M H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.app>
