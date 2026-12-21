{{-- ⭐ C7 — পোর্টালে একটা অভিযোগ; ⛔ ভেতরের টীকা দেখানো হয় না ([[PortalSupportController::show()]]) --}}
<x-sales::portal.layout :customer="$customer" :title="$ticket->ticket_no">
    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <h1 class="text-lg font-semibold">{{ $ticket->ticket_no }} · {{ $ticket->subject }}</h1>
    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::portal.status.' . $ticket->status) }}</p>
    @if ($ticket->description)
        <p class="mb-4 whitespace-pre-line text-sm">{{ $ticket->description }}</p>
    @endif
    <ol class="mb-4 space-y-2">
        @foreach ($messages as $message)
            <li class="rounded-(--radius-field) border border-(--color-border) px-3 py-2 text-sm">
                <p class="mb-1 text-xs text-(--color-ink-muted)">{{ $message->from_customer ? __('crm::portal.you') : __('crm::portal.us') }} · {{ $message->created_at?->format('d M Y, H:i') }}</p>
                <p class="whitespace-pre-line">{{ $message->body }}</p>
            </li>
        @endforeach
    </ol>
    @if ($ticket->status !== 'closed')
        <form method="POST" action="{{ route('crm.portal.reply', $ticket->public_id) }}" class="grid gap-2">
            @csrf
            <div class="block">
                <label for="crm-portal-show-body" class="mb-1 block text-sm font-medium">{{ __('crm::portal.write') }}</label>
                <textarea id="crm-portal-show-body" name="body" rows="3" maxlength="5000" required
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body') }}</textarea>
            </div>
            <x-ui.button type="submit" tone="primary">{{ __('crm::portal.send') }}</x-ui.button>
        </form>
    @endif
    <a class="mt-4 block text-sm text-(--color-link) hover:underline" href="{{ route('crm.portal.index') }}">{{ __('crm::portal.back') }}</a>
</x-sales::portal.layout>
