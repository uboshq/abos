{{--
    ⭐ একটা অর্ডার — পদ (কোর্স ধরে), রান্নাঘরে পাঠানো, সরানো, টেবিল বদল, বিলে তোলা, বাতিল (মালিক, ১৭ ডিসেম্বর ২০২৬; [[OrderController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; পদ বাছা datalist দিয়ে (কার্ড থাকলে কার্ডের পদ, নাহলে পণ্য)।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
@php($open = $order->status === \App\Modules\Restaurant\Models\RestOrder::OPEN)
@php($courses = $order->lines->whereNull('voided_at')->whereNull('fired_at')->pluck('course')->unique()->sort()->values())
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $order->order_no }}</x-slot:title>

    <div class="space-y-4" data-rest-order="{{ $order->order_no }}" data-status="{{ $order->status }}">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 data-page-title class="text-xl font-semibold">{{ $order->order_no }} · {{ __('restaurant::orders.kind_'.$order->kind) }}{{ $order->table ? ' · '.$order->table->label() : '' }}</h1>
                <p class="text-sm text-(--color-ink-muted)">
                    {{ __('restaurant::service.guests', ['n' => $order->covers]) }}
                    @if ($order->guest_name) · {{ $order->guest_name }}@endif
                    @if ($order->guest_phone) · {{ $order->guest_phone }}@endif
                    · {{ $order->waiter?->name }} · {{ $order->card?->name() ?? '—' }}
                    · {{ __('restaurant::orders.status_'.$order->status) }}
                    @if ($order->invoice) · {{ __('restaurant::orders.bill_no') }} {{ $order->invoice->document_no }}@endif
                </p>
                @if ($order->delivery_address)<p class="text-sm">{{ __('restaurant::orders.address') }}: {{ $order->delivery_address }}</p>@endif
            </div>
            <x-ui.button :href="route('restaurant.order.index')">{{ __('restaurant::orders.back') }}</x-ui.button>
        </div>

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($open && $canManage)
            <form method="POST" action="{{ route('restaurant.order.line.add', $order->id) }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-6" data-order-add>
                @csrf
                <label class="flex flex-col gap-1 text-sm font-medium sm:col-span-3">{{ __('restaurant::orders.dish') }}
                    <input name="product" list="order-dishes" required maxlength="120" autocomplete="off" placeholder="{{ __('restaurant::orders.pick_dish') }}" class="{{ $field }}">
                </label>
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
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.qty') }}
                    <input name="qty" type="number" min="0.5" step="0.5" value="1" required class="{{ $field }} text-right">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.course') }}
                    <input name="course" type="number" min="1" max="9" value="1" class="{{ $field }} text-right">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.note') }}
                    <input name="note" maxlength="120" class="{{ $field }}">
                </label>
                <div class="sm:col-span-6"><x-ui.button type="submit" tone="primary">{{ __('restaurant::orders.add_btn') }}</x-ui.button></div>
            </form>
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-order-lines>
            <h2 class="mb-3 font-semibold">{{ __('restaurant::orders.lines_h') }}</h2>
            <div class="overflow-x-auto">
                <table class="ui-list w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('restaurant::orders.course') }}</th>
                            <th>{{ __('restaurant::orders.dish') }}</th>
                            <th class="text-right">{{ __('restaurant::orders.qty') }}</th>
                            <th class="text-right">{{ __('restaurant::orders.rate') }}</th>
                            <th class="text-right">{{ __('restaurant::orders.amount') }}</th>
                            <th>{{ __('restaurant::orders.kitchen') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($order->lines as $l)
                            <tr data-order-line="{{ $l->product?->code }}" data-fired="{{ $l->fired_at ? '1' : '0' }}" data-voided="{{ $l->voided_at ? '1' : '0' }}" class="{{ $l->voided_at ? 'line-through text-(--color-ink-muted)' : '' }}">
                                <td class="tabular-nums">{{ $l->course }}</td>
                                <td>{{ $l->product?->name() }}@if ($l->note)<br><span class="text-xs">{{ $l->note }}</span>@endif
                                    @if ($l->voided_at)<br><span class="text-xs">{{ __('restaurant::orders.void_note', ['reason' => $l->void_reason]) }}</span>@endif</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::quantity((string) $l->qty, 3) }}</td>
                                <td class="text-right tabular-nums">{{ $money($l->rate) }}</td>
                                <td class="text-right tabular-nums">{{ $money($l->amount()) }}</td>
                                <td>{{ $l->fired_at ? __('restaurant::orders.sent_at', ['time' => $l->fired_at->format('H:i')]) : __('restaurant::orders.not_sent') }}</td>
                                <td>
                                    @if ($open && $canManage && ! $l->voided_at && (! $l->fired_at || $canVoid))
                                        <form method="POST" action="{{ route('restaurant.order.line.void', $l->id) }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            @if ($l->fired_at)
                                                <input name="reason" required maxlength="200" placeholder="{{ __('restaurant::orders.void_reason') }}" aria-label="{{ __('restaurant::orders.void_reason') }}" class="{{ $field }} w-40">
                                            @endif
                                            <x-ui.button type="submit" tone="danger">{{ __('restaurant::orders.void') }}</x-ui.button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-3 text-center text-(--color-ink-muted)">{{ __('restaurant::orders.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-right text-lg font-bold tabular-nums" data-order-total>{{ __('restaurant::orders.total') }}: {{ $money($order->total()) }}</p>
        </section>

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
                        <select name="table_id" class="{{ $field }}" aria-label="{{ __('restaurant::orders.move') }}">
                            @foreach ($freeTables as $t)
                                @if ($t->id !== $order->table_id)<option value="{{ $t->id }}">{{ $t->label() }}</option>@endif
                            @endforeach
                        </select>
                        <x-ui.button type="submit">{{ __('restaurant::orders.move') }}</x-ui.button>
                    </form>
                @endif
                <form method="POST" action="{{ route('restaurant.order.bill', $order->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="success">{{ __('restaurant::orders.bill_btn') }}</x-ui.button>
                </form>
                <form method="POST" action="{{ route('restaurant.order.cancel', $order->id) }}" class="ml-auto flex items-end gap-2">
                    @csrf
                    <input name="reason" required maxlength="300" placeholder="{{ __('restaurant::orders.cancel_reason') }}" aria-label="{{ __('restaurant::orders.cancel_reason') }}" class="{{ $field }}">
                    <x-ui.button type="submit" tone="danger">{{ __('restaurant::orders.cancel') }}</x-ui.button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
