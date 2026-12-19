{{-- ⭐ C7 — পোর্টালে গ্রাহকের নিজের অভিযোগ ([[PortalSupportController]]) --}}
<x-sales::portal.layout :customer="$customer" :title="__('crm::portal.title')">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <h1 class="mb-3 text-lg font-semibold">{{ __('crm::portal.title') }}</h1>
    <a href="{{ route('crm.portal.create') }}"
       class="mb-4 block rounded-(--radius-field) bg-(--color-brand-500) px-4 py-3 text-center font-medium text-white">
        {{ __('crm::portal.new') }}
    </a>
    <a href="{{ route('crm.portal.help') }}" class="mb-4 block text-center text-sm text-(--color-link) hover:underline">{{ __('crm::portal.help') }}</a>
    <ul class="space-y-2">
        @forelse ($tickets as $ticket)
            <li data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
                <a class="text-(--color-link) hover:underline" href="{{ route('crm.portal.show', $ticket->public_id) }}">{{ $ticket->ticket_no }} · {{ $ticket->subject }}</a>
                <p class="text-xs text-(--color-ink-muted)">{{ __('crm::portal.status.' . $ticket->status) }} · {{ $ticket->created_at?->format('d M Y') }}</p>
            </li>
        @empty
            <li class="text-sm text-(--color-ink-muted)">{{ __('crm::portal.none') }}</li>
        @endforelse
    </ul>
    <div class="mt-3"><x-ui.pager :rows="$tickets" /></div>
    <x-ui.list-totals :rows="$tickets" />
</x-sales::portal.layout>
