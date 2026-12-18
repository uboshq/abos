{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — চুক্তির পাতা ([[AgreementController::show()]]): শর্ত, তথ্যপত্র আর ভাবার দিন, সই, শেষ, মাসের রয়্যালটি, পরিদর্শন --}}
@php
    $box = 'mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm';
    $royalty = (array) ($agreement->royalty ?? []);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $agreement->document_no }}</x-slot:title>
    <x-ui.page-header :title="$agreement->document_no.' — '.($agreement->franchisee?->name_bn ?: $agreement->franchisee?->name_en)"
        :subtitle="__('beauty::franchise.type.'.$agreement->type).' · '.__('beauty::franchise.state.'.$agreement->state)" />

    @if ($clashes !== [])
        <p class="mb-2" data-franchise-clash><x-ui.badge tone="danger">{{ __('beauty::franchise.v.territory_taken', ['docs' => implode(', ', $clashes)]) }}</x-ui.badge></p>
    @endif
    @foreach ($behind as $b)
        <p class="mb-2" data-franchise-behind><x-ui.badge tone="pending">{{ __('beauty::franchise.behind', ['by' => $b['by'], 'want' => $b['want'], 'have' => $b['have']]) }}</x-ui.badge></p>
    @endforeach

    <section data-boxed data-franchise-terms class="{{ $box }}">
        <table class="ui-list w-full">
            <tbody>
                <tr><th class="text-start">{{ __('beauty::franchise.f.franchisee') }}</th><td>{{ $agreement->franchisee?->name_bn ?: $agreement->franchisee?->name_en }}</td></tr>
                @if ($agreement->parent)<tr><th class="text-start">{{ __('beauty::franchise.f.parent') }}</th><td>{{ $agreement->parent->document_no }}</td></tr>@endif
                <tr><th class="text-start">{{ __('beauty::franchise.f.areas') }}</th><td>{{ implode(', ', (array) (($agreement->territory ?? [])['areas'] ?? [])) ?: '—' }} @if ($agreement->exclusive)<x-ui.badge tone="info">{{ __('beauty::franchise.f.exclusive') }}</x-ui.badge>@endif</td></tr>
                <tr><th class="text-start">{{ __('beauty::franchise.f.starts_on') }}</th><td>{{ $agreement->starts_on?->format('d/m/Y') }} – {{ $agreement->ends_on?->format('d/m/Y') ?? '—' }}</td></tr>
                <tr><th class="text-start">{{ __('beauty::franchise.f.initial_fee') }}</th><td>{{ \App\Core\Support\Money::format((string) $agreement->initial_fee) }}</td></tr>
                <tr><th class="text-start">{{ __('beauty::franchise.f.royalty_mode') }}</th><td data-franchise-royalty>{{ __('beauty::franchise.mode.'.($royalty['mode'] ?? 'percent')) }}
                    @if (isset($royalty['percent'])) · {{ $royalty['percent'] }}% @endif
                    @if (isset($royalty['fixed'])) · {{ \App\Core\Support\Money::format((string) $royalty['fixed']) }} @endif
                    @if (isset($royalty['minimum'])) · {{ __('beauty::franchise.f.royalty_minimum') }} {{ \App\Core\Support\Money::format((string) $royalty['minimum']) }} @endif
                    @foreach ((array) ($royalty['tiers'] ?? []) as $t) · {{ \App\Core\Support\Money::format((string) $t['from']) }}+ = {{ $t['percent'] }}% @endforeach</td></tr>
                <tr><th class="text-start">{{ __('beauty::franchise.f.marketing_percent') }}</th><td>{{ $agreement->marketing_percent }}%</td></tr>
                <tr><th class="text-start">{{ __('beauty::franchise.f.price_mode') }}</th><td>{{ __('beauty::franchise.price.'.$agreement->price_mode) }}</td></tr>
                <tr><th class="text-start">{{ __('beauty::franchise.f.data_sharing') }}</th><td>{{ __('beauty::franchise.share.'.$agreement->data_sharing) }} · {{ __('beauty::franchise.f.exit_data') }}: {{ __('beauty::franchise.exit.'.$agreement->exit_data) }}</td></tr>
                @if ($agreement->end_reason)<tr><th class="text-start">{{ __('beauty::franchise.f.end_reason') }}</th><td>{{ $agreement->end_reason }}</td></tr>@endif
            </tbody>
        </table>
    </section>

    {{-- তথ্যপত্র আর ভাবার দিন --}}
    <section data-boxed data-franchise-disclosures class="{{ $box }}">
        <h2 class="font-semibold">{{ __('beauty::franchise.disclosures') }}</h2>
        <table class="ui-list mt-2 w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('beauty::franchise.f.version') }}</th><th class="text-start">{{ __('beauty::franchise.f.given_on') }}</th><th class="text-start">{{ __('beauty::franchise.f.acknowledged_on') }}</th><th class="text-start">{{ __('beauty::franchise.f.cooling_ends') }}</th></tr></thead>
            <tbody>
                @forelse ($agreement->disclosures as $d)
                    <tr class="border-t border-(--color-border)" data-disclosure="{{ $d->id }}">
                        <td>{{ $d->version }}</td><td>{{ $d->given_on->format('d/m/Y') }}</td>
                        <td>
                            @if ($d->acknowledged_on)
                                {{ $d->acknowledged_on->format('d/m/Y') }}
                            @else
                                @can('beauty.franchise.manage')
                                    <form method="POST" action="{{ route('beauty.franchise.acknowledge', ['agreement' => $agreement->id, 'disclosure' => $d->id]) }}" class="print-hide flex items-end gap-1">
                                        @csrf
                                        <x-ui.date name="acknowledged_on" :value="today()->toDateString()" />
                                        <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.acknowledge') }}</x-ui.button>
                                    </form>
                                @endcan
                            @endif
                        </td>
                        <td>{{ $d->coolingEnds()->format('d/m/Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('beauty::franchise.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$agreement->disclosures" />
        @can('beauty.franchise.manage')
            @if (in_array($agreement->state, ['draft', 'disclosed'], true))
                <form method="POST" action="{{ route('beauty.franchise.disclose', ['agreement' => $agreement->id]) }}" data-disclose-form class="print-hide mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <x-ui.field name="version" :label="__('beauty::franchise.f.version')" required />
                    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.given_on') }}</span><x-ui.date name="given_on" :value="today()->toDateString()" required /></label>
                    <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.disclose') }}</x-ui.button>
                </form>
            @endif
            @if ($agreement->state === 'disclosed')
                <form method="POST" action="{{ route('beauty.franchise.sign', ['agreement' => $agreement->id]) }}" data-sign-form class="print-hide mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.signed_on') }}</span><x-ui.date name="signed_on" :value="today()->toDateString()" required /></label>
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::franchise.sign') }}</x-ui.button>
                </form>
            @endif
            @if ($agreement->isLive())
                <details class="print-hide mt-2">
                    <summary class="cursor-pointer">{{ __('beauty::franchise.end') }}</summary>
                    <form method="POST" action="{{ route('beauty.franchise.end', ['agreement' => $agreement->id]) }}" data-end-form class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <x-ui.select name="end_kind" :label="__('beauty::franchise.f.state')" :selected="'ended'" :options="['ended' => __('beauty::franchise.state.ended'), 'terminated' => __('beauty::franchise.state.terminated')]" />
                        <x-ui.field name="end_reason" :label="__('beauty::franchise.f.end_reason')" required />
                        <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.ends_on') }}</span><x-ui.date name="end_on" :value="today()->toDateString()" required /></label>
                        <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.end') }}</x-ui.button>
                    </form>
                </details>
            @endif
        @endcan
    </section>

    {{-- মাসের রয়্যালটি --}}
    <section data-boxed data-franchise-runs class="{{ $box }}">
        <h2 class="font-semibold">{{ __('beauty::franchise.runs') }}</h2>
        <table class="ui-list mt-2 w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('beauty::franchise.f.period') }}</th><th class="text-end">{{ __('beauty::franchise.f.net_sales') }}</th><th class="text-end">{{ __('beauty::franchise.f.royalty') }}</th><th class="text-end">{{ __('beauty::franchise.f.marketing') }}</th><th class="text-end">{{ __('beauty::franchise.f.vat') }}</th><th class="text-end">{{ __('beauty::franchise.f.wht') }}</th><th class="text-end">{{ __('beauty::franchise.f.total_due') }}</th><th class="text-start">{{ __('beauty::franchise.f.state') }}</th></tr></thead>
            <tbody>
                @forelse ($agreement->runs as $r)
                    <tr class="border-t border-(--color-border)" data-run="{{ $r->period }}">
                        <td>{{ $r->period }}</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $r->net_sales) }}</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $r->royalty) }}@if (isset($r->workings['minimum_applied'])) <x-ui.badge tone="info">{{ __('beauty::franchise.f.royalty_minimum') }}</x-ui.badge>@endif</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $r->marketing) }}</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $r->vat) }}</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $r->wht) }}</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $r->total_due) }}@if (isset($r->workings['bida_warning'])) <x-ui.badge tone="danger" data-bida-warning>{{ __('beauty::franchise.bida') }}</x-ui.badge>@endif</td>
                        <td>{{ __('beauty::franchise.run_state.'.$r->state) }}
                            <a href="{{ route('beauty.franchise.royalty.statement', ['agreement' => $agreement->id, 'run' => $r->id]) }}" target="_blank" class="print-hide text-(--color-link) hover:underline" data-royalty-print>{{ __('beauty::franchise.rs.print') }}</a>
                            @if ($r->state === 'draft')
                                @can('beauty.franchise.royalty')
                                    <form method="POST" action="{{ route('beauty.franchise.approve', ['agreement' => $agreement->id, 'run' => $r->id]) }}" class="print-hide inline">
                                        @csrf
                                        <button type="submit" class="text-(--color-link) hover:underline">{{ __('beauty::franchise.approve') }}</button>
                                    </form>
                                @endcan
                            @endif
                            @if ($r->state === 'approved')
                                @can('beauty.franchise.royalty')
                                    <form method="POST" action="{{ route('beauty.franchise.invoice', ['agreement' => $agreement->id, 'run' => $r->id]) }}" class="print-hide inline" data-run-invoice>
                                        @csrf
                                        <button type="submit" class="text-(--color-link) hover:underline">{{ __('beauty::franchise.rs.invoice') }}</button>
                                    </form>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-(--color-ink-muted)">{{ __('beauty::franchise.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$agreement->runs" />
        @can('beauty.franchise.royalty')
            <form method="POST" action="{{ route('beauty.franchise.run', ['agreement' => $agreement->id]) }}" data-run-form class="print-hide mt-2 flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.field name="period" :label="__('beauty::franchise.f.period')" :value="$lastMonth" :hint="__('beauty::franchise.h.period')" required />
                <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.run') }}</x-ui.button>
            </form>
        @endcan
    </section>

    {{-- পরিদর্শন --}}
    <section data-boxed data-franchise-inspections class="{{ $box }}">
        <h2 class="font-semibold">{{ __('beauty::franchise.inspections') }}</h2>
        <table class="ui-list mt-2 w-full">
            <tbody>
                @forelse ($inspections as $i)
                    <tr class="border-t border-(--color-border)"><td><a class="text-(--color-link) hover:underline" href="{{ route('beauty.franchise.inspection', ['inspection' => $i->id]) }}">{{ $i->inspected_at->format('d/m/Y') }}</a></td><td>{{ $i->branch?->name_bn ?: $i->branch?->name_en }}</td><td>{{ $i->checklist?->name }}</td>
                        <td class="text-end"><x-ui.badge :tone="bccomp((string) $i->score, '80', 2) >= 0 ? 'success' : (bccomp((string) $i->score, '60', 2) >= 0 ? 'pending' : 'danger')">{{ $i->score }}</x-ui.badge></td></tr>
                @empty
                    <tr><td class="text-(--color-ink-muted)">{{ __('beauty::franchise.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$inspections" />
        <p class="print-hide mt-2"><a class="text-(--color-link) hover:underline" href="{{ route('beauty.franchise.inspections') }}" data-inspections-link>{{ __('beauty::franchise.insp.title') }}</a></p>
    </section>
</x-layouts.app>
