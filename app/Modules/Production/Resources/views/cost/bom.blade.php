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
        <x-ui.button tone="secondary" icon="book" :href="route('production.bom.show', $bom)">{{ __('production::menu.boms') }}</x-ui.button>
        <x-ui.button tone="secondary" icon="swap" :href="route('production.cost.whatif')">{{ __('production::menu.cost_whatif') }}</x-ui.button>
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
                <dt class="text-2xs text-(--color-ink-muted)">{{ __('production::field.std_unit_cost') }}</dt>
                <dd class="num text-lg font-semibold" data-cost-unit="{{ bcadd((string) $roll['unit_cost'], '0', 2) }}">{{ $money($roll['unit_cost']) }}</dd>
            </div>
        </dl>
    </section>

    <section data-boxed class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-3 font-semibold">{{ __('production::section.cost_materials') }}</h2>
        @if ($lines === [])
            <p class="text-sm text-(--color-ink-muted)">{{ __('production::message.cost_no_inputs') }}</p>
        @else
            <table class="min-w-full border-collapse text-sm">
                <caption class="sr-only">{{ __('production::section.cost_materials') }}</caption>
                <thead class="text-2xs uppercase text-(--color-ink-muted)">
                    <tr>
                        <th scope="col" class="px-2 py-1 text-start">{{ __('production::field.line_product') }}</th>
                        <th scope="col" class="px-2 py-1 text-start">{{ __('production::field.cost_source') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.qty') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.std_rate') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.std_value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $l)
                        <tr class="border-t border-(--color-border)" data-cost-row="{{ $l['product']->code }}" data-cost-level="{{ $l['level'] }}">
                            <td class="px-2 py-1">
                                @if ($l['level'] > 0)<span class="text-(--color-ink-muted)" aria-hidden="true">{{ str_repeat('· ', $l['level']) }}↳</span>@endif
                                {{ $l['product']->name() }}
                                @if ($l['loop'])<span class="ms-1 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-1 text-2xs text-(--color-badge-danger-ink)">{{ __('production::field.cost_loop') }}</span>@endif
                            </td>
                            <td class="px-2 py-1 text-(--color-ink-muted)">{{ __('production::field.cost_source_'.$l['source']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $qty($l['qty']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $money($l['rate']) }}</td>
                            <td @class(['num px-2 py-1 text-end', 'text-(--color-ink-muted)' => $l['level'] > 0])>{{ $money($l['value']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('production::message.cost_levels_note') }}</p>
        @endif
    </section>

    @if ($roll['steps'] !== [])
        <section data-boxed class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('production::section.bom_steps') }}</h2>
            <table class="min-w-full border-collapse text-sm">
                <caption class="sr-only">{{ __('production::section.bom_steps') }}</caption>
                <thead class="text-2xs uppercase text-(--color-ink-muted)">
                    <tr>
                        <th scope="col" class="px-2 py-1 text-start">{{ __('production::field.work_center') }}</th>
                        <th scope="col" class="px-2 py-1 text-start">{{ __('production::field.step_name') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.minutes') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.hourly_rate') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.std_value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($roll['steps'] as $s)
                        <tr class="border-t border-(--color-border)">
                            <td class="px-2 py-1">{{ $s['center'] }}</td>
                            <td class="px-2 py-1">{{ $s['name'] }}</td>
                            <td class="num px-2 py-1 text-end">{{ $qty($s['minutes']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $money($s['hourly']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $money($s['cost']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-layouts.app>
