{{-- ⭐ D7 (29 Dec 2026) — কুইক ডেলিভারি: তোলার সারি (কথা দেওয়া সময় আগে) আর রাস্তায় থাকা রাইডার ([[QuickController::index()]]) --}}
@php($canAct = auth()->user()?->can('commerce.order.manage') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::quick.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <form method="GET" action="{{ route('commerce.quick.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="hub" :label="__('commerce::quick.hub')" :placeholder="__('commerce::quick.all_hubs')" :selected="$hubId"
                         :options="$hubs->mapWithKeys(fn ($h) => [$h->id => $h->name])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::quick.show') }}</x-ui.button>
            <ul class="flex flex-wrap gap-3 text-sm text-(--color-ink-muted)">
                @foreach ($hubs as $h)
                    <li>{{ $h->name }}: {{ $h->max_open > 0 ? __('commerce::quick.load_max', ['n' => $load[$h->id] ?? 0, 'max' => $h->max_open]) : __('commerce::quick.load', ['n' => $load[$h->id] ?? 0]) }}</li>
                @endforeach
            </ul>
        </form>

        <section data-boxed aria-labelledby="q-h" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="q-h" class="text-base font-semibold">{{ __('commerce::quick.queue') }}</h2>
            @if ($queue->isEmpty())
                <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('commerce::quick.queue_empty') }}</p>
            @else
                <table class="ui-grid mt-2">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::quick.promised') }}</th>
                            <th scope="col">{{ __('commerce::quick.order') }}</th>
                            <th scope="col">{{ __('commerce::quick.items') }}</th>
                            <th scope="col">{{ __('commerce::quick.area') }}</th>
                            <th scope="col">{{ __('commerce::quick.state') }}</th>
                            @if ($canAct)<th scope="col"><span class="sr-only">{{ __('commerce::quick.send') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($queue as $o)
                            @php($mins = $o->promised_at ? (int) now()->diffInMinutes($o->promised_at, false) : null)
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">
                                    {{ $o->promised_at?->format('H:i') ?? '—' }}
                                    @if ($mins !== null)
                                        <span class="block text-xs {{ $mins < 0 ? 'font-semibold text-(--color-badge-danger-ink)' : 'text-(--color-ink-muted)' }}">
                                            {{ $mins < 0 ? __('commerce::quick.late', ['m' => -$mins]) : __('commerce::quick.left', ['m' => $mins]) }}
                                        </span>
                                    @endif
                                </td>
                                <td><a href="{{ route('commerce.order.show', $o) }}" class="underline">{{ $o->salesOrder?->document_no }}</a><br><span class="text-xs text-(--color-ink-muted)">{{ $o->hub?->name }}</span></td>
                                <td class="text-sm">
                                    @foreach ($o->salesOrder?->lines ?? [] as $l)
                                        <span class="block">{{ rtrim(rtrim(\App\Core\Support\Money::round($l->ordered_qty, 4), '0'), '.') }} × {{ $l->product?->name_en }}</span>
                                    @endforeach
                                </td>
                                <td>{{ $o->ship_area }}</td>
                                <td>{{ $o->status->value === 'ready' ? __('commerce::quick.state_ready') : ($o->pick_started_at ? __('commerce::quick.state_picking') : __('commerce::quick.state_new')) }}</td>
                                @if ($canAct)
                                    <td>
                                        @if ($o->status->value === 'placed')
                                            <div class="flex flex-wrap gap-2">
                                                @if ($o->pick_started_at === null)
                                                    <form method="POST" action="{{ route('commerce.quick.pick_start', $o) }}">@csrf<x-ui.button type="submit" tone="secondary">{{ __('commerce::quick.start_pick') }}</x-ui.button></form>
                                                @endif
                                                <form method="POST" action="{{ route('commerce.quick.pick_done', $o) }}">@csrf<x-ui.button type="submit" tone="primary">{{ __('commerce::quick.done_pick') }}</x-ui.button></form>
                                            </div>
                                        @else
                                            <form method="POST" action="{{ route('commerce.quick.dispatch', $o) }}" class="flex flex-wrap items-end gap-2">
                                                @csrf
                                                <x-ui.select name="rider_id" :id="'rider-'.$o->id" :label="__('commerce::quick.rider')" placeholder="—" required
                                                             :options="$riders->filter(fn ($r) => $r->hub_id === null || (int) $r->hub_id === (int) $o->hub_id)->mapWithKeys(fn ($r) => [$r->id => $r->name])->all()" />
                                                <x-ui.button type="submit" tone="primary">{{ __('commerce::quick.send') }}</x-ui.button>
                                            </form>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section data-boxed aria-labelledby="r-h" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="r-h" class="text-base font-semibold">{{ __('commerce::quick.road') }}</h2>
            @if ($road->isEmpty())
                <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('commerce::quick.road_empty') }}</p>
            @else
                <table class="ui-grid mt-2">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::quick.rider') }}</th>
                            <th scope="col">{{ __('commerce::quick.order') }}</th>
                            <th scope="col">{{ __('commerce::quick.promised') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::quick.cash') }}</th>
                            <th scope="col">{{ __('commerce::quick.state') }}</th>
                            @if ($canAct)<th scope="col"><span class="sr-only">{{ __('commerce::quick.state') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($road as $run)
                            <tr>
                                <td>{{ $run->rider?->name }}<br><span class="text-xs text-(--color-ink-muted)">{{ $run->rider?->phone }}</span></td>
                                <td><a href="{{ route('commerce.order.show', $run->online_order_id) }}" class="underline">{{ $run->order?->salesOrder?->document_no }}</a><br><span class="text-xs text-(--color-ink-muted)">{{ $run->order?->ship_area }}</span></td>
                                <td class="tabular-nums">{{ $run->order?->promised_at?->format('H:i') ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format(($run->shipment?->cod_amount ?? 0), 2) }}</td>
                                <td>{{ __('commerce::quick.run_status.'.$run->status) }}</td>
                                @if ($canAct)
                                    <td>
                                        <form method="POST" action="{{ route('commerce.quick.step', $run) }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            <input type="text" name="note" maxlength="255" aria-label="{{ __('commerce::quick.why') }}" placeholder="{{ __('commerce::quick.why') }}"
                                                   class="w-48 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
                                            @if ($run->status === 'assigned')
                                                <x-ui.button type="submit" name="to" value="out" tone="secondary">{{ __('commerce::quick.step.out') }}</x-ui.button>
                                            @else
                                                <x-ui.button type="submit" name="to" value="delivered" tone="primary">{{ __('commerce::quick.step.delivered') }}</x-ui.button>
                                            @endif
                                            <x-ui.button type="submit" name="to" value="failed" tone="danger">{{ __('commerce::quick.step.failed') }}</x-ui.button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.app>
