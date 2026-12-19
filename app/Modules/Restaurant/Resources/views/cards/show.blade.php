{{--
    ⭐ একটা মেনু কার্ডের পদ — অংশ ধরে, দাম (ফাঁকা = পণ্যের দাম), "শেষ" (86) (মালিক, 17 ডিসেম্বর 2026; [[MenuCardController]])।
    house rules (CO, 19 ডিসেম্বর 2026): মাথায় "আরও" মেনু (সম্পাদনা, চালু/বন্ধ, সব কার্ড); পদের তালিকায় সারির "অ্যাকশন" মেনু
    (সম্পাদনা, শেষ/আবার আছে, সরানো); নিচে কয়েকটা ফাঁকা সারি — একসাথে অনেক পদ যোগ, "আরও সারি" চাপলে আরও 5টা।
    ⓘ Alpine নেই — CSP-নিরাপদ; পণ্য বাছা datalist দিয়ে, কোড ধরে খোঁজা।
--}}
@php
    use App\Core\Support\Money;
    use App\Core\Support\Ui;

    $money = fn ($v) => '৳'.Money::format((string) $v, 2);
    $more = array_values(array_filter([
        $canManage ? ['label' => __('restaurant::cards.edit'), 'url' => route('restaurant.card.edit', $card->id), 'icon' => 'edit'] : null,
        $canManage ? ['label' => $card->is_active ? __('restaurant::cards.turn_off') : __('restaurant::cards.turn_on'), 'url' => route('restaurant.card.toggle', $card->id), 'method' => 'POST',
            'tone' => $card->is_active ? 'danger' : null] : null,
        ['label' => __('restaurant::cards.back'), 'url' => route('restaurant.card.index')],
    ]));
    $rowMenu = fn ($i) => view('restaurant::partials.row-menu', ['items' => array_values(array_filter([
        $canManage ? ['label' => __('restaurant::cards.edit'), 'url' => route('restaurant.card.item.edit', $i->id), 'icon' => 'edit'] : null,
        $canServe ? ['label' => $i->is_available ? __('restaurant::cards.mark_sold_out') : __('restaurant::cards.mark_back_on'), 'url' => route('restaurant.card.item.availability', $i->id),
            'method' => 'POST', 'icon' => $i->is_available ? 'pause' : 'play'] : null,
        $canManage ? ['label' => __('restaurant::cards.remove'), 'url' => route('restaurant.card.item.remove', $i->id), 'method' => 'DELETE', 'tone' => 'danger', 'icon' => 'trash',
            'confirm' => __('restaurant::cards.remove_confirm')] : null,
    ]))]);
    $columns = [
        ['key' => 'section', 'label' => __('restaurant::cards.section'), 'width' => '9rem', 'render' => fn ($i) => $i->section ?? '—'],
        ['key' => 'dish', 'label' => __('restaurant::cards.dish'), 'width' => '16rem', 'render' => fn ($i) => new \Illuminate\Support\HtmlString(
            '<span data-card-item="'.e($i->product?->code).'" data-available="'.($i->is_available ? '1' : '0').'">'.e(($i->product?->code ?? '').' · '.($i->product?->name() ?? '')).'</span>')],
        ['key' => 'product_price', 'label' => __('restaurant::cards.product_price'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($i) => $money($i->product?->sale_price ?? 0)],
        ['key' => 'price', 'label' => __('restaurant::cards.price'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($i) => $money($i->effectivePrice())],
        ['key' => 'available', 'label' => __('restaurant::cards.available'), 'width' => '8rem', 'render' => fn ($i) => view('restaurant::partials.state-badge',
            $i->is_available ? ['tone' => 'success', 'text' => __('restaurant::cards.available')] : ['tone' => 'danger', 'text' => __('restaurant::cards.mark_sold_out')])],
    ];
    $subtitle = __('restaurant::cards.channel_'.$card->channel).' · '
        .collect(str_split((string) $card->days))->map(fn ($d) => __('restaurant::cards.day_'.$d))->implode(' ').' · '
        .($card->starts_at ? substr((string) $card->starts_at, 0, 5).'–'.substr((string) $card->ends_at, 0, 5) : __('restaurant::cards.all_day'));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $card->name() }}</x-slot:title>
    <x-slot:header>
        <x-ui.page-header :title="$card->code.' · '.$card->name()" :subtitle="$subtitle" :more="$more" />
    </x-slot:header>

    <div class="space-y-4" data-menu-card="{{ $card->code }}">
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <div data-boxed data-card-items class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.table :empty="__('restaurant::cards.no_items')" :rows="$items" :compact="Ui::compact()" :columns="$columns" :row-menu="$rowMenu" />
            <x-ui.list-totals :rows="$items" :columns="$columns" />
        </div>

        @if ($canManage)
            <form method="POST" action="{{ route('restaurant.card.item.add', $card->id) }}" data-card-add-item
                  class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <h2 class="text-sm font-semibold">{{ __('restaurant::cards.add_rows_title') }}</h2>
                <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('restaurant::cards.add_rows_lead') }}</p>
                <datalist id="card-products">
                    @foreach ($products as $p)
                        <option value="{{ $p->code }} · {{ $p->name() }}"></option>
                    @endforeach
                </datalist>
                <div class="space-y-2" data-add-rows="{{ $blankRows }}">
                    @for ($n = 0; $n < $blankRows; $n++)
                        <div class="grid items-start gap-2 sm:grid-cols-[2rem_minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]" data-add-row>
                            <span class="pt-2 text-end text-sm text-(--color-ink-muted)" aria-hidden="true">{{ $n + 1 }}</span>
                            <x-ui.field cell :id="'item-'.$n.'-product'" :name="'items['.$n.'][product]'" :error-key="'items.'.$n.'.product'" :label="__('restaurant::cards.dish')"
                                :value="old('items.'.$n.'.product')" list="card-products" maxlength="80" autocomplete="off" :placeholder="__('restaurant::cards.pick_product')" />
                            <x-ui.field cell :id="'item-'.$n.'-section'" :name="'items['.$n.'][section]'" :error-key="'items.'.$n.'.section'" :label="__('restaurant::cards.section')"
                                :value="old('items.'.$n.'.section')" maxlength="40" :placeholder="__('restaurant::cards.section')" />
                            <x-ui.field cell numeric type="number" :id="'item-'.$n.'-price'" :name="'items['.$n.'][price]'" :error-key="'items.'.$n.'.price'" :label="__('restaurant::cards.price')"
                                :value="old('items.'.$n.'.price')" min="0" step="0.01" :placeholder="__('restaurant::cards.price_hint')" />
                        </div>
                    @endfor
                </div>
                @error('items') <p class="mt-2 text-sm text-(--color-danger)" role="alert">{{ $message }}</p> @enderror
                <x-ui.form-actions :save="__('restaurant::cards.add_item')">
                    @if ($blankRows < \App\Modules\Restaurant\Http\Controllers\MenuCardController::MAX_ADD_ROWS)
                        <x-ui.button icon="plus" :href="route('restaurant.card.show', ['card' => $card->id, 'rows' => $blankRows + \App\Modules\Restaurant\Http\Controllers\MenuCardController::ADD_ROWS])" data-more-rows>{{ __('restaurant::cards.more_rows') }}</x-ui.button>
                    @endif
                </x-ui.form-actions>
            </form>
        @endif
    </div>
</x-layouts.app>
