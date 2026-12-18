{{-- ⭐ বিউটি B2 — অপেক্ষার সারির কাজ: এক ক্লিকে বুকিং (সময় বদলানো যায়), বাদ --}}
<span class="flex flex-wrap items-end gap-1" data-waitlist-actions="{{ $w->public_id }}">
    <form method="POST" action="{{ route('beauty.waitlist.book', $w->public_id) }}" class="flex items-end gap-1">
        @csrf
        @if ($pro) <input type="hidden" name="professional_id" value="{{ $pro }}"> @endif
        <input type="datetime-local" name="starts_at" value="{{ $at?->format('Y-m-d\TH:i') }}" required aria-label="{{ __('beauty::foh.waitlist.starts_at') }}"
               class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 tabular-nums">
        <x-ui.button type="submit" tone="primary" data-waitlist-book>{{ __('beauty::foh.waitlist.book') }}</x-ui.button>
    </form>
    <form method="POST" action="{{ route('beauty.waitlist.cancel', $w->public_id) }}">
        @csrf <x-ui.button type="submit" tone="secondary">{{ __('beauty::foh.waitlist.remove') }}</x-ui.button>
    </form>
</span>
