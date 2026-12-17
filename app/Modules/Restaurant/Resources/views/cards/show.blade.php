{{--
    ⭐ একটা মেনু কার্ডের পদ — অংশ ধরে, দাম (ফাঁকা = পণ্যের দাম), "শেষ" (86) (মালিক, ১৭ ডিসেম্বর ২০২৬; [[MenuCardController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; পণ্য বাছা datalist দিয়ে, কোড ধরে খোঁজা।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $card->name() }}</x-slot:title>

    <div class="space-y-4" data-menu-card="{{ $card->code }}">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 data-page-title class="text-xl font-semibold">{{ $card->code }} · {{ $card->name() }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::cards.channel_'.$card->channel) }} ·
                    {{ collect(str_split($card->days))->map(fn ($d) => __('restaurant::cards.day_'.$d))->implode(' ') }} ·
                    {{ $card->starts_at ? substr($card->starts_at, 0, 5).'–'.substr((string) $card->ends_at, 0, 5) : __('restaurant::cards.all_day') }}</p>
            </div>
            <x-ui.button :href="route('restaurant.card.index')">{{ __('restaurant::cards.back') }}</x-ui.button>
        </div>

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($canManage)
            <form method="POST" action="{{ route('restaurant.card.item.add', $card->id) }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-card-add-item>
                @csrf
                <label class="flex flex-col gap-1 text-sm font-medium sm:col-span-2">{{ __('restaurant::cards.dish') }}
                    <input name="product" list="card-products" value="{{ old('product') }}" required maxlength="80" autocomplete="off" placeholder="{{ __('restaurant::cards.pick_product') }}" class="{{ $field }}">
                </label>
                <datalist id="card-products">
                    @foreach ($products as $p)
                        <option value="{{ $p->code }} · {{ $p->name() }}"></option>
                    @endforeach
                </datalist>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::cards.section') }}
                    <input name="section" value="{{ old('section') }}" maxlength="40" class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::cards.price') }}
                    <input name="price" type="number" min="0" step="0.01" value="{{ old('price') }}" placeholder="{{ __('restaurant::cards.price_hint') }}" class="{{ $field }} text-right">
                </label>
                <div class="sm:col-span-4"><x-ui.button type="submit" tone="primary">{{ __('restaurant::cards.add_item') }}</x-ui.button></div>
            </form>
            @foreach ($items as $i)
                <form id="item-{{ $i->id }}" method="POST" action="{{ route('restaurant.card.item.update', $i->id) }}">@csrf @method('PUT')</form>
            @endforeach
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-card-items>
            <div class="overflow-x-auto">
                <table class="{{ $canManage ? 'ui-grid is-dense' : 'ui-list' }} w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('restaurant::cards.section') }}</th>
                            <th>{{ __('restaurant::cards.dish') }}</th>
                            <th class="text-right">{{ __('restaurant::cards.product_price') }}</th>
                            <th class="text-right">{{ __('restaurant::cards.price') }}</th>
                            <th>{{ __('restaurant::cards.available') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $i)
                            <tr data-card-item="{{ $i->product?->code }}" data-available="{{ $i->is_available ? '1' : '0' }}">
                                @if ($canManage)
                                    <td><input form="item-{{ $i->id }}" name="section" value="{{ $i->section }}" maxlength="40" class="{{ $field }} w-32" aria-label="{{ __('restaurant::cards.section') }}"></td>
                                @else
                                    <td>{{ $i->section }}</td>
                                @endif
                                <td>{{ $i->product?->code }} · {{ $i->product?->name() }}</td>
                                <td class="text-right tabular-nums">{{ $money($i->product?->sale_price ?? 0) }}</td>
                                @if ($canManage)
                                    <td class="text-right"><input form="item-{{ $i->id }}" name="price" type="number" min="0" step="0.01" value="{{ $i->price !== null ? str_replace(',', '', \App\Core\Support\Money::quantity((string) $i->price, 2)) : '' }}" class="{{ $field }} w-28 text-right" aria-label="{{ __('restaurant::cards.price') }}"></td>
                                @else
                                    <td class="text-right tabular-nums font-semibold">{{ $money($i->effectivePrice()) }}</td>
                                @endif
                                <td><x-ui.badge :tone="$i->is_available ? 'success' : 'danger'">{{ $i->is_available ? __('restaurant::cards.available') : __('restaurant::cards.mark_sold_out') }}</x-ui.badge></td>
                                <td class="whitespace-nowrap">
                                    @if ($canServe)
                                        <form method="POST" action="{{ route('restaurant.card.item.availability', $i->id) }}" class="inline">
                                            @csrf
                                            <x-ui.button type="submit">{{ $i->is_available ? __('restaurant::cards.mark_sold_out') : __('restaurant::cards.mark_back_on') }}</x-ui.button>
                                        </form>
                                    @endif
                                    @if ($canManage)
                                        <x-ui.button type="submit" form="item-{{ $i->id }}" tone="primary">{{ __('restaurant::cards.save') }}</x-ui.button>
                                        <form method="POST" action="{{ route('restaurant.card.item.remove', $i->id) }}" class="inline">
                                            @csrf @method('DELETE')
                                            <x-ui.button type="submit" tone="danger">{{ __('restaurant::cards.remove') }}</x-ui.button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-3 text-center text-(--color-ink-muted)">{{ __('restaurant::cards.no_items') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
