{{--
    ⭐ ডেলিভারি ও নিয়ে যাওয়া — প্রতিটা অর্ডারের এখনকার ধাপ আর পরের ধাপের বোতাম (মালিক, ১৭ ডিসেম্বর ২০২৬; [[DeliveryController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
@php($tone = ['preparing' => 'pending', 'ready' => 'info', 'out' => 'info', 'delivered' => 'success', 'collected' => 'success'])
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.delivery') }}</x-slot:title>

    <div class="space-y-4" data-rest-delivery>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 data-page-title class="text-xl font-semibold">{{ __('restaurant::menu.delivery') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::delivery.lead') }}</p>
            </div>
            @if ($canOrder)
                <x-ui.button :href="route('restaurant.order.index')" tone="primary">{{ __('restaurant::delivery.new_order') }}</x-ui.button>
            @endif
        </div>

        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <nav class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('restaurant::delivery.state') }}">
            <a href="{{ route('restaurant.delivery.index', ['kind' => $kind]) }}" class="rounded-full border border-(--color-border) px-3 py-1 {{ ! $done ? 'font-semibold' : '' }}" @if (! $done) aria-current="page" @endif>{{ __('restaurant::delivery.running') }}</a>
            <a href="{{ route('restaurant.delivery.index', ['kind' => $kind, 'done' => 1]) }}" class="rounded-full border border-(--color-border) px-3 py-1 {{ $done ? 'font-semibold' : '' }}" @if ($done) aria-current="page" @endif>{{ __('restaurant::delivery.done_today') }}</a>
            <span class="mx-2 text-(--color-ink-muted)">|</span>
            @foreach (['', 'delivery', 'takeaway'] as $k)
                <a href="{{ route('restaurant.delivery.index', ['kind' => $k, 'done' => $done ? 1 : null]) }}" class="rounded-full border border-(--color-border) px-3 py-1 {{ $kind === $k ? 'font-semibold' : '' }}" @if ($kind === $k) aria-current="page" @endif>{{ $k === '' ? __('restaurant::delivery.all') : __('restaurant::orders.kind_'.$k) }}</a>
            @endforeach
        </nav>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-delivery-list>
            <div class="overflow-x-auto">
                <table class="ui-list w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('restaurant::orders.order') }}</th>
                            <th>{{ __('restaurant::orders.kind') }}</th>
                            <th>{{ __('restaurant::orders.guest_name') }}</th>
                            <th>{{ __('restaurant::orders.address') }}</th>
                            <th class="text-right">{{ __('restaurant::orders.total') }}</th>
                            <th>{{ __('restaurant::delivery.bill') }}</th>
                            <th>{{ __('restaurant::delivery.state') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $o)
                            @php($next = $desk->next($o))
                            <tr data-delivery-row="{{ $o->order_no }}" data-step="{{ $o->delivery_state }}">
                                <td><a class="font-semibold underline" href="{{ route('restaurant.order.show', $o->id) }}">{{ $o->order_no }}</a><br><span class="text-xs">{{ __('restaurant::delivery.since', ['n' => $o->minutesOpen()]) }}</span></td>
                                <td>{{ __('restaurant::orders.kind_'.$o->kind) }}</td>
                                <td>{{ $o->guest_name }}@if ($o->guest_phone)<br><span class="text-xs">{{ $o->guest_phone }}</span>@endif</td>
                                <td>{{ $o->delivery_address ?? '—' }}@if ($o->rider_name)<br><span class="text-xs">{{ __('restaurant::delivery.rider') }}: {{ $o->rider_name }} {{ $o->rider_phone }}</span>@endif</td>
                                <td class="text-right tabular-nums">{{ $money($o->total()) }}</td>
                                <td>{{ $o->invoice?->document_no ?? '—' }} · {{ __('restaurant::orders.status_'.$o->status) }}</td>
                                <td><x-ui.badge :tone="$tone[$o->delivery_state] ?? 'draft'">{{ __('restaurant::delivery.step_'.($o->delivery_state ?? 'preparing')) }}</x-ui.badge></td>
                                <td>
                                    @if ($canManage && $next)
                                        <form method="POST" action="{{ route('restaurant.delivery.advance', $o->id) }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            @if ($next === 'out')
                                                <input name="rider_name" value="{{ $o->rider_name }}" required maxlength="80" placeholder="{{ __('restaurant::delivery.rider') }}" aria-label="{{ __('restaurant::delivery.rider') }}" class="{{ $field }} w-28">
                                                <input name="rider_phone" value="{{ $o->rider_phone }}" maxlength="30" inputmode="tel" placeholder="{{ __('restaurant::delivery.rider_phone') }}" aria-label="{{ __('restaurant::delivery.rider_phone') }}" class="{{ $field }} w-28">
                                            @endif
                                            <x-ui.button type="submit" tone="primary">{{ __('restaurant::delivery.next_'.$next) }}</x-ui.button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="p-3 text-center text-(--color-ink-muted)">{{ __('restaurant::delivery.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
