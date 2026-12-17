{{-- ⭐ নিজের নাম লেখানো — কোড, অনলাইন লিংক, বাতিল ([[EventPublicController::mine()]]) --}}
<x-auth.plain :title="$event->title" :lead="$company?->name() ?? ''">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <dl class="mb-4 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
        <dt class="text-(--color-ink-muted)">{{ __('crm::event.when') }}</dt>
        <dd class="tabular-nums">{{ $event->starts_at->format('D, d M Y, H:i') }} – {{ $event->ends_at->format('H:i') }}</dd>
        @if ($event->place)
            <dt class="text-(--color-ink-muted)">{{ __('crm::event.place') }}</dt>
            <dd>{{ $event->place }}</dd>
        @endif
        @if ($event->online_link && $reg->status === 'registered')
            <dt class="text-(--color-ink-muted)">{{ __('crm::event.online') }}</dt>
            <dd><a class="text-(--color-link) hover:underline" href="{{ $event->online_link }}" rel="noopener noreferrer">{{ $event->online_link }}</a></dd>
        @endif
        <dt class="text-(--color-ink-muted)">{{ __('crm::event.code') }}</dt>
        <dd class="text-lg font-semibold tracking-widest tabular-nums" data-code>{{ $reg->code }}</dd>
        <dt class="text-(--color-ink-muted)">{{ __('crm::event.state') }}</dt>
        <dd>{{ __('crm::event.status.' . $reg->status) }}</dd>
    </dl>

    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::event.keep_link') }}</p>

    @if ($canCancel)
        <form method="POST" action="{{ route('crm.event.cancel', $cancel) }}">
            @csrf
            <x-ui.button type="submit" tone="secondary">{{ __('crm::event.cancel_mine') }}</x-ui.button>
        </form>
    @endif
</x-auth.plain>
