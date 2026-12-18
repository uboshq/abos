{{--
    ⭐ অর্ডার ব্যবস্থাপনা — নতুন অর্ডার আর চলা/পুরোনো অর্ডারের তালিকা (মালিক, ১৭ ডিসেম্বর ২০২৬; [[OrderController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; টেবিল কেবল বসে খাওয়ায়, ঠিকানা কেবল ডেলিভারিতে (সার্ভার দেখে)।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
@php($tone = ['open' => 'info', 'billed' => 'pending', 'paid' => 'success', 'cancelled' => 'danger'])
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.orders') }}</x-slot:title>

    <div class="space-y-4" data-rest-orders>
        <div>
            <h1 data-page-title class="text-xl font-semibold">{{ __('restaurant::menu.orders') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::orders.lead') }}</p>
        </div>

        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($canManage)
            <form method="POST" action="{{ route('restaurant.order.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-order-new>
                @csrf
                <h2 class="font-semibold sm:col-span-4">{{ __('restaurant::orders.new') }}</h2>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.kind') }}
                    <select name="kind" class="{{ $field }}">
                        @foreach (\App\Modules\Restaurant\Models\RestOrder::KINDS as $k)
                            <option value="{{ $k }}" @selected(old('kind', 'dine_in') === $k)>{{ __('restaurant::orders.kind_'.$k) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.table') }}
                    <select name="table_id" class="{{ $field }}">
                        <option value="">—</option>
                        @foreach ($freeTables as $t)
                            <option value="{{ $t->id }}" @selected((int) old('table_id') === $t->id)>{{ $t->label() }} ({{ $t->seats }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.covers') }}
                    <input name="covers" type="number" min="1" max="99" value="{{ old('covers', 2) }}" class="{{ $field }} text-right">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.card') }}
                    <select name="menu_card_id" class="{{ $field }}">
                        <option value="">{{ __('restaurant::orders.card_now') }}</option>
                        @foreach ($cards as $c)
                            <option value="{{ $c->id }}">{{ $c->name() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.guest_name') }}
                    <input name="guest_name" value="{{ old('guest_name') }}" maxlength="80" class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::orders.guest_phone') }}
                    <input name="guest_phone" value="{{ old('guest_phone') }}" maxlength="30" inputmode="tel" class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium sm:col-span-2">{{ __('restaurant::orders.address') }}
                    <input name="delivery_address" value="{{ old('delivery_address') }}" maxlength="500" class="{{ $field }}">
                </label>
                <div class="sm:col-span-4"><x-ui.button type="submit" tone="primary">{{ __('restaurant::orders.open_btn') }}</x-ui.button></div>
            </form>
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-order-list>
            <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('restaurant::orders.status') }}">
                @foreach (['live', 'open', 'billed', 'paid', 'cancelled', 'all'] as $s)
                    <a href="{{ route('restaurant.order.index', ['status' => $s, 'kind' => $kind]) }}" class="rounded-full border border-(--color-border) px-3 py-1 {{ $status === $s ? 'font-semibold' : '' }}" @if ($status === $s) aria-current="page" @endif>{{ $s === 'all' ? __('restaurant::orders.all') : __('restaurant::orders.status_'.$s) }}</a>
                @endforeach
                <span class="mx-2 text-(--color-ink-muted)">|</span>
                @foreach (array_merge([''], \App\Modules\Restaurant\Models\RestOrder::KINDS) as $k)
                    <a href="{{ route('restaurant.order.index', ['status' => $status, 'kind' => $k]) }}" class="rounded-full border border-(--color-border) px-3 py-1 {{ $kind === $k ? 'font-semibold' : '' }}" @if ($kind === $k) aria-current="page" @endif>{{ $k === '' ? __('restaurant::orders.all') : __('restaurant::orders.kind_'.$k) }}</a>
                @endforeach
            </nav>
            <div class="overflow-x-auto">
                <table class="ui-list w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('restaurant::orders.order') }}</th>
                            <th>{{ __('restaurant::orders.kind') }}</th>
                            <th>{{ __('restaurant::orders.table') }}</th>
                            <th class="text-right">{{ __('restaurant::orders.covers') }}</th>
                            <th>{{ __('restaurant::orders.waiter') }}</th>
                            <th>{{ __('restaurant::orders.since') }}</th>
                            <th class="text-right">{{ __('restaurant::orders.total') }}</th>
                            <th>{{ __('restaurant::orders.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $o)
                            <tr data-order-row="{{ $o->order_no }}">
                                <td><a class="font-semibold underline" href="{{ route('restaurant.order.show', $o->id) }}">{{ $o->order_no }}</a>@if ($o->guest_name)<br><span class="text-xs">{{ $o->guest_name }}</span>@endif</td>
                                <td>{{ __('restaurant::orders.kind_'.$o->kind) }}</td>
                                <td>{{ $o->table?->label() ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ $o->covers }}</td>
                                <td>{{ $o->waiter?->name }}</td>
                                <td class="tabular-nums">{{ $o->isLive() ? __('restaurant::orders.minutes', ['n' => $o->minutesOpen()]) : $o->created_at?->format('d-m H:i') }}</td>
                                <td class="text-right tabular-nums">{{ $money($o->total()) }}</td>
                                <td><x-ui.badge :tone="$tone[$o->status] ?? 'draft'">{{ __('restaurant::orders.status_'.$o->status) }}</x-ui.badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="p-3 text-center text-(--color-ink-muted)">{{ __('restaurant::orders.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-ui.list-totals :rows="$orders" />
            <div class="mt-3">{{ $orders->links() }}</div>
        </section>
    </div>
</x-layouts.app>
