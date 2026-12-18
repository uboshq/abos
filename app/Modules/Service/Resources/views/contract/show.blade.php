{{-- ⭐ S6 — একটা সেবা চুক্তি: যন্ত্র, সূচি, জব, বিল ([[ContractController]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Service\Models\Contract;
    use App\Modules\Service\Models\ContractVisit;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $state = $contract->state();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $contract->document_no }}</x-slot:title>
    <x-ui.errors />

    <x-ui.page-header :title="$contract->document_no.' · '.$contract->title" :subtitle="__('service::field.contract_kind_is.'.$contract->kind).' · '.__('service::field.contract_state_is.'.$state)">
        <x-slot:actions>
            @can('update', $contract)
                <x-ui.button tone="secondary" :href="route('service.contract.edit', ['contract' => $contract->id])">{{ __('service::field.edit') }}</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <section data-boxed class="{{ $box }} grid gap-2 text-sm sm:grid-cols-3">
        <div>{{ __('service::field.customer') }}: <b>{{ $contract->customer?->nameWithPoint() }}</b> · {{ $contract->customer?->phone }}</div>
        <div>{{ __('service::field.contract_period') }}: {{ $contract->starts_on->format('d/m/Y') }} – {{ $contract->ends_on->format('d/m/Y') }}</div>
        <div>{{ __('service::field.price') }}: ৳{{ Money::format((string) $contract->price) }} · {{ __('service::field.covers_is.'.$contract->covers) }}</div>
        @if ($contract->invoice)
            <div>{{ __('service::field.bill') }}: <a class="text-(--color-link) underline" href="{{ route('sales.invoice.show', ['invoice' => $contract->invoice->id]) }}">{{ $contract->invoice->document_no }}</a></div>
        @endif
        @if ($contract->cancel_reason)<div class="sm:col-span-3 text-(--color-danger)">{{ $contract->cancel_reason }}</div>@endif
        @if ($contract->terms)<div class="sm:col-span-3 whitespace-pre-line text-(--color-ink-muted)">{{ $contract->terms }}</div>@endif
    </section>

    @can('manage', $contract)
        @if ($contract->status === Contract::DRAFT)
            <form method="POST" action="{{ route('service.contract.activate', ['contract' => $contract->id]) }}" class="{{ $box }} mt-4 grid gap-2 sm:grid-cols-3">
                @csrf
                <x-ui.select name="warehouse_id" :label="__('service::field.warehouse')" :options="$warehouses" placeholder="—" />
                <div class="self-end"><x-ui.button type="submit" tone="primary">{{ __('service::field.contract_activate') }}</x-ui.button></div>
                <p class="text-xs text-(--color-ink-muted) sm:col-span-3">{{ __('service::field.contract_activate_hint') }}</p>
            </form>
        @elseif ($contract->status === Contract::ACTIVE)
            {{-- ⭐ ফাঁক ১০৩ — নবায়ন --}}
            @if ($contract->renewedBy && $contract->renewedBy->status !== Contract::CANCELLED)
                <p class="{{ $box }} mt-4 text-sm">{{ __('service::field.contract_renewed_by') }}: <a class="text-(--color-link) underline" href="{{ route('service.contract.show', ['contract' => $contract->renewedBy->id]) }}">{{ $contract->renewedBy->document_no }}</a></p>
            @else
                <form method="POST" action="{{ route('service.contract.renew', ['contract' => $contract->id]) }}" class="{{ $box }} mt-4" data-contract-renew>
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.contract_renew') }}</x-ui.button>
                </form>
            @endif
            <form method="POST" action="{{ route('service.contract.cancel', ['contract' => $contract->id]) }}" class="{{ $box }} mt-4 grid gap-2 sm:grid-cols-3">
                @csrf
                <div class="sm:col-span-2"><x-ui.field name="cancel_reason" :label="__('service::field.cancel_reason')" required /></div>
                <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.contract_cancel') }}</x-ui.button></div>
            </form>
        @endif
    @endcan

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section data-boxed class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.devices') }} ({{ $contract->items->count() }})</h2>
            <ul class="grid gap-1 text-sm">
                @foreach ($contract->items as $item)
                    <li><b>{{ $item->code }}</b> · {{ trim($item->brand.' '.$item->model) }}@if ($item->location) · {{ $item->location }}@endif</li>
                @endforeach
            </ul>
        </section>

        <section data-boxed class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.visits') }}</h2>
            <ul class="grid gap-2 text-sm">
                @forelse ($contract->visits as $v)
                    <li class="flex flex-wrap items-center gap-2">
                        <span class="tabular-nums">{{ $v->due_on->format('d/m/Y') }}</span>
                        <x-ui.badge :tone="$v->state === ContractVisit::DONE ? 'success' : ($v->state === ContractVisit::DUE ? ($v->due_on->isPast() ? 'danger' : 'pending') : 'draft')">{{ __('service::field.visit_state_is.'.$v->state) }}</x-ui.badge>
                        @if ($v->note)<span class="text-(--color-ink-muted)">{{ $v->note }}</span>@endif
                        {{-- ⭐ ফাঁক ৮৫ — নিজে খোলা কাজ ([[ContractVisits]]) --}}
                        @if ($v->job)<a href="{{ route('service.job.show', ['job' => $v->job->id]) }}" class="text-xs text-(--color-link) hover:underline">{{ __('service::field.pm_job') }} {{ $v->job->document_no }}</a>@endif
                        @if ($v->state === ContractVisit::DUE)
                            @can('manage', $contract)
                                <form method="POST" action="{{ route('service.contract.visit', ['visit' => $v->id]) }}" class="flex flex-wrap items-center gap-1">
                                    @csrf
                                    <input name="note" aria-label="{{ __('service::field.note') }}" placeholder="{{ __('service::field.note') }}" class="h-8 w-32 rounded-(--radius-field) border border-(--color-border) px-2 text-xs">
                                    <button type="submit" name="state" value="done" class="text-xs font-medium text-(--color-link) hover:underline">{{ __('service::field.visit_state_is.done') }}</button>
                                    <button type="submit" name="state" value="skipped" class="text-xs font-medium text-(--color-link) hover:underline">{{ __('service::field.visit_state_is.skipped') }}</button>
                                </form>
                            @endcan
                        @endif
                    </li>
                @empty
                    <li class="text-(--color-ink-muted)">{{ __('service::message.no_visits') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    @if ($jobs->isNotEmpty())
        <section data-boxed class="{{ $box }} mt-4">
            <h2 class="mb-2 font-semibold">{{ __('service::field.contract_jobs') }}</h2>
            <ul class="grid gap-1 text-sm">
                @foreach ($jobs as $j)
                    <li><a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $j->id]) }}">{{ $j->document_no }}</a>
                        · {{ $j->received_at?->format('d/m/Y') }} · {{ $j->deviceName() }} · {{ __('service::field.state_is.'.$j->status) }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ⭐ ফাঁক ২৭৮ — চুক্তির আওতার যন্ত্র: কোনটা চালু, কবে সার্ভিস বাকি --}}
    @if ($equipment->isNotEmpty())
        <section data-boxed class="{{ $box }} mt-4" data-contract-equipment>
            <h2 class="mb-2 font-semibold">{{ __('service::field.contract_equipment', ['n' => $equipment->count()]) }}
                {{-- ⭐ ফাঁক ৩১৩ — চুক্তির কথা রাখা হচ্ছে কি না: সার্ভিসের দিন পেরোনো যন্ত্র --}}
                @php($late = $equipment->filter(fn ($e) => $e->is_active && $e->isDue())->count())
                @if ($late > 0)<x-ui.badge tone="danger" data-contract-overdue>{{ __('service::field.contract_overdue_machines', ['n' => $late]) }}</x-ui.badge>@endif
                {{-- ⭐ ফাঁক ৩৪৩ — চুক্তির সময়ে চালু থাকা --}}
                @if ($uptime['pct'] !== null)<x-ui.badge :tone="$uptime['hours'] > 0 ? 'pending' : 'success'" data-contract-uptime>{{ __('service::field.contract_uptime', ['pct' => $uptime['pct'], 'hours' => $uptime['hours']]) }}</x-ui.badge>@endif</h2>
            <ul class="grid gap-1 text-sm">
                @foreach ($equipment as $e)
                    <li><a class="text-(--color-link) hover:underline" href="{{ route('service.equipment.show', ['equipment' => $e->id]) }}">{{ $e->tagNo() }}</a>
                        · {{ $e->name }} {{ $e->serial_no }} · {{ $e->location ?? '—' }}
                        · {{ __('service::field.equipment_dates', ['last' => $e->last_service_on?->format('d/m/Y') ?? '—', 'next' => $e->next_service_on?->format('d/m/Y') ?? '—']) }}
                        @unless ($e->is_active) <x-ui.badge tone="draft">{{ __('service::field.bulletin_is_off') }}</x-ui.badge> @endunless
                        @if ($e->is_active && $e->isDue()) <x-ui.badge tone="danger">{{ __('service::field.equipment_overdue') }}</x-ui.badge> @endif
                        @if ($e->openDowntime) <x-ui.badge tone="danger" data-contract-down>{{ __('service::field.equipment_down_since', ['date' => $e->openDowntime->down_at->format('d/m/Y H:i')]) }}</x-ui.badge> @endif</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
