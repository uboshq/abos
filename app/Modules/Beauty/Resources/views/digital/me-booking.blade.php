{{-- Beauty digital (D4) — one booking on the customer's own page --}}
@php($zone = $zones[$a->branch_id] ?? 'Asia/Dhaka')
<article class="space-y-1 rounded-(--radius-field) border border-(--color-border) p-3" data-my-booking="{{ $a->public_id }}" data-state="{{ $a->state }}">
    <p class="flex justify-between gap-3">
        <span class="font-semibold">{{ \Carbon\CarbonImmutable::parse((string) $a->getRawOriginal('starts_at'), 'UTC')->setTimezone($zone)->translatedFormat('D d M Y H:i') }}</span>
        <span>{{ __('beauty::booking.state.'.$a->state) }}</span>
    </p>
    <p class="text-(--color-ink-muted)">{{ $branches[$a->branch_id]?->name() }} · {{ collect($lines[$a->id] ?? [])->map(fn ($l) => $names[$l->service_id]?->name_en)->filter()->implode(', ') }}</p>
    @if ($canChange)
        <div class="flex flex-wrap gap-2">
            @if ($a->state === 'confirmed')
                <a href="{{ route('beauty.public.me.move', [$brand->booking_slug, $a->public_id]) }}" class="inline-flex min-h-6 items-center underline" data-move-link>{{ __('beauty::portal.new_time') }}</a>
            @endif
            <form method="POST" action="{{ route('beauty.public.me.cancel', [$brand->booking_slug, $a->public_id]) }}" data-cancel-form>
                @csrf
                <x-ui.button type="submit" tone="secondary">{{ __('beauty::portal.cancel') }}</x-ui.button>
            </form>
        </div>
    @elseif (in_array($a->state, ['requested', 'confirmed'], true))
        <p class="text-xs text-(--color-ink-muted)" data-window-closed>{{ __('beauty::portal.window_closed') }}</p>
    @endif
</article>
