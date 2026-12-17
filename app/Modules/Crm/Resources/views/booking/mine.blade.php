{{-- ⭐ গ্রাহকের নিজের সাক্ষাৎ — নিশ্চিত, বা বাতিল ([[BookingPublicController::mine()]]) --}}
<x-auth.plain :title="$page->title" :lead="$company?->name() ?? ''">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <dl class="mb-4 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
        <dt class="text-(--color-ink-muted)">{{ __('crm::booking.when') }}</dt>
        <dd class="tabular-nums">{{ $booking->starts_at->format('D, d M Y, H:i') }}–{{ $booking->ends_at->format('H:i') }}</dd>
        @if ($page->location)
            <dt class="text-(--color-ink-muted)">{{ __('crm::booking.location') }}</dt>
            <dd>{{ $page->location }}</dd>
        @endif
        <dt class="text-(--color-ink-muted)">{{ __('crm::booking.state') }}</dt>
        <dd>{{ __('crm::booking.status.' . $booking->status) }}</dd>
    </dl>

    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::booking.keep_link') }}</p>

    @if ($canCancel)
        <form method="POST" action="{{ route('crm.book.cancel', $cancel) }}">
            @csrf
            <x-ui.button type="submit" tone="secondary">{{ __('crm::booking.cancel_mine') }}</x-ui.button>
        </form>
    @endif
</x-auth.plain>
