{{--
    ⭐ মেঝের পর্দা — এক কাজের জায়গার খোলা আদেশ (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ১, ২৩ ডিসেম্বর ২০২৬; [[ShopFloorController::show()]])।
    ⓘ প্রতিটা আদেশ এক কার্ড: বড় শুরু/থামা, স্ক্যান করে কাঁচামাল, তৈরি হলো, নষ্ট হলো। সব সাধারণ ফর্ম — জাভাস্ক্রিপ্ট নেই,
      তাই কড়া CSP আর পুরনো ট্যাবলেটেও চলে। টাকার ঘর এখানে নেই — কাগজটা মেঝের।
    ⓘ যে চাপ এখন হয় না তার বোতামই নেই (ঘড়ি ছাড়া বা চলমান আদেশে; তৈরি মাল কেবল চলমানে); সেবাও ভুল অবস্থায় আটকায়।
--}}
@php
    use App\Core\Support\DateFormat;
    use App\Modules\Production\Models\ProductionOrder as PO;

    $qty = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
    $big = 'min-h-12 px-5 text-base';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $center->code }} · {{ __('production::menu.floor') }}</x-slot:title>

    <x-ui.page-header :title="$center->code.' · '.$center->name()" :subtitle="__('production::menu.floor')">
        <x-slot:actions>
            <x-ui.button tone="secondary" icon="chevron_left" :href="route('production.floor.index')">{{ __('production::action.floor_other_center') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-3 text-base text-(--color-badge-success-ink)" data-floor-saved>
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    @if ($orders->isEmpty())
        <p class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-sm text-(--color-ink-muted)" data-floor-empty>
            {{ __('production::message.floor_no_orders') }}
        </p>
    @endif

    <div class="space-y-4" data-floor-orders>
        @foreach ($orders as $order)
            @php
                $run = $runs->get($order->id);
                $open = in_array($order->status, [PO::RELEASED, PO::IN_PROGRESS], true);
                $unit = $order->product?->unit?->name();
            @endphp
            <section id="order-{{ $order->id }}" data-floor-order="{{ $order->document_no }}" data-boxed
                     class="rounded-(--radius-card) border {{ $run ? 'border-(--color-accent)' : 'border-(--color-border)' }} bg-(--color-surface-card) p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold">{{ $order->product?->name() }}</h2>
                        <p class="text-sm text-(--color-ink-muted)">
                            {{ $order->document_no }} · {{ __('production::field.status_'.$order->status) }} · {{ DateFormat::format($order->planned_on) }}
                        </p>
                    </div>
                    <dl class="grid grid-cols-3 gap-4 text-center">
                        <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.planned_qty') }}</dt><dd class="num text-lg font-semibold">{{ $qty($order->planned_qty) }}</dd></div>
                        <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.made_qty') }}</dt><dd class="num text-lg font-semibold" data-floor-made>{{ $qty($order->made_qty) }}</dd></div>
                        <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.scrap_qty') }}</dt><dd class="num text-lg font-semibold" data-floor-scrap>{{ $qty($order->scrap_qty) }}</dd></div>
                    </dl>
                </div>

                {{-- ঘড়ি --}}
                <div class="mt-4 flex flex-wrap items-end gap-3" data-floor-clock="{{ $run ? 'running' : 'stopped' }}">
                    @if ($run)
                        <p class="w-full text-sm font-semibold text-(--color-badge-success-ink)">
                            {{ __('production::field.floor_since', ['time' => $run->started_at->format('H:i'), 'who' => $run->starter?->name ?? '—']) }}
                        </p>
                        <form method="POST" action="{{ route('production.floor.stop', [$center, $order]) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            <x-ui.field name="minutes" :id="'minutes-'.$order->id" type="number" numeric step="0.01" min="0.01" :label="__('production::field.floor_minutes')" />
                            <x-ui.button type="submit" tone="danger" icon="pause" class="{{ $big }}">{{ __('production::action.floor_stop') }}</x-ui.button>
                        </form>
                    @elseif ($open)
                        <form method="POST" action="{{ route('production.floor.start', [$center, $order]) }}">
                            @csrf
                            <x-ui.button type="submit" tone="primary" icon="play" class="{{ $big }}">{{ __('production::action.floor_start') }}</x-ui.button>
                        </form>
                    @endif
                </div>

                @if ($open)
                    {{-- কাঁচামাল — স্ক্যান বা কোড; নিচে কোনটা কত বাকি --}}
                    <form method="POST" action="{{ route('production.floor.scan', [$center, $order]) }}" class="mt-4 flex flex-wrap items-end gap-3" data-floor-scan>
                        @csrf
                        <x-ui.field name="code" :id="'code-'.$order->id" :label="__('production::field.floor_scan')" required autocomplete="off" />
                        <x-ui.field name="qty" :id="'scan-qty-'.$order->id" type="number" numeric step="0.0001" min="0.0001" :label="__('production::field.floor_qty_blank')" />
                        <x-ui.button type="submit" tone="secondary" icon="arrow_up" class="{{ $big }}">{{ __('production::action.floor_give') }}</x-ui.button>
                    </form>
                    <ul class="mt-2 flex flex-wrap gap-2 text-sm" data-floor-materials>
                        @foreach ($materials[$order->id] ?? [] as $m)
                            <li class="rounded-(--radius-field) border border-(--color-border) px-2 py-1">
                                {{ $m['product']?->name() }} · {{ __('production::field.floor_left') }}
                                <span class="num font-semibold">{{ $qty($m['left']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="mt-4 grid gap-3 md:grid-cols-2">
                    {{-- ⓘ Backflush-এর BOM-এ ছাড়া আদেশেও — কাঁচামাল গ্রহণের সাথে কাটে --}}
                    @if ($order->status === PO::IN_PROGRESS || ($order->status === PO::RELEASED && (bool) $order->bom?->backflush))
                        <form method="POST" action="{{ route('production.floor.made', [$center, $order]) }}" class="flex flex-wrap items-end gap-3" data-floor-made-form>
                            @csrf
                            <x-ui.field name="qty" :id="'made-'.$order->id" type="number" numeric step="0.0001" min="0.0001" required
                                        :label="__('production::field.receive_qty').($unit ? ' ('.$unit.')' : '')" />
                            <x-ui.button type="submit" tone="primary" icon="arrow_down" class="{{ $big }}">{{ __('production::action.floor_made') }}</x-ui.button>
                        </form>
                    @endif
                    @if (in_array($order->status, [PO::IN_PROGRESS, PO::DONE], true))
                        <form method="POST" action="{{ route('production.floor.scrap', [$center, $order]) }}" class="flex flex-wrap items-end gap-3" data-floor-scrap-form>
                            @csrf
                            <x-ui.field name="qty" :id="'scrap-'.$order->id" type="number" numeric step="0.0001" min="0.0001" required :label="__('production::field.scrap_qty')" />
                            <x-ui.field name="reason" :id="'reason-'.$order->id" :label="__('production::field.floor_reason')" required />
                            <x-ui.button type="submit" tone="danger" icon="x" class="{{ $big }}">{{ __('production::action.floor_scrap') }}</x-ui.button>
                        </form>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
</x-layouts.app>
