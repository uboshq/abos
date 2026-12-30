{{--
    ⭐ এক উৎপাদন আদেশ — অবস্থা, BOM যা বলে বনাম যা দেওয়া হয়েছে, আর ধাপের বোতাম:
       ছাড়ুন (পরিকল্পিত) · কাঁচামাল দিন (ছাড়া/চলছে) · তৈরি মাল নিন (চলছে) · বন্ধ করুন (চলছে/তৈরি শেষ) · বাতিল (পরিকল্পিত/ছাড়া)।
    ⓘ যে ধাপ এখন হয় না তার বোতামই নেই; সেবাও ভুল অবস্থায় আটকায় ([[ProductionOrders::assertStatus()]])।
    ⓘ টাকার ঘর (কাঁচামালের খরচ, চলতি কাজ, পার্থক্য) কেবল খরচ দেখার চাবিতে — `inventory.cost.view`।
--}}
@php
    use App\Core\Support\DateFormat;
    use App\Core\Support\Money;
    use App\Modules\Production\Models\ProductionOrder as PO;

    $qty = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
    $can = auth()->user()?->can('production.order.manage') ?? false;
    $canRelease = $can && $order->status === PO::PLANNED && ! ($releaseWaiting ?? false);
    $canIssue = $can && in_array($order->status, [PO::RELEASED, PO::IN_PROGRESS], true);
    // ⓘ Backflush-এর BOM-এ ছাড়া আদেশেও তৈরি মাল নেওয়া যায় — কাঁচামাল নেওয়ার সময়েই কাটে
    $canReceive = $can && ($order->status === PO::IN_PROGRESS || ($order->status === PO::RELEASED && (bool) $order->bom?->backflush));
    $canClose = $can && in_array($order->status, [PO::IN_PROGRESS, PO::DONE], true);
    $canCancel = $can && in_array($order->status, [PO::PLANNED, PO::RELEASED], true);
    $left = bcsub((string) $order->planned_qty, (string) $order->made_qty, 4);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:header>
        <x-ui.page-header :title="$order->document_no" :subtitle="$order->product?->name()"
                          :more="\App\Modules\Production\Support\ProductionRowMenu::order($order)">
            <x-slot:actions>
            @if ($order->status !== PO::CANCELLED)
                <x-ui.button tone="secondary" icon="printer" :href="route('production.order.print', $order)" target="_blank">
                    {{ __('production::action.print') }}
                </x-ui.button>
            @endif
            @if ($releaseWaiting ?? false)
                <span class="inline-flex items-center rounded-full px-3 py-1 text-sm bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)" data-release-waiting>
                    {{ __('production::message.release_waiting_badge') }}
                </span>
            @endif
            @if ($canRelease)
                <form method="POST" action="{{ route('production.order.release', $order) }}">
                    @csrf
                    <x-ui.button type="submit" tone="primary" icon="play">{{ __('production::action.release') }}</x-ui.button>
                </form>
            @endif
            @if ($canClose)
                <form method="POST" action="{{ route('production.order.close', $order) }}" data-confirm="{{ __('production::message.sure_close') }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary" icon="check">{{ __('production::action.close') }}</x-ui.button>
                </form>
            @endif
            @if ($canCancel)
                <form method="POST" action="{{ route('production.order.cancel', $order) }}" data-confirm="{{ __('production::message.sure_cancel') }}">
                    @csrf
                    <x-ui.button type="submit" tone="danger" icon="x">{{ __('production::action.cancel') }}</x-ui.button>
                </form>
            @endif
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>

    <x-ui.saved />

    <x-ui.errors />

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.status') }}</dt>
                <dd class="text-sm font-semibold" data-order-status="{{ $order->status }}">{{ __('production::field.status_'.$order->status) }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.purpose') }}</dt>
                <dd class="text-sm" data-order-kind="{{ $order->kind ?: 'make' }}">{{ __('production::field.kind_'.($order->kind ?: 'make')) }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.bom') }}</dt>
                <dd class="text-sm">
                    @if ($order->bom)
                        <a href="{{ route('production.bom.show', $order->bom) }}" class="underline">{{ $order->bom->code }} v{{ $order->bom->version }}</a>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.warehouse') }}</dt>
                <dd class="text-sm">{{ $order->warehouse?->name() }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.planned_on') }}</dt>
                <dd class="text-sm">{{ DateFormat::format($order->planned_on) }}</dd>
            </div>
            @if ($finish !== null)
                <div data-order-finish>
                    <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.cap_finish') }}</dt>
                    <dd @class(['text-sm', 'text-(--color-danger)' => $finish['value'] === null])>
                        @if ($finish['value'] === null)
                            {{ __('production::message.cap_not_in_year') }}
                        @else
                            <a href="{{ route('production.capacity.index', ['from' => $finish['value']]) }}" class="text-(--color-link) underline">{{ DateFormat::format($finish['value']) }}</a>
                        @endif
                    </dd>
                </div>
            @endif
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.planned_qty') }}</dt>
                <dd class="num text-sm">{{ $qty($order->planned_qty) }} {{ $order->product?->unit?->name() }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.made_qty') }}</dt>
                <dd class="num text-sm">{{ $qty($order->made_qty) }}</dd>
            </div>
            @can('inventory.cost.view')
                <div>
                    <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.material_cost') }}</dt>
                    <dd class="num text-sm">৳{{ Money::format((string) $order->material_cost) }}</dd>
                </div>
                <div>
                    <dt class="text-2xs text-(--color-ink-muted)">
                        {{ $order->status === PO::CLOSED ? __('production::field.variance') : __('production::field.wip') }}
                    </dt>
                    <dd class="num text-sm font-semibold">৳{{ Money::format($order->status === PO::CLOSED ? (string) $order->variance : $order->wip()) }}</dd>
                </div>
            @endcan
            @if ($order->note)
                <div class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.note') }}</dt>
                    <dd class="text-sm">{{ $order->note }}</dd>
                </div>
            @endif
        </dl>
    </section>

    {{-- BOM যা বলে বনাম যা দেওয়া হয়েছে; "কাঁচামাল দিন"-এর ঘর একই সারিতে — খালি রাখলে বাকিটা পুরো যায় --}}
    <section id="issue" data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('production::section.needs') }}</h2>
        <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.needs_note') }}</p>

        <form method="POST" action="{{ route('production.order.issue', $order) }}">
            @csrf
            <div class="overflow-x-auto">
                <div role="table" aria-label="{{ __('production::section.needs') }}" data-needs
                     class="grid min-w-[40rem] {{ $canIssue ? 'grid-cols-[minmax(12rem,2fr)_8rem_8rem_8rem_8rem_9rem]' : 'grid-cols-[minmax(12rem,2fr)_8rem_8rem_8rem_8rem]' }} items-center gap-x-3 gap-y-2 text-sm">
                    <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                        <div role="columnheader">{{ __('production::field.line_product') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.need') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.issued') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.left') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.in_store') }}</div>
                        @if ($canIssue)
                            <div role="columnheader" class="text-end">{{ __('production::field.issue_now') }}</div>
                        @endif
                    </div>
                    @foreach ($needs as $need)
                        <div role="row" class="contents">
                            <div role="cell">{{ $need['product']?->name() }}</div>
                            <div role="cell" class="num text-end">{{ $qty($need['need']) }} {{ $need['product']?->unit?->name() }}</div>
                            <div role="cell" class="num text-end">{{ $qty($need['issued']) }}</div>
                            <div role="cell" class="num text-end {{ bccomp($need['left'], '0', 4) > 0 ? 'text-(--color-danger)' : 'text-(--color-ink-muted)' }}">{{ $qty($need['left']) }}</div>
                            @php $at = ($stock ?? [])[(int) $need['product']?->id] ?? null; $isShort = $at !== null && bccomp($at['short'], '0', 4) > 0; @endphp
                            <div role="cell" @class(['num text-end', 'text-(--color-danger)' => $isShort]) @if ($isShort) data-short="{{ $need['product']?->code }}" @endif>
                                {{ $at === null ? '—' : $qty($at['on_hand']) }}@if ($isShort)<span class="block text-xs">{{ __('production::field.short_by', ['n' => $qty($at['short'])]) }}</span>@endif
                            </div>
                            @if ($canIssue)
                                <div role="cell">
                                    <x-ui.field cell numeric type="number" :name="'lines['.$need['product']?->id.']'" :id="'issue-'.$need['product']?->id" error-key="lines" :label="__('production::field.issue_now')"
                                                :placeholder="$qty($need['left'])" step="0.0001" min="0" />
                                </div>
                            @endif
                        </div>
                        {{-- ⭐ বিকল্প কাঁচামাল — BOM-এর সারিতে বসানো থাকলে; দিলে মূলটার "বাকি" অনুপাত ধরে কমে --}}
                        @if ($need['substitute'] && ($canIssue || bccomp($need['sub_issued'], '0', 4) > 0))
                            <div role="row" class="contents" data-substitute="{{ $need['substitute']->code }}">
                                <div role="cell" class="ps-4 text-(--color-ink-muted)">{{ __('production::field.substitute_line', ['name' => $need['substitute']->name(), 'ratio' => $qty($need['ratio'])]) }}</div>
                                <div role="cell"></div>
                                <div role="cell" class="num text-end">{{ $qty($need['sub_issued']) }}</div>
                                <div role="cell"></div>
                                <div role="cell"></div>
                                @if ($canIssue)
                                    <div role="cell">
                                        <x-ui.field cell numeric type="number" :name="'lines['.$need['substitute']->id.']'" :id="'issue-'.$need['substitute']->id" error-key="lines" :label="__('production::field.issue_now')"
                                                    step="0.0001" min="0" />
                                    </div>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>

            @if ($canIssue)
                <div class="mt-3 flex flex-wrap items-end justify-end gap-3">
                    <x-ui.field name="on" type="date" :label="__('production::field.moved_on')" :value="now()->toDateString()" />
                    <x-ui.button type="submit" tone="primary" icon="arrow_up">{{ __('production::action.issue') }}</x-ui.button>
                </div>
            @endif
        </form>
    </section>

    {{-- ⭐ কাঁচামাল ফেরত — মেঝেতে যা আছে, লট ধরে; যে দরে বেরিয়েছিল সেই গড়ে গুদামে ([[ProductionOrders::returnMaterials()]]) --}}
    @if ($can && ($onTheFloor ?? []) !== [])
        <section id="give-back" data-boxed data-give-back class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('production::section.give_back') }}</h2>
            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.give_back_note') }}</p>
            <form method="POST" action="{{ route('production.order.giveback', $order) }}">
                @csrf
                <div class="overflow-x-auto">
                    <div role="table" aria-label="{{ __('production::section.give_back') }}"
                         class="grid min-w-[36rem] grid-cols-[minmax(12rem,2fr)_minmax(8rem,1fr)_8rem_9rem] items-center gap-x-3 gap-y-2 text-sm">
                        <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                            <div role="columnheader">{{ __('production::field.line_product') }}</div>
                            <div role="columnheader">{{ __('production::field.lot') }}</div>
                            <div role="columnheader" class="text-end">{{ __('production::field.on_floor') }}</div>
                            <div role="columnheader" class="text-end">{{ __('production::field.give_back_now') }}</div>
                        </div>
                        @foreach ($onTheFloor as $row)
                            <div role="row" class="contents">
                                <div role="cell">{{ $row['product']->name() }}</div>
                                <div role="cell">{{ $row['batch']?->batch_no ?? '—' }}</div>
                                <div role="cell" class="num text-end">{{ $qty($row['qty']) }} {{ $row['product']->unit?->name() }}</div>
                                <div role="cell">
                                    <x-ui.field cell numeric type="number" :name="'back['.$row['product']->id.']['.($row['batch']?->id ?? 0).']'" :id="'back-'.$row['product']->id.'-'.($row['batch']?->id ?? 0)" error-key="back"
                                                :label="__('production::field.give_back_now')" step="0.0001" min="0" :max="$qty($row['qty'])" />
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-end justify-end gap-3">
                    <x-ui.field name="note" id="back-note" :label="__('production::field.note')" maxlength="200" />
                    <x-ui.field name="on" id="back-on" type="date" :label="__('production::field.moved_on')" :value="now()->toDateString()" />
                    <x-ui.button type="submit" tone="secondary" icon="arrow_down">{{ __('production::action.give_back') }}</x-ui.button>
                </div>
            </form>
        </section>
    @endif

    {{-- ⭐ প্রক্রিয়ার মাঝে পরিদর্শন — BOM-এর ধাপে বসানো ছক ধরে মাপ; সীমার বাইরে একটাও = নিজে থেকে ফেল, আর তৈরি মাল আটকায় ([[InProcessChecks]]) --}}
    @if (($points ?? []) !== [])
        <section id="inprocess" data-boxed data-inprocess class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('production::section.inprocess') }}</h2>
            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.inprocess_note') }}</p>
            <div class="space-y-4">
                @foreach ($points as $point)
                    <div class="rounded-(--radius-field) border border-(--color-border) p-3" data-qc-point-row="{{ $point['step']->sort }}"
                         data-qc-last="{{ $point['last']?->result ?? 'none' }}">
                        <div class="mb-2 flex flex-wrap items-center gap-2 text-sm">
                            <span class="font-semibold">{{ $point['step']->name }}</span>
                            <span class="text-(--color-ink-muted)">· {{ $point['step']->qcSpec?->code }} {{ $point['step']->qcSpec?->name }}</span>
                            @if ($point['last'] === null)
                                <span class="rounded-full bg-(--color-badge-pending-bg) px-2 py-0.5 text-2xs text-(--color-badge-pending-ink)">{{ __('production::field.qc_not_checked') }}</span>
                            @elseif ($point['last']->passed())
                                <span class="rounded-full bg-(--color-badge-success-bg) px-2 py-0.5 text-2xs text-(--color-badge-success-ink)">{{ __('production::field.qc_result_pass') }}</span>
                            @else
                                <span class="rounded-full bg-(--color-badge-danger-bg) px-2 py-0.5 text-2xs text-(--color-badge-danger-ink)">{{ __('production::field.qc_result_fail') }}</span>
                            @endif
                        </div>
                        @if ($can && in_array($order->status, [PO::RELEASED, PO::IN_PROGRESS], true))
                            <form method="POST" action="{{ route('production.order.check', $order) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                                @csrf
                                <input type="hidden" name="step_id" value="{{ $point['step']->id }}">
                                @foreach ($point['step']->qcSpec?->lines ?? [] as $line)
                                    @if ($line->kind === 'check')
                                        <x-ui.select :name="'values['.$line->id.']'" :id="'qc-'.$point['step']->id.'-'.$line->id" :label="$line->name" placeholder="—"
                                                     :options="['1' => __('production::field.qc_ok_yes'), '0' => __('production::field.qc_ok_no')]" required />
                                    @else
                                        <x-ui.field :name="'values['.$line->id.']'" :id="'qc-'.$point['step']->id.'-'.$line->id" type="number" numeric step="0.0001"
                                                    :label="$line->name.' ('.$line->range().')'" required />
                                    @endif
                                @endforeach
                                <x-ui.field name="note" :id="'qc-'.$point['step']->id.'-note'" :label="__('production::field.note')" maxlength="300" />
                                <div>
                                    <x-ui.button type="submit" tone="primary" icon="check">{{ __('production::action.record_check') }}</x-ui.button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>

            @if (($checks ?? collect())->isNotEmpty())
                <div role="table" aria-label="{{ __('production::section.inprocess') }}" class="grid mt-4 text-sm" style="grid-template-columns: 8rem 8rem minmax(8rem, 1fr) minmax(12rem, 2fr) 7rem; min-width: 44rem">
                        <div role="row" class="contents">
                            <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.qc_no') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.moved_on') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.step_name') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.qc_values') }}</div>
                            <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.status') }}</div>
                        </div>
                        @foreach ($checks as $c)
                            <div role="row" class="contents" data-check="{{ $c->document_no }}" data-check-result="{{ $c->result }}">
                                <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ $c->document_no }}</div>
                                <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ DateFormat::format($c->checked_on) }}</div>
                                <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ $c->step_name }}</div>
                                <div role="cell" class="px-2 py-1 border-t border-(--color-border)">
                                    @foreach ($c->values as $v)
                                        <span @class(['me-2', 'text-(--color-danger) font-semibold' => ! $v->passed])>{{ $v->name }}: {{ $v->kind === 'check' ? ($v->ok ? '✓' : '✗') : $qty($v->value).($v->unit ? ' '.$v->unit : '') }}</span>
                                    @endforeach
                                </div>
                                <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ __('production::field.qc_result_'.$c->result) }}</div>
                            </div>
                        @endforeach
                </div>
            @endif
        </section>
    @endif

    @if ($canReceive)
        <section id="receive" data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('production::section.receive') }}</h2>
            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.receive_note') }}</p>

            <form method="POST" action="{{ route('production.order.receive', $order) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                @csrf
                <x-ui.field name="qty" type="number" numeric step="0.0001" min="0.0001" :label="__('production::field.receive_qty')"
                            :value="old('qty', bccomp($left, '0', 4) > 0 ? $qty($left) : '')" required />
                <x-ui.field name="on" type="date" :label="__('production::field.moved_on')" :value="now()->toDateString()" />
                <x-ui.field name="expiry" type="date" :label="__('production::field.expiry')" :hint="__('production::field.expiry_hint')" />
                <div>
                    <x-ui.button type="submit" tone="primary" icon="arrow_down">{{ __('production::action.receive') }}</x-ui.button>
                </div>
            </form>

            {{-- ⭐ নষ্ট লেখা — মজুদে কিছু ঢোকে না; OEE-র মান এখান থেকে ([[ProductionOrders::scrap()]]) --}}
            <form method="POST" action="{{ route('production.order.scrap', $order) }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end" data-scrap-form>
                @csrf
                <x-ui.field name="qty" id="scrap-qty" type="number" numeric step="0.0001" min="0.0001" :label="__('production::field.scrap_qty')"
                            :hint="__('production::field.scrap_qty_hint', ['n' => $qty($order->scrap_qty)])" required />
                <x-ui.field name="reason" id="scrap-reason" :label="__('production::field.floor_reason')" maxlength="200" required />
                <x-ui.field name="on" id="scrap-on" type="date" :label="__('production::field.moved_on')" :value="now()->toDateString()" />
                <div>
                    <x-ui.button type="submit" tone="secondary" icon="x">{{ __('production::action.record_scrap') }}</x-ui.button>
                </div>
            </form>
        </section>
    @endif

    {{-- ⭐ সহ-পণ্য/উপজাত (সহ-পণ্যের খরচের ভাগ, ২৩ ডিসেম্বর ২০২৬) — BOM-এর ভাগ % ধরে চলতি কাজ থেকে মজুদে; ০% = উপজাত, শূন্য দরে --}}
    @php
        $coLines = $order->bom?->lines->where('kind', \App\Modules\Production\Models\BomLine::BY_PRODUCT) ?? collect();
        $factor = bccomp((string) $order->bom?->yield_qty, '0', 4) > 0 ? bcdiv((string) $order->planned_qty, (string) $order->bom?->yield_qty, 8) : '0';
        $canCo = $can && in_array($order->status, [PO::IN_PROGRESS, PO::DONE], true);
    @endphp
    @if ($coLines->isNotEmpty())
        <section id="co-products" data-boxed data-co-products class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('production::section.co_products') }}</h2>
            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.co_note', ['main' => $qty($order->bom->mainShare())]) }}</p>
            <div role="table" class="grid mb-3 text-sm" style="grid-template-columns: minmax(10rem, 2fr) 6rem 8rem 8rem; min-width: 34rem">
                <div role="row" class="contents">
                    <div role="columnheader" class="text-start text-2xs text-(--color-ink-muted)">{{ __('production::field.line_product') }}</div>
                    <div role="columnheader" class="text-end text-2xs text-(--color-ink-muted)">{{ __('production::field.cost_share') }}</div>
                    <div role="columnheader" class="text-end text-2xs text-(--color-ink-muted)">{{ __('production::field.planned_qty') }}</div>
                    <div role="columnheader" class="text-end text-2xs text-(--color-ink-muted)">{{ __('production::field.co_received') }}</div>
                </div>
                    @foreach ($coLines as $line)
                        <div role="row" class="contents" data-co-line="{{ $line->product?->code }}">
                            <div role="cell" class="border-t border-(--color-border)">{{ $line->product?->name() }}</div>
                            <div role="cell" class="num text-end border-t border-(--color-border)">{{ $qty($line->cost_share) }}%</div>
                            <div role="cell" class="num text-end border-t border-(--color-border)">{{ $qty(bcmul((string) $line->qty, $factor, 4)) }}</div>
                            <div role="cell" class="num text-end border-t border-(--color-border)">{{ $qty((string) $order->moves->where('kind', \App\Modules\Production\Models\ProductionOrderMove::BY_PRODUCT)->where('product_id', $line->product_id)->sum('qty')) }}</div>
                        </div>
                    @endforeach
            </div>
            @if ($canCo)
                <form method="POST" action="{{ route('production.order.coreceive', $order) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                    @csrf
                    <x-ui.select name="product_id" :label="__('production::field.line_product')"
                                 :options="$coLines->mapWithKeys(fn ($l) => [$l->product_id => (string) $l->product?->name()])->all()" required />
                    <x-ui.field name="qty" type="number" numeric step="0.0001" min="0.0001" :label="__('production::field.receive_qty')" :value="old('qty')" required />
                    <x-ui.field name="on" type="date" :label="__('production::field.moved_on')" :value="now()->toDateString()" />
                    <div>
                        <x-ui.button type="submit" tone="primary" icon="arrow_down">{{ __('production::action.co_receive') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    {{-- ⭐ শ্রম আর মেশিনের সময় (ধাপ ৪) — কাজের জায়গার হারে চলতি কাজে; আদর্শ মিনিট BOM-এর ধাপ থেকে --}}
    @if ($canIssue || $order->times->isNotEmpty())
        <section id="time" data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('production::section.time') }}</h2>
            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.time_note') }}</p>

            @if ($order->times->isNotEmpty())
                <div class="overflow-x-auto">
                    <div role="table" aria-label="{{ __('production::section.time') }}" data-times
                         class="grid min-w-[36rem] grid-cols-[8rem_minmax(10rem,1.5fr)_minmax(8rem,1fr)_7rem_8rem] gap-x-3 gap-y-2 text-sm">
                        <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                            <div role="columnheader">{{ __('production::field.moved_on') }}</div>
                            <div role="columnheader">{{ __('production::field.work_center') }}</div>
                            <div role="columnheader">{{ __('production::field.step_name') }}</div>
                            <div role="columnheader" class="text-end">{{ __('production::field.minutes') }}</div>
                            <div role="columnheader" class="text-end">@can('inventory.cost.view'){{ __('production::field.cost') }}@endcan</div>
                        </div>
                        @foreach ($order->times->sortBy('id') as $time)
                            <div role="row" class="contents">
                                <div role="cell">{{ DateFormat::format($time->logged_on) }}</div>
                                <div role="cell">{{ $time->workCenter?->code }} · {{ $time->workCenter?->name() }}</div>
                                <div role="cell">{{ $time->step }}</div>
                                <div role="cell" class="num text-end">{{ $qty($time->minutes) }}</div>
                                <div role="cell" class="num text-end">@can('inventory.cost.view')৳{{ Money::format($time->cost()) }}@endcan</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($canIssue && $centers->isNotEmpty())
                <form method="POST" action="{{ route('production.order.time', $order) }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                    @csrf
                    <x-ui.select name="work_center_id" :label="__('production::field.work_center')" placeholder="—"
                                 :options="$centers->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->name()])->all()" required />
                    <x-ui.field name="step" :label="__('production::field.step_name')" maxlength="120" />
                    <x-ui.field name="minutes" type="number" numeric step="0.01" min="0.01" :label="__('production::field.minutes')" required />
                    <x-ui.field name="on" type="date" :label="__('production::field.moved_on')" :value="now()->toDateString()" />
                    <div>
                        <x-ui.button type="submit" tone="primary" icon="plus">{{ __('production::action.log_time') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    {{-- ⭐ বাইরে কাজ করানো (ধাপ ৫) — মাল কোন কারিগরের ঘরে, কবে ফিরল, মজুরি কত; ফেরা না পর্যন্ত আদেশ বন্ধ হয় না --}}
    @if (($canIssue && $outside->isNotEmpty()) || $order->jobWorks->isNotEmpty())
        <section id="job" data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('production::section.job_work') }}</h2>
            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.job_work_note') }}</p>

            @if ($order->jobWorks->isNotEmpty())
                <div class="overflow-x-auto">
                    <div role="table" aria-label="{{ __('production::section.job_work') }}" data-job-works
                         class="grid min-w-[44rem] grid-cols-[minmax(10rem,1.5fr)_8rem_minmax(8rem,1fr)_8rem_minmax(14rem,2fr)] gap-x-3 gap-y-2 text-sm">
                        <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                            <div role="columnheader">{{ __('production::field.job_worker') }}</div>
                            <div role="columnheader">{{ __('production::field.sent_on') }}</div>
                            <div role="columnheader">{{ __('production::field.sent_note') }}</div>
                            <div role="columnheader">{{ __('production::field.status') }}</div>
                            <div role="columnheader">{{ __('production::field.job_charge') }}</div>
                        </div>
                        @foreach ($order->jobWorks->sortBy('id') as $job)
                            <div role="row" class="contents">
                                <div role="cell">{{ $job->workCenter?->code }} · {{ $job->workCenter?->name() }}</div>
                                <div role="cell">{{ DateFormat::format($job->sent_on) }}</div>
                                <div role="cell">{{ $job->sent_note }}</div>
                                <div role="cell">
                                    @if ($job->isOut())
                                        <span class="rounded-full bg-(--color-badge-pending-bg) px-2 py-0.5 text-2xs text-(--color-badge-pending-ink)">{{ __('production::field.job_out') }}</span>
                                    @else
                                        {{ __('production::field.job_back') }} · {{ DateFormat::format($job->returned_on) }}
                                    @endif
                                </div>
                                <div role="cell">
                                    @if ($job->isOut() && $can)
                                        <form method="POST" action="{{ route('production.order.jobback', [$order, $job]) }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            <x-ui.field name="charge" type="number" numeric step="0.01" min="0" :label="__('production::field.job_charge')" required />
                                            <x-ui.field name="bill_no" :label="__('production::field.bill_no')" maxlength="60" />
                                            <x-ui.button type="submit" tone="primary" icon="check">{{ __('production::action.job_back') }}</x-ui.button>
                                        </form>
                                    @elseif (! $job->isOut())
                                        @can('inventory.cost.view')<span class="num">৳{{ Money::format((string) $job->charge) }}</span>@endcan
                                        @if (filled($job->bill_no)) · {{ $job->bill_no }} @endif
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($canIssue && $outside->isNotEmpty())
                <form method="POST" action="{{ route('production.order.jobout', $order) }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                    @csrf
                    <x-ui.select name="work_center_id" :label="__('production::field.job_worker')" placeholder="—"
                                 :options="$outside->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->name()])->all()" required />
                    <x-ui.field name="note" :label="__('production::field.sent_note')" maxlength="300" />
                    <x-ui.field name="on" type="date" :label="__('production::field.sent_on')" :value="now()->toDateString()" />
                    <div>
                        <x-ui.button type="submit" tone="primary" icon="send">{{ __('production::action.job_out') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    {{-- ⭐ তৈরি মালের পরিদর্শন (ধাপ ৫) — "পরিদর্শন লাগে" পণ্যের মাল তাকে উঠেই আটকানো, রায় মজুদের মান-পরীক্ষার পাতায় --}}
    @if ($inspections->isNotEmpty())
        <section id="qc" data-boxed data-inspections class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('production::section.qc') }}</h2>
            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.qc_note') }}</p>
            <div class="overflow-x-auto">
                <div role="table" aria-label="{{ __('production::section.qc') }}"
                     class="grid min-w-[30rem] grid-cols-[10rem_8rem_7rem_minmax(8rem,1fr)] gap-x-3 gap-y-2 text-sm">
                    <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                        <div role="columnheader">{{ __('production::field.qc_no') }}</div>
                        <div role="columnheader">{{ __('production::field.moved_on') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.qty') }}</div>
                        <div role="columnheader">{{ __('production::field.status') }}</div>
                    </div>
                    @foreach ($inspections as $inspection)
                        <div role="row" class="contents">
                            <div role="cell">
                                @can('inventory.qc.view')
                                    <a href="{{ route('inventory.qc.show', $inspection) }}" class="text-(--color-link) hover:underline">{{ $inspection->document_no }}</a>
                                @else
                                    {{ $inspection->document_no }}
                                @endcan
                            </div>
                            <div role="cell">{{ DateFormat::format($inspection->inspected_on) }}</div>
                            <div role="cell" class="num text-end">{{ $qty($inspection->inspected_qty) }}</div>
                            <div role="cell">{{ __('inventory::status.qc_'.$inspection->status) }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ⭐ আদর্শ বনাম আসল (ধাপ ৪) — ছাড়ার সময় আটকানো আদর্শ; বন্ধের পর পার্থক্য তিন ঘরে --}}
    @can('inventory.cost.view')
        @if (is_array($order->standard))
            <section data-boxed data-standard class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('production::section.standard') }}</h2>
                <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.std_material') }}</dt>
                        <dd class="num text-sm">৳{{ Money::format($order->standardMaterial()) }} · {{ __('production::field.actual') }} ৳{{ Money::format((string) $order->material_cost) }}</dd>
                    </div>
                    <div>
                        <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.std_conversion') }}</dt>
                        <dd class="num text-sm">৳{{ Money::format((string) $order->standard['conversion']) }} · {{ __('production::field.actual') }} ৳{{ Money::format((string) $order->conversion_cost) }}</dd>
                    </div>
                    <div>
                        <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.std_cost_per_unit') }}</dt>
                        <dd class="num text-sm font-semibold">৳{{ Money::format((string) $order->standardUnitCost()) }}</dd>
                    </div>
                    @if ($order->status === PO::CLOSED)
                        <div data-variances>
                            <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.variances') }}</dt>
                            <dd class="num text-sm">
                                {{ __('production::field.variance_price') }} ৳{{ Money::format((string) $order->variance_price) }} ·
                                {{ __('production::field.variance_qty') }} ৳{{ Money::format((string) $order->variance_qty) }} ·
                                {{ __('production::field.variance_conversion') }} ৳{{ Money::format((string) $order->variance_conversion) }}
                            </dd>
                        </div>
                    @endif
                </dl>
            </section>
        @endif
    @endcan

    @if ($order->moves->isNotEmpty())
        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('production::section.moves') }}</h2>
            <div class="overflow-x-auto">
                <div role="table" aria-label="{{ __('production::section.moves') }}"
                     class="grid min-w-[36rem] grid-cols-[8rem_minmax(12rem,2fr)_9rem_8rem_8rem] gap-x-3 gap-y-2 text-sm">
                    <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                        <div role="columnheader">{{ __('production::field.moved_on') }}</div>
                        <div role="columnheader">{{ __('production::field.line_product') }}</div>
                        <div role="columnheader">{{ __('production::field.move_kind') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.qty') }}</div>
                        <div role="columnheader" class="text-end">@can('inventory.cost.view'){{ __('production::field.cost') }}@endcan</div>
                    </div>
                    @foreach ($order->moves->sortBy('id') as $move)
                        <div role="row" class="contents">
                            <div role="cell">{{ DateFormat::format($move->moved_on) }}</div>
                            <div role="cell">{{ $move->product?->name() }}</div>
                            <div role="cell">{{ __('production::field.move_'.$move->kind) }}</div>
                            <div role="cell" class="num text-end">{{ $qty($move->qty) }}</div>
                            <div role="cell" class="num text-end">@can('inventory.cost.view')৳{{ Money::format((string) $move->cost) }}@endcan</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</x-layouts.app>
