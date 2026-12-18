{{-- ⭐ গ্যাপ ২৬ — কর্মীদের ভেতরের নোট (ক্রেতা দেখেন না; কেবল যোগ) ([[OrderNotes]]) --}}
@php($orderNotes = \App\Modules\Commerce\Models\OrderNote::query()->with('author:id,name')->where('online_order_id', $order->id)->latest('id')->limit(50)->get())
<div class="space-y-2 border-t border-(--color-border) pt-3">
    <h3 class="text-sm font-semibold">{{ __('commerce::order_note.title') }}</h3>
    <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::order_note.hint') }}</p>
    @if (auth()->user()?->can('commerce.order.manage') ?? false)
        <form method="POST" action="{{ route('commerce.order.notes.store', $order) }}" class="space-y-2">
            @csrf
            <label for="order-note-body" class="sr-only">{{ __('commerce::order_note.title') }}</label>
            <textarea id="order-note-body" name="body" rows="2" maxlength="1000" required
                      class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 text-sm">{{ old('body') }}</textarea>
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::order_note.add') }}</x-ui.button>
        </form>
    @endif
    @forelse ($orderNotes as $n)
        <div class="text-xs">
            <p class="whitespace-pre-line">{{ $n->body }}</p>
            <p class="text-(--color-ink-muted)">{{ $n->author?->name ?? '—' }} · <span class="tabular-nums">{{ $n->created_at?->format('d M Y H:i') }}</span></p>
        </div>
    @empty
        <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::order_note.none') }}</p>
    @endforelse
</div>
