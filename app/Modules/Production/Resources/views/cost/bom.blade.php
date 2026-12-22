{{--
    ⭐ এক BOM-এর আগাম খরচ — [[CostController::bom()]] / [[CostRollup::roll()]]; প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬।
    ⓘ সব অঙ্ক এক একক মূল পণ্যের জন্য। বানানো কাঁচামালের নিচের স্তর তার নিচে, স্তরের চিহ্নসহ; দরের উৎস পাশে (স্তর/ক্রয়মূল্য/বানানো)।
--}}
@php
    use App\Core\Support\DateFormat;
    use App\Core\Support\Money;

    $qty = fn ($v) => rtrim(rtrim(bcadd((string) $v, '0', 4), '0'), '.');
    $money = fn ($v) => Money::format(bcadd((string) $v, '0', 2));
    $lines = app(\App\Modules\Production\Services\CostRollup::class)->flatten($roll);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.cost_rollup') }} · {{ $bom->code }}</x-slot:title>

    <x-ui.page-header :title="__('production::menu.cost_rollup').' · '.$bom->code.' v'.$bom->version"
                      :subtitle="$bom->product?->name().' · '.__('production::message.cost_lead', ['day' => DateFormat::format($on)])">
        <x-slot:actions>
        <x-ui.button tone="secondary" icon="book" :href="route('production.bom.show', $bom)">{{ __('production::menu.boms') }}</x-ui.button>
        <x-ui.button tone="secondary" icon="swap" :href="route('production.cost.whatif')">{{ __('production::menu.cost_whatif') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.std_material') }}</dt>
                <dd class="num text-sm" data-cost-material>{{ $money($roll['material']) }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.std_conversion') }}</dt>
                <dd class="num text-sm" data-cost-conversion>{{ $money($roll['conversion']) }}</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.main_share') }}</dt>
                <dd class="num text-sm">{{ $qty($roll['main_share']) }}%</dd>
            </div>
            <div>
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.std_cost_per_unit') }}</dt>
                <dd class="num text-lg font-semibold" data-cost-unit="{{ bcadd((string) $perUnit, '0', 2) }}">{{ $money($perUnit) }}</dd>
            </div>
        </dl>
    </section>

    <section data-boxed class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-3 font-semibold">{{ __('production::section.cost_materials') }}</h2>
        @if ($lines === [])
            <p class="text-sm text-(--color-ink-muted)">{{ __('production::message.cost_no_inputs') }}</p>
        @else
            <div role="table" aria-label="{{ __('production::section.cost_materials') }}" class="grid text-sm" style="grid-template-columns: minmax(14rem, 2fr) 9rem 7rem 8rem 9rem; min-width: 48rem">
                    <div role="row" class="contents">
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.line_product') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.cost_source') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.qty') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.std_rate') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.std_value') }}</div>
                    </div>
                    @foreach ($lines as $l)
                        <div role="row" class="contents" data-cost-row="{{ $l['product']->code }}" data-cost-level="{{ $l['level'] }}">
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">
                                @if ($l['level'] > 0)<span class="text-(--color-ink-muted)" aria-hidden="true">{{ str_repeat('· ', $l['level']) }}↳</span>@endif
                                {{ $l['product']->name() }}
                                @if ($l['loop'])<span class="ms-1 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-1 text-2xs text-(--color-badge-danger-ink)">{{ __('production::field.cost_loop') }}</span>@endif
                            </div>
                            <div role="cell" class="px-2 py-1 text-(--color-ink-muted) border-t border-(--color-border)">{{ __('production::field.cost_source_'.$l['source']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $qty($l['qty']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $money($l['rate']) }}</div>
                            <div role="cell" @class(['border-t border-(--color-border)', 'num px-2 py-1 text-end', 'text-(--color-ink-muted)' => $l['level'] > 0])>{{ $money($l['value']) }}</div>
                        </div>
                    @endforeach
            </div>
            <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('production::message.cost_levels_note') }}</p>
        @endif
    </section>

    @if ($roll['steps'] !== [])
        <section data-boxed class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('production::section.bom_steps') }}</h2>
            <div role="table" aria-label="{{ __('production::section.bom_steps') }}" class="grid text-sm" style="grid-template-columns: minmax(10rem, 1fr) minmax(10rem, 1fr) 7rem 8rem 9rem; min-width: 46rem">
                    <div role="row" class="contents">
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.work_center') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.step_name') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.minutes') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.hourly_rate') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.std_value') }}</div>
                    </div>
                    @foreach ($roll['steps'] as $s)
                        <div role="row" class="contents">
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ $s['center'] }}</div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ $s['name'] }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $qty($s['minutes']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $money($s['hourly']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $money($s['cost']) }}</div>
                        </div>
                    @endforeach
            </div>
        </section>
    @endif
</x-layouts.app>
