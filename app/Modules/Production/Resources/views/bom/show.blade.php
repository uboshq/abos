{{-- ⭐ এক BOM-এর পাতা — সারি (অপচয় ধরে আসল পরিমাণসহ) আর একই কোডের সব সংস্করণ --}}
@php
    $qty = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:header>
        <x-ui.page-header :title="$bom->code.' · v'.$bom->version" :subtitle="$bom->product?->name()"
                          :more="\App\Modules\Production\Support\ProductionRowMenu::bom($bom, $used)">
            <x-slot:actions>
            @can('inventory.cost.view')
                <x-ui.button tone="secondary" icon="wallet" :href="route('production.bom.cost', $bom)" data-cost-link>
                    {{ __('production::menu.cost_rollup') }}
                </x-ui.button>
            @endcan
            @can('production.order.manage')
                @if ($bom->is_active)
                    <x-ui.button tone="primary" icon="plus" :href="route('production.order.create', ['bom' => $bom->id])">
                        {{ __('production::action.new_order') }}
                    </x-ui.button>
                @endif
            @endcan
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>

    {{-- ⓘ ভেঙে ফেরত (unbuild) আর ECO-র ফর্ম এখানেই — না হলে আটকানোর কারণ কেউ দেখত না --}}
    <x-ui.errors />

    <x-ui.saved />
    @if (session('notice'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">
            {{ session('notice') }}
        </div>
    @endif

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.product') }}</dt>
                <dd class="text-sm">{{ $bom->product?->name() }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.yield_qty') }}</dt>
                <dd class="num text-sm">{{ $qty($bom->yield_qty) }} {{ $bom->product?->unit?->name() }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.state') }}</dt>
                <dd class="text-sm">{{ $bom->is_active ? __('production::field.active') : __('production::field.inactive') }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.purpose') }}</dt>
                <dd class="text-sm" data-bom-purpose="{{ $bom->purpose }}">{{ __('production::field.purpose_'.($bom->purpose ?: 'make')) }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.backflush') }}</dt>
                <dd class="text-sm" data-bom-backflush="{{ $bom->backflush ? 'on' : 'off' }}">{{ $bom->backflush ? __('production::field.backflush_on') : __('production::field.backflush_off') }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.used') }}</dt>
                <dd class="text-sm">{{ $used ? __('production::field.used_yes') : __('production::field.used_no') }}</dd>
            </div>
            @if ($bom->note)
                <div class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.note') }}</dt>
                    <dd class="text-sm">{{ $bom->note }}</dd>
                </div>
            @endif
        </dl>
    </section>

    <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-3 font-semibold">{{ __('production::section.bom_lines') }}</h2>

        <div class="overflow-x-auto">
            <div role="table" aria-label="{{ __('production::section.bom_lines') }}"
                 class="grid min-w-[36rem] grid-cols-[minmax(12rem,2fr)_9rem_8rem_7rem_8rem] gap-x-3 gap-y-2 text-sm">
                <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                    <div role="columnheader">{{ __('production::field.line_product') }}</div>
                    <div role="columnheader">{{ __('production::field.kind') }}</div>
                    <div role="columnheader" class="text-end">{{ __('production::field.qty') }}</div>
                    <div role="columnheader" class="text-end">{{ __('production::field.scrap_percent') }}</div>
                    <div role="columnheader" class="text-end">{{ __('production::field.gross_qty') }}</div>
                </div>
                @foreach ($bom->lines as $line)
                    <div role="row" class="contents">
                        <div role="cell">{{ $line->product?->name() }}
                            @if ($line->substitute)<span class="block text-xs text-(--color-ink-muted)" data-bom-substitute>{{ __('production::field.substitute_line', ['name' => $line->substitute->name(), 'ratio' => $qty($line->substitute_ratio)]) }}</span>@endif
                        </div>
                        <div role="cell">{{ __('production::field.kind_'.$line->kind) }}</div>
                        <div role="cell" class="num text-end">{{ $qty($line->qty) }} {{ $line->product?->unit?->name() }}</div>
                        <div role="cell" class="num text-end">{{ $qty($line->scrap_percent) }}%</div>
                        <div role="cell" class="num text-end">{{ $line->kind === 'input' ? $qty(bcadd($line->grossQty(), '0', 4)) : $qty($line->qty) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @if ($bom->steps->isNotEmpty())
        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('production::section.bom_steps') }}</h2>
            <div class="overflow-x-auto">
                <div role="table" aria-label="{{ __('production::section.bom_steps') }}"
                     class="grid min-w-[36rem] grid-cols-[minmax(10rem,1.5fr)_minmax(10rem,1.5fr)_8rem_8rem] gap-x-3 gap-y-2 text-sm">
                    <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                        <div role="columnheader">{{ __('production::field.work_center') }}</div>
                        <div role="columnheader">{{ __('production::field.step_name') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.minutes') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.setup_minutes') }}</div>
                    </div>
                    @foreach ($bom->steps as $step)
                        <div role="row" class="contents">
                            <div role="cell">{{ $step->workCenter?->code }} · {{ $step->workCenter?->name() }}</div>
                            <div role="cell">{{ $step->name }}
                                @if ($step->qcSpec)<span class="ms-1 rounded-(--radius-field) bg-(--color-badge-info-bg) px-1 text-2xs text-(--color-badge-info-ink)" data-qc-point>{{ __('production::field.qc_point') }}: {{ $step->qcSpec->code }}</span>@endif
                            </div>
                            <div role="cell" class="num text-end">{{ $qty($step->minutes) }}</div>
                            <div role="cell" class="num text-end">{{ $qty($step->setup_minutes) }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($versions->count() > 1)
        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('production::section.versions') }}</h2>
            <ul class="flex flex-wrap gap-2 text-sm">
                @foreach ($versions as $v)
                    <li>
                        <a href="{{ route('production.bom.show', $v) }}" @if ($v->is($bom)) aria-current="page" @endif
                           class="inline-flex min-h-(--spacing-touch) items-center rounded-(--radius-field) border border-(--color-border) px-3
                                  {{ $v->is($bom) ? 'font-semibold' : '' }}">
                            v{{ $v->version }} · {{ $v->is_active ? __('production::field.active') : __('production::field.inactive') }}
                            @if ($v->effective_from || $v->effective_to)
                                <span class="ms-1 text-(--color-ink-muted)">({{ $v->effective_from ? \App\Core\Support\DateFormat::format($v->effective_from) : '…' }} – {{ $v->effective_to ? \App\Core\Support\DateFormat::format($v->effective_to) : '…' }})</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    {{-- ⭐ ভেঙে আলাদা করা (দ্বিতীয় ভাগ) — তৈরি মাল মজুদ থেকে বেরিয়ে এই BOM-এর কাঁচামাল ফেরত; কেবল সাধারণ BOM-এ --}}
    @can('production.order.manage')
        @if (($bom->purpose ?: 'make') === 'make')
            <section id="unbuild" data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-1 font-semibold">{{ __('production::section.unbuild') }}</h2>
                <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">{{ __('production::message.unbuild_note') }}</p>
                <form method="POST" action="{{ route('production.bom.unbuild', $bom) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end"
                      data-confirm="{{ __('production::message.unbuild_sure') }}">
                    @csrf
                    <x-ui.field name="qty" :id="'unbuild-qty'" type="number" numeric step="0.0001" min="0.0001" required
                                :label="__('production::field.unbuild_qty').($bom->product?->unit ? ' ('.$bom->product->unit->name().')' : '')" />
                    <x-ui.select name="warehouse_id" :label="__('production::field.warehouse')"
                                 :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => $w->name()])->all()"
                                 :selected="$warehouses->firstWhere('is_default', true)?->id" required />
                    <x-ui.field name="note" :id="'unbuild-note'" :label="__('production::field.note')" maxlength="300" />
                    <div>
                        <x-ui.button type="submit" tone="danger" icon="refresh">{{ __('production::action.unbuild') }}</x-ui.button>
                    </div>
                </form>
            </section>
        @endif
    @endcan

    {{-- ⭐ বদলের প্রস্তাব (ECO) — নম্বর, কোন সংস্করণ থেকে কোনটায়, কবে থেকে, কেন, অবস্থা; খোলাটায় পাঠানো আর বাতিল ([[BomChanges]]) --}}
    @if ($changes->isNotEmpty())
        <section data-boxed data-bom-changes class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('production::section.bom_changes') }}</h2>
            <div class="overflow-x-auto">
            <div role="table" aria-label="{{ __('production::doc.bom_change') }}" class="grid gap-x-3 gap-y-1 text-sm"
                 style="grid-template-columns: 8rem 8rem 8rem minmax(10rem, 1fr) 8rem; min-width: 44rem">
                <div role="row" class="contents text-2xs text-(--color-ink-muted)">
                    <div role="columnheader">{{ __('production::doc.bom_change') }}</div>
                    <div role="columnheader">{{ __('production::field.eco_versions') }}</div>
                    <div role="columnheader">{{ __('production::field.effective_from') }}</div>
                    <div role="columnheader">{{ __('production::field.eco_reason') }}</div>
                    <div role="columnheader">{{ __('production::field.state') }}</div>
                </div>
                @foreach ($changes as $c)
                    <div role="row" class="contents" data-eco="{{ $c->document_no }}" data-eco-status="{{ $c->status }}">
                        <div role="cell" class="border-t border-(--color-border) py-1">{{ $c->document_no }}</div>
                        <div role="cell" class="border-t border-(--color-border) py-1">v{{ $c->fromBom?->version }} → <a class="text-(--color-link) underline" href="{{ route('production.bom.show', $c->bom_id) }}">v{{ $c->bom?->version }}</a></div>
                        <div role="cell" class="border-t border-(--color-border) py-1">{{ $c->effective_from ? \App\Core\Support\DateFormat::format($c->effective_from) : '—' }}</div>
                        <div role="cell" class="border-t border-(--color-border) py-1">{{ $c->reason }}</div>
                        <div role="cell" class="border-t border-(--color-border) py-1">{{ __('production::field.eco_status_'.$c->status) }}</div>
                    </div>
                        @if ($c->isOpen() && (int) $c->bom_id === (int) $bom->id)
                            @can('production.bom.manage')
                                <div role="row" class="contents"><div role="cell" class="pb-3" style="grid-column: 1 / -1">
                                    <form method="POST" action="{{ route('production.bom.eco_submit', $c) }}" class="grid gap-3 sm:grid-cols-4 sm:items-end" data-eco-submit>
                                        @csrf
                                        <x-ui.field name="effective_from" type="date" :label="__('production::field.effective_from')" :value="old('effective_from', now()->toDateString())" required />
                                        <div class="sm:col-span-2">
                                            <x-ui.field name="reason" :label="__('production::field.eco_reason')" :value="old('reason', $c->reason)" maxlength="500" />
                                        </div>
                                        <div><x-ui.button type="submit" tone="primary" icon="check">{{ __('production::action.eco_submit') }}</x-ui.button></div>
                                    </form>
                                    <form method="POST" action="{{ route('production.bom.eco_cancel', $c) }}" class="mt-2">
                                        @csrf
                                        <x-ui.button type="submit" tone="secondary" icon="x">{{ __('production::action.eco_cancel') }}</x-ui.button>
                                    </form>
                                </div></div>
                            @endcan
                        @endif
                @endforeach
            </div>
            </div>
        </section>
    @endif
</x-layouts.app>
