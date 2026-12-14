{{-- ⭐ টিকিটের কথোপকথন — দুই দিকে এক রকম; কর্মীর নিজের নোট হলুদে (কেবল প্ল্যাটফর্মে আসে) --}}
<div class="space-y-3" data-ticket-thread>
    @foreach ($ticket->messages as $m)
        <div @class(['rounded-(--radius-card) border p-3 text-sm',
            'border-(--color-warning) bg-(--color-warning)/10' => $m->internal,
            'border-(--color-brand-500) bg-(--color-brand-500)/5 ms-8' => $m->from_platform && ! $m->internal,
            'border-(--color-border) me-8' => ! $m->from_platform])>
            <p class="mb-1 text-xs text-(--color-ink-muted)"><span class="font-semibold">{{ $m->user?->name ?? '—' }}</span>@if ($m->from_platform) · {{ config('app.name') }}@endif @if ($m->internal) · {{ __('platform.ticket.internal') }}@endif · {{ $m->created_at->translatedFormat('j M Y, g:i A') }}</p>
            <div class="whitespace-pre-line">{{ $m->body }}</div>
        </div>
    @endforeach
</div>
