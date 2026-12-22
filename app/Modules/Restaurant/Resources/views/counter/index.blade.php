{{--
    ⭐ রেস্টুরেন্টের নিজের কাউন্টার — বাঁয়ে টেবিল, মাঝে মেনুর পদ, ডানে অর্ডার (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৪ ক; [[CounterController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; প্রতিটা বোতাম অর্ডারের পুরনো পথে যায় (`to=counter`), কাজ সেরে এখানেই ফেরে।
--}}
@php
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $tones = \App\Modules\Restaurant\Services\FloorBoard::TONES;
    $open = $order !== null && $order->status === \App\Modules\Restaurant\Models\RestOrder::OPEN;
    $live = $order?->lines->whereNull('voided_at') ?? collect();
    $waiting = $live->whereNull('fired_at')->count();
    $pane = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::counter.title') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::counter.title')" :subtitle="__('restaurant::counter.lead')" />

    <div class="space-y-3" data-rest-counter>
        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <div class="grid gap-3 lg:grid-cols-[17rem_minmax(0,1fr)_22rem]">
            {{-- ── বাঁয়ে: টেবিলের ছক আর টেবিল-ছাড়া চলতি অর্ডার ── --}}
            <section class="{{ $pane }} space-y-3" data-counter-tables aria-label="{{ __('restaurant::counter.tables_h') }}">
                <h2 class="font-semibold">{{ __('restaurant::counter.tables_h') }}</h2>
                <div class="grid grid-cols-3 gap-2">
                    @forelse ($tables as $t)
                        @php($state = $states[$t->id] ?? \App\Modules\Restaurant\Services\FloorBoard::FREE)
                        @php($sitting = $seated[$t->id] ?? null)
                        @if ($sitting !== null)
                            <a href="{{ route('restaurant.counter', ['order' => $sitting->id]) }}" data-counter-table="{{ $t->code }}" data-state="{{ $state }}"
                               @class(['flex min-h-14 flex-col justify-between rounded-(--radius-field) border p-2 text-sm', 'border-(--color-brand-600) ring-2 ring-(--color-brand-600)' => $order?->id === $sitting->id, 'border-(--color-border)' => $order?->id !== $sitting->id])>
                                <span class="font-semibold">{{ $t->label() }}</span>
                                <x-ui.badge :tone="$tones[$state] ?? 'draft'">{{ __('restaurant::tables.state_'.$state) }}</x-ui.badge>
                            </a>
                        @elseif ($canManage)
                            <form method="POST" action="{{ route('restaurant.order.store') }}">
                                @csrf
                                <input type="hidden" name="to" value="counter">
                                <input type="hidden" name="kind" value="dine_in">
                                <input type="hidden" name="table_id" value="{{ $t->id }}">
                                <button type="submit" data-counter-table="{{ $t->code }}" data-state="{{ $state }}"
                                        class="flex min-h-14 w-full flex-col items-start justify-between rounded-(--radius-field) border border-(--color-border) p-2 text-start text-sm hover:bg-(--color-surface-hover)">
                                    <span class="font-semibold">{{ $t->label() }}</span>
                                    <x-ui.badge :tone="$tones[$state] ?? 'draft'">{{ __('restaurant::tables.state_'.$state) }}</x-ui.badge>
                                </button>
                            </form>
                        @else
                            <div class="flex min-h-14 flex-col justify-between rounded-(--radius-field) border border-(--color-border) p-2 text-sm" data-counter-table="{{ $t->code }}" data-state="{{ $state }}">
                                <span class="font-semibold">{{ $t->label() }}</span>
                                <x-ui.badge :tone="$tones[$state] ?? 'draft'">{{ __('restaurant::tables.state_'.$state) }}</x-ui.badge>
                            </div>
                        @endif
                    @empty
                        <p class="col-span-3 text-sm text-(--color-ink-muted)">{{ __('restaurant::counter.no_tables') }}</p>
                    @endforelse
                </div>

                @if ($canManage)
                    <form method="POST" action="{{ route('restaurant.order.store') }}">
                        @csrf
                        <input type="hidden" name="to" value="counter">
                        <input type="hidden" name="kind" value="takeaway">
                        <x-ui.button type="submit" icon="plus" class="w-full" data-counter-takeaway>{{ __('restaurant::counter.takeaway') }}</x-ui.button>
                    </form>
                @endif

                @if ($loose->isNotEmpty())
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">{{ __('restaurant::counter.loose_h') }}</h3>
                    <ul class="space-y-1 text-sm">
                        @foreach ($loose as $o)
                            <li><a href="{{ route('restaurant.counter', ['order' => $o->id]) }}" data-counter-loose="{{ $o->order_no }}"
                                   @class(['block rounded-(--radius-field) px-2 py-1 hover:bg-(--color-surface-hover)', 'font-semibold text-(--color-brand-600)' => $order?->id === $o->id])>
                                {{ $o->order_no }} · {{ __('restaurant::orders.kind_'.$o->kind) }}{{ $o->guest_name ? ' · '.$o->guest_name : '' }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- ── মাঝে: মেনুর পদ, এক চাপে ১টা ── --}}
            <section class="{{ $pane }}" data-counter-tiles aria-label="{{ __('restaurant::orders.tiles_h') }}">
                @if ($order === null)
                    <p class="text-sm text-(--color-ink-muted)" data-counter-pick>{{ __('restaurant::counter.pick_first') }}</p>
                @elseif (! $open)
                    <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::counter.not_open', ['status' => __('restaurant::orders.status_'.$order->status)]) }}</p>
                @elseif ($tiles->isEmpty())
                    <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::counter.no_card') }}
                        <a class="font-semibold text-(--color-brand-600) underline" href="{{ route('restaurant.order.show', $order->id) }}">{{ __('restaurant::counter.open_order') }}</a></p>
                @else
                    <h2 class="mb-2 font-semibold">{{ __('restaurant::orders.tiles_h') }}</h2>
                    @foreach ($tiles as $section => $group)
                        <h3 class="mt-3 mb-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">{{ $section }}</h3>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4">
                            @foreach ($group as $i)
                                <form method="POST" action="{{ route('restaurant.order.line.add', $order->id) }}">
                                    @csrf
                                    <input type="hidden" name="to" value="counter">
                                    <input type="hidden" name="product" value="{{ $i->product->code }}">
                                    <input type="hidden" name="qty" value="1">
                                    <input type="hidden" name="course" value="1">
                                    <button type="submit" @disabled(! $canManage) data-counter-tile="{{ $i->product->code }}"
                                            class="flex min-h-16 w-full flex-col items-start justify-between rounded-(--radius-field) border border-(--color-border) p-2 text-start text-sm transition-colors hover:bg-(--color-surface-hover)">
                                        <span class="font-medium leading-tight">{{ $i->product->name() }}</span>
                                        <span class="tabular-nums font-semibold text-(--color-brand-600)">{{ $money($i->effectivePrice()) }}</span>
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    @endforeach
                @endif
            </section>

            {{-- ── ডানে: বাছা অর্ডার ── --}}
            <section class="{{ $pane }} flex flex-col gap-3" data-counter-order="{{ $order?->order_no }}" aria-label="{{ __('restaurant::counter.order_h') }}">
                @if ($order === null)
                    <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::counter.no_order') }}</p>
                @else
                    <div>
                        <h2 class="font-semibold">{{ $order->order_no }} · {{ __('restaurant::orders.kind_'.$order->kind) }}{{ $order->table ? ' · '.$order->table->label() : '' }}</h2>
                        <p class="text-xs text-(--color-ink-muted)">{{ __('restaurant::orders.status_'.$order->status) }}{{ $order->invoice ? ' · '.__('restaurant::orders.bill_no').' '.$order->invoice->document_no : '' }}</p>
                    </div>
                    <ul class="divide-y divide-(--color-border) text-sm">
                        @forelse ($live as $l)
                            <li class="flex items-start justify-between gap-2 py-1.5" data-counter-line="{{ $l->product?->code }}" data-fired="{{ $l->fired_at ? '1' : '0' }}">
                                <span>
                                    <span class="tabular-nums">{{ \App\Core\Support\Money::quantity((string) $l->qty, 3) }} ×</span> {{ $l->product?->name() }}
                                    <span class="block text-xs text-(--color-ink-muted)">{{ $l->fired_at ? __('restaurant::orders.sent_at', ['time' => $l->fired_at->format('H:i')]) : __('restaurant::orders.not_sent') }}</span>
                                </span>
                                <span class="tabular-nums">{{ $money($l->amount()) }}</span>
                            </li>
                        @empty
                            <li class="py-2 text-(--color-ink-muted)">{{ __('restaurant::orders.none') }}</li>
                        @endforelse
                    </ul>
                    <p class="flex justify-between border-t border-(--color-border) pt-2 text-lg font-bold tabular-nums" data-counter-total>
                        <span>{{ __('restaurant::orders.total') }}</span><span>{{ $money($order->total()) }}</span>
                    </p>

                    @if ($open && $canManage)
                        <form method="POST" action="{{ route('restaurant.order.fire', $order->id) }}">
                            @csrf
                            <input type="hidden" name="to" value="counter">
                            <x-ui.button type="submit" tone="warning" class="w-full" :disabled="$waiting === 0" data-counter-fire>{{ __('restaurant::orders.fire_all') }}{{ $waiting > 0 ? ' ('.$waiting.')' : '' }}</x-ui.button>
                        </form>
                        <form method="POST" action="{{ route('restaurant.order.bill', $order->id) }}">
                            @csrf
                            <input type="hidden" name="to" value="counter">
                            <x-ui.button type="submit" tone="success" class="w-full" :disabled="$live->isEmpty()" data-counter-bill>{{ __('restaurant::orders.bill_btn') }}</x-ui.button>
                        </form>
                    @elseif ($order->status === \App\Modules\Restaurant\Models\RestOrder::BILLED)
                        <x-ui.button tone="primary" class="w-full" :href="route('restaurant.payment.index')" data-counter-pay>{{ __('restaurant::counter.take_money') }}</x-ui.button>
                    @endif
                    <a class="text-center text-sm text-(--color-brand-600) underline" href="{{ route('restaurant.order.show', $order->id) }}">{{ __('restaurant::counter.open_order') }}</a>
                @endif
            </section>
        </div>
    </div>
</x-layouts.app>
