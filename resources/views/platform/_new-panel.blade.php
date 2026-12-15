{{-- ⭐ "+ নতুন …" চাপলে খোলে (ঠিকানার #id — জাভাস্ক্রিপ্ট লাগে না), "বন্ধ" চাপলে লুকায়। ভুল নিয়ে ফিরলে খোলা থাকে (১৬ ডিসেম্বর ২০২৬) --}}
<section id="{{ $id }}" @class(['mb-4 scroll-mt-24 rounded-(--radius-card) border border-(--color-brand-400) bg-(--color-surface-card) p-4 shadow-sm target:block', 'hidden' => ! ($open ?? false)]) data-new-panel>
    <div class="mb-3 flex items-center gap-2">
        <h2 class="font-semibold">{{ $title }}</h2>
        <a href="#" class="ms-auto text-sm text-(--color-ink-muted) hover:text-(--color-ink)">✕ {{ __('platform.close_panel') }}</a>
    </div>
    {{ $slot ?? '' }}{!! $body ?? '' !!}
</section>
