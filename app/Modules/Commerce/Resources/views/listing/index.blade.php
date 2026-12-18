{{--
    ⭐ অনলাইন পণ্য — কোন পণ্য কোন দোকানে, আর ক্রেতা কী দেখবে (ডিজিটাল কমার্স D1, নমুনার পর্দা ৪, মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)।

    ⓘ দাম আর বিক্রয়যোগ্য মজুদ ShopShelf থেকে: দাম দোকানের দামের তালিকার, মজুদ = দোকানের গুদামের মাল − অন্য অর্ডারে ধরা।
    ⛔ দাম না থাকলে "দাম নেই" — পণ্যের নিজের দামে নামে না।
--}}
@php
    $canManage = auth()->user()?->can('commerce.listing.manage') ?? false;
    $money = fn ($v) => $v === null ? '—' : \App\Core\Support\Money::format($v);
    $stateTone = [
        'on_sale' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'low' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
        'sold_out' => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)',
        'sold_out_hidden' => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)',
        'no_price' => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)',
    ];
    $quiet = 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)';
    $link = fn (string $href, string $text) => '<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e($href).'">'.e($text).'</a>';
    $name = fn ($p) => app()->getLocale() === 'bn' && filled($p->name_bn) ? $p->name_bn : $p->name_en;

    $columns = [
        ['key' => 'code', 'label' => __('commerce::listing.field.code'), 'width' => '8rem', 'render' => fn ($p) => $p->code],
        ['key' => 'name', 'label' => __('commerce::listing.field.product'), 'render' => fn ($p) => $name($p)],
        ['key' => 'price', 'label' => __('commerce::listing.field.price'), 'numeric' => true, 'width' => '9rem',
         'render' => fn ($p) => $money($lines[$p->id]->price ?? null)],
        ['key' => 'sellable', 'label' => __('commerce::listing.field.sellable'), 'numeric' => true, 'width' => '8rem',
         'render' => fn ($p) => isset($lines[$p->id]) ? \App\Core\Support\Money::format($lines[$p->id]->sellable) : '—'],
        ['key' => 'state', 'label' => __('commerce::listing.field.state'), 'width' => '11rem',
         'render' => function ($p) use ($lines, $stateTone, $quiet) {
             $state = $lines[$p->id]->state->value ?? null;

             return $state === null ? '—' : new \Illuminate\Support\HtmlString('<span class="rounded-full px-2 py-0.5 text-xs font-semibold '
                 .($stateTone[$state] ?? $quiet).'">'.e(__('commerce::listing.state.'.$state)).'</span>');
         }],
        ['key' => 'page', 'label' => __('commerce::listing.field.page'), 'width' => '10rem',
         'render' => fn ($p) => new \Illuminate\Support\HtmlString($link(route('commerce.listing.page.edit', $p), isset($pages[$p->id]) ? '/'.$pages[$p->id] : __('commerce::listing.page_write')))],
    ];

    if ($canManage && $shop) {
        $columns[] = ['key' => 'act', 'label' => __('commerce::listing.field.online'), 'width' => '10rem',
         'render' => function ($p) use ($listed, $shop) {
             $row = $listed->get($p->id);

             if ($row === null) {
                 return new \Illuminate\Support\HtmlString('<form method="POST" action="'.e(route('commerce.listing.store')).'">'.\Illuminate\Support\Facades\Blade::render('@csrf')
                     .'<input type="hidden" name="storefront_id" value="'.e((string) $shop->id).'"><input type="hidden" name="product_id" value="'.e((string) $p->id).'">'
                     .'<button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">'.e(__('commerce::listing.list')).'</button></form>');
             }

             return new \Illuminate\Support\HtmlString('<form method="POST" action="'.e(route('commerce.listing.update', $row)).'">'.\Illuminate\Support\Facades\Blade::render('@csrf').method_field('PUT')
                 .'<input type="hidden" name="published" value="'.($row->published ? '0' : '1').'">'
                 .'<input type="hidden" name="publish_from" value="'.e((string) $row->publish_from?->format('Y-m-d H:i:s')).'">'
                 .'<input type="hidden" name="publish_to" value="'.e((string) $row->publish_to?->format('Y-m-d H:i:s')).'">'
                 .'<button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">'
                 .e($row->published ? __('commerce::listing.unpublish') : __('commerce::listing.publish')).'</button></form>');
         }];
        // ⭐ E9 — অর্ডারপ্রতি কম আর বেশির সীমা ([[OrderLimitController]]); খালি = সীমা নেই
        $columns[] = ['key' => 'limits', 'label' => __('commerce::limits.column'), 'width' => '15rem',
         'render' => function ($p) use ($listed) {
             $row = $listed->get($p->id);

             if ($row === null) {
                 return '—';
             }

             $box = fn (string $name, $value, string $label) => '<input type="number" name="'.$name.'" value="'.e($value === null ? '' : \App\Modules\Commerce\Services\OrderLimits::show($value)).'"'
                 .' min="0" step="any" inputmode="decimal" aria-label="'.e($label).'" placeholder="'.e($label).'"'
                 .' class="w-16 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-1 py-0.5 text-end tabular-nums">';

             return new \Illuminate\Support\HtmlString('<form method="POST" class="flex items-center gap-1" action="'.e(route('commerce.listing.limits', $row)).'">'.csrf_field().method_field('PUT')
                 .$box('min_qty', $row->min_qty, __('commerce::limits.min')).$box('max_qty', $row->max_qty, __('commerce::limits.max'))
                 .'<button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">'.e(__('commerce::limits.save')).'</button></form>');
         }];
    }
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::menu.online_products') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    @if ($shop === null)
        <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-sm">
            <p class="mb-3">{{ __('commerce::listing.no_shop') }}</p>
            @can('commerce.shop.manage')
                <x-ui.button tone="primary" icon="plus" :href="route('commerce.shop.create')">{{ __('commerce::shop.new') }}</x-ui.button>
            @endcan
        </div>
    @else
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('commerce::menu.online_products')"
                    :count="trans_choice('commerce::listing.count', $products->total(), ['count' => $products->total()])"
                    :columns="$columns"
                    :search-placeholder="__('commerce::listing.search')"
                    view>
                    <x-slot:actions>
                        <label class="flex items-center gap-2 text-sm">
                            <span>{{ __('commerce::listing.field.shop') }}</span>
                            <select name="shop" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
                                @foreach ($shops as $one)
                                    <option value="{{ $one->id }}" @selected($one->id === $shop->id)>{{ $one->code }} · {{ $one->name() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <span>{{ __('commerce::listing.field.show') }}</span>
                            <select name="only" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
                                <option value="" @selected(! $only)>{{ __('commerce::listing.only.all') }}</option>
                                <option value="listed" @selected($only === 'listed')>{{ __('commerce::listing.only.listed') }}</option>
                                <option value="not_listed" @selected($only === 'not_listed')>{{ __('commerce::listing.only.not_listed') }}</option>
                            </select>
                        </label>
                        {{-- ⓘ CSP-তে inline onchange চলে না — তাই বাছাইয়ের পরে একটা বোতাম --}}
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::listing.show_button') }}</x-ui.button>
                    </x-slot:actions>
                </x-ui.toolbar>
            </form>

            <x-ui.table
                :compact="\App\Core\Support\Ui::compact()"
                :empty="$q ? __('core.empty.no_results') : __('commerce::listing.none')"
                :rows="$products"
                :columns="$columns" />

            <x-ui.list-totals :rows="$products" />
            <x-ui.pager :rows="$products" />
        </div>
    @endif
</x-layouts.app>
