{{--
    ⭐ একটা অর্ডার — পদ (কোর্স ধরে), রান্নাঘরে পাঠানো, সরানো, টেবিল বদল, বিলে তোলা, বাতিল (মালিক, ১৭ ডিসেম্বর ২০২৬; [[OrderController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; পদ বাছা datalist দিয়ে (কার্ড থাকলে কার্ডের পদ, নাহলে পণ্য)।
--}}
@php
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal';
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $open = $order->status === \App\Modules\Restaurant\Models\RestOrder::OPEN;
    $courses = $order->lines->whereNull('voided_at')->whereNull('fired_at')->pluck('course')->unique()->sort()->values();
    $columns = [
        ['key' => 'course', 'label' => __('restaurant::orders.course'), 'numeric' => true, 'width' => '5rem'],
        ['key' => 'dish', 'label' => __('restaurant::orders.dish'), 'width' => '16rem', 'wrap' => true,
         'render' => fn ($l) => new \Illuminate\Support\HtmlString('<span class="'.($l->voided_at ? 'line-through text-(--color-ink-muted)' : '').'">'.e((string) $l->product?->name()).'</span>'
            .($l->note ? '<span class="block text-xs">'.e($l->note).'</span>' : '')
            .($l->voided_at ? '<span class="block text-xs">'.e(__('restaurant::orders.void_note', ['reason' => $l->void_reason])).'</span>' : ''))],
        ['key' => 'qty', 'label' => __('restaurant::orders.qty'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($l) => \App\Core\Support\Money::quantity((string) $l->qty, 3)],
        ['key' => 'rate', 'label' => __('restaurant::orders.rate'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($l) => $money($l->rate)],
        ['key' => 'amount', 'label' => __('restaurant::orders.amount'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($l) => $money($l->amount())],
        ['key' => 'kitchen', 'label' => __('restaurant::orders.kitchen'), 'width' => '8rem',
         'render' => fn ($l) => $l->fired_at ? __('restaurant::orders.sent_at', ['time' => $l->fired_at->format('H:i')]) : __('restaurant::orders.not_sent')],
        // ⓘ রান্নাঘরে যাওয়া পদ সরাতে কারণ লাগে — লেখার ঘর সারিতেই; মেনু এখানে নিয়ে আসে
        ['key' => 'void', 'label' => __('restaurant::orders.void_reason'), 'width' => '14rem',
         'render' => fn ($l) => $open && $canManage && $canVoid && $l->fired_at && ! $l->voided_at ? view('restaurant::orders._void', ['l' => $l]) : ''],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $order->order_no }}</x-slot:title>

    <x-ui.page-header :more="\App\Modules\Restaurant\Support\RestaurantRowMenu::orderMore($order)"
        :title="$order->order_no.' · '.__('restaurant::orders.kind_'.$order->kind).($order->table ? ' · '.$order->table->label() : '')"
        :subtitle="collect([__('restaurant::service.guests', ['n' => $order->covers]), $order->guest_name, $order->guest_phone, $order->waiter?->name, $order->card?->name() ?? '—',
            __('restaurant::orders.status_'.$order->status), $order->invoice ? __('restaurant::orders.bill_no').' '.$order->invoice->document_no : null])->filter()->implode(' · ')" />

    <div class="space-y-4" data-rest-order="{{ $order->order_no }}" data-status="{{ $order->status }}">
        @if ($order->delivery_address)<p class="text-sm">{{ __('restaurant::orders.address') }}: {{ $order->delivery_address }}</p>@endif

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($open && $canManage)
            <form method="POST" action="{{ route('restaurant.order.line.add', $order->id) }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-6" data-order-add>
                @csrf
                <div class="sm:col-span-3"><x-ui.field name="product" list="order-dishes" required maxlength="120" autocomplete="off" :placeholder="__('restaurant::orders.pick_dish')" :label="__('restaurant::orders.dish')" /></div>
                <datalist id="order-dishes">
                    @foreach ($items as $i)
                        @if ($i->is_available && $i->product)
                            <option value="{{ $i->product->code }} · {{ $i->product->name() }}">{{ $i->section }} · {{ $money($i->effectivePrice()) }}</option>
                        @endif
                    @endforeach
                    @foreach ($products as $p)
                        <option value="{{ $p->code }} · {{ $p->name() }}"></option>
                    @endforeach
                </datalist>
                <x-ui.field name="qty" type="number" min="0.5" step="0.5" value="1" required numeric :label="__('restaurant::orders.qty')" />
                <x-ui.field name="course" type="number" min="1" max="9" value="1" numeric :label="__('restaurant::orders.course')" />
                <x-ui.field name="note" maxlength="120" :label="__('restaurant::orders.note')" />
                <div class="sm:col-span-6"><x-ui.button type="submit" tone="primary">{{ __('restaurant::orders.add_btn') }}</x-ui.button></div>
            </form>

            {{-- ⭐ মেনু কার্ডের পদ টাইল হিসেবে — এক চাপে ১টা যোগ, নাম আর দামসহ, ভাগ ধরে (গভীর অডিট, ২১ ডিসেম্বর ২০২৬: ওয়েটারকে
                 কোড টাইপ করতে হত)। ⓘ পরিমাণ/কোর্স/নোট বদলাতে ওপরের ফর্ম। --}}
            @php($tiles = $items->filter(fn ($i) => $i->is_available && $i->product)->groupBy(fn ($i) => $i->section ?: '—'))
            @if ($tiles->isNotEmpty())
                <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-order-tiles>
                    <h2 class="mb-2 font-semibold">{{ __('restaurant::orders.tiles_h') }}</h2>
                    @foreach ($tiles as $section => $group)
                        <h3 class="mt-3 mb-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">{{ $section }}</h3>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-6">
                            @foreach ($group as $i)
                                <form method="POST" action="{{ route('restaurant.order.line.add', $order->id) }}">
                                    @csrf
                                    <input type="hidden" name="product" value="{{ $i->product->code }}">
                                    <input type="hidden" name="qty" value="1">
                                    <input type="hidden" name="course" value="1">
                                    <button type="submit" class="flex min-h-16 w-full flex-col items-start justify-between rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 text-start text-sm transition-colors hover:bg-(--color-surface-hover)" data-order-tile="{{ $i->product->code }}">
                                        <span class="font-medium leading-tight">{{ $i->product->name() }}</span>
                                        <span class="tabular-nums font-semibold text-(--color-brand-600)">{{ $money($i->effectivePrice()) }}</span>
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    @endforeach
                </section>
            @endif
        @endif

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
        <div data-boxed data-order-lines class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::orders.lines_h')" :count="(string) $lines->total()" :columns="$columns" :search="false"
                    :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['time', 'recent'])" :facets="$filters" />
            </form>
            <x-ui.table :empty="__('restaurant::orders.none')" :rows="$lines" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="['amount' => $order->total()]"
                        :row-attributes="fn ($l) => ['data-order-line' => $l->product?->code, 'data-fired' => $l->fired_at ? '1' : '0', 'data-voided' => $l->voided_at ? '1' : '0']"
                        :row-menu="fn ($l) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::orderLine($order, $l, $canManage, $canVoid)])" />
            <x-ui.list-totals :rows="$lines" :totals="[['label' => __('restaurant::orders.total'), 'value' => $money($order->total()), 'tone' => 'ok']]" />
            <x-ui.pager :rows="$lines" />
            <p class="px-4 pb-3 text-right text-lg font-bold tabular-nums" data-order-total>{{ __('restaurant::orders.total') }}: {{ $money($order->total()) }}</p>
        </div>
        </x-ui.filter-layout>

        @if ($open && $canManage)
            <section class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-order-actions>
                <form method="POST" action="{{ route('restaurant.order.fire', $order->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="warning">{{ __('restaurant::orders.fire_all') }}</x-ui.button>
                </form>
                @if ($courses->count() > 1)
                    @foreach ($courses as $c)
                        <form method="POST" action="{{ route('restaurant.order.fire', $order->id) }}">
                            @csrf
                            <input type="hidden" name="course" value="{{ $c }}">
                            <x-ui.button type="submit">{{ __('restaurant::orders.fire_course', ['n' => $c]) }}</x-ui.button>
                        </form>
                    @endforeach
                @endif
                @if ($order->kind === 'dine_in')
                    <form method="POST" action="{{ route('restaurant.order.move', $order->id) }}" class="flex items-end gap-2">
                        @csrf
                        <x-ui.select name="table_id" :label="__('restaurant::orders.move')"
                            :options="$freeTables->reject(fn ($t) => $t->id === $order->table_id)->mapWithKeys(fn ($t) => [$t->id => $t->label()])->all()" />
                        <x-ui.button type="submit">{{ __('restaurant::orders.move') }}</x-ui.button>
                    </form>
                @endif
                <form method="POST" action="{{ route('restaurant.order.bill', $order->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="success">{{ __('restaurant::orders.bill_btn') }}</x-ui.button>
                </form>
                <form id="order-cancel" method="POST" action="{{ route('restaurant.order.cancel', $order->id) }}" class="ml-auto flex items-end gap-2">
                    @csrf
                    <x-ui.field name="reason" required maxlength="300" :placeholder="__('restaurant::orders.cancel_reason')" :label="__('restaurant::orders.cancel_reason')" />
                    <x-ui.button type="submit" tone="danger">{{ __('restaurant::orders.cancel') }}</x-ui.button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
