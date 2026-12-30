{{-- ⭐ সার্ভিসের ফাঁক ১৫৮ — বিমা দাবির তালিকা ([[InsuranceClaimController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.insurance') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.insurance')" :subtitle="__('service::field.insurance_book_only')" />

    <div class="mb-4 grid gap-2 sm:grid-cols-4" data-insurance-totals>
        @foreach (\App\Modules\Service\Models\InsuranceClaim::STATES as $s)
            <a href="{{ route('service.insurance.index', ['state' => $s]) }}" data-insurance-total="{{ $s }}"
               class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 text-sm {{ $state === $s ? 'ring-2 ring-(--color-brand-600)' : '' }}">
                <div class="font-semibold">{{ __('service::field.insurance_state_is.'.$s) }} · {{ (int) ($totals[$s]->n ?? 0) }}</div>
                <div class="tabular-nums text-(--color-ink-muted)">{{ \App\Core\Support\Money::format((string) ($totals[$s]->claimed ?? '0')) }}
                    / {{ \App\Core\Support\Money::format((string) ($totals[$s]->approved ?? '0')) }}</div>
            </a>
        @endforeach
    </div>

<x-ui.filtered-list :filters="$filters" :placeholder="__('service::field.job_search')">
        <section data-boxed data-insurance-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($claims as $c)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-insurance-row="{{ $c->id }}">
                    <span>
                        <a class="font-medium text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $c->job_card_id]) }}">{{ $c->job?->document_no }}</a>
                        · {{ $c->job?->customer_name }} · {{ $c->insurer }} · {{ $c->policy_no }} · {{ $c->filed_on?->format('d M Y') }}
                    </span>
                    <span class="flex items-center gap-2 tabular-nums">
                        {{ \App\Core\Support\Money::format((string) $c->claimed_amount) }}
                        <x-ui.badge :tone="$c->tone()">{{ __('service::field.insurance_state_is.'.$c->state) }}</x-ui.badge>
                    </span>
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        <x-ui.list-totals :rows="$claims" />
        <div class="mt-3">{{ $claims->links() }}</div>
    </section>
    </x-ui.filtered-list>
</x-layouts.app>
