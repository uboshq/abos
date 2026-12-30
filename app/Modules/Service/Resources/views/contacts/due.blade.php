{{-- ⭐ সার্ভিসের ফাঁক ১৩২ — আজ যাঁদের ফোন করার কথা ([[JobContactController::due()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.contacts_due') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.contacts_due')" :subtitle="__('service::field.contacts_due_hint')" />

<x-ui.filtered-list :filters="$filters" :placeholder="__('service::field.job_search')">
        <section data-boxed data-contacts-due class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($rows as $r)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-contact-due="{{ $r->job_card_id }}">
                    <div>
                        <a class="font-medium text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $r->job_card_id]) }}">{{ $r->job?->document_no }}</a>
                        · {{ $r->job?->customer_name }} · <span class="font-mono">{{ $r->job?->customer_phone }}</span>
                        <div class="text-xs text-(--color-ink-muted)">{{ __('service::field.contact_outcome_is.'.$r->outcome) }}{{ $r->note ? ' · '.$r->note : '' }}</div>
                    </div>
                    <x-ui.badge :tone="$r->next_at->isPast() ? 'danger' : 'pending'">{{ $r->next_at->format('d/m H:i') }}</x-ui.badge>
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        <x-ui.list-totals :rows="$rows" />
        <div class="mt-3">{{ $rows->links() }}</div>
    </section>
    </x-ui.filtered-list>
</x-layouts.app>
