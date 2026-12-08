{{-- ⭐ অপেক্ষার এক এন্ট্রির কাজ — ঢুকে থাকলে এন্ট্রি দেখুন; অপেক্ষায় থাকলে কারণসহ বাদ (নমুনা v6-এর পর্দা ২৩/২৫) --}}
@if ($w->status === 'landed' && $w->entry)
    <a class="text-(--color-link) underline underline-offset-2" href="{{ route('sales_intel.entries.show', $w->entry) }}">{{ __('sales_intel::connect.codes.open_entry') }}</a>
@elseif ($w->status === 'waiting')
    <form method="POST" action="{{ route('sales_intel.connect.codes.drop', $w) }}" class="flex items-center gap-2"
        data-confirm="{{ __('sales_intel::connect.codes.drop_confirm') }}">
        @csrf
        <input name="reason" required minlength="3" maxlength="255" autocomplete="off"
            aria-label="{{ __('sales_intel::connect.codes.drop_reason') }}" placeholder="{{ __('sales_intel::connect.codes.drop_reason_ph') }}"
            class="h-(--spacing-field-compact) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
        <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::connect.codes.drop') }}</x-ui.button>
    </form>
@else
    —
@endif
