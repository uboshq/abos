{{--
    ★ প্রিয়তে যোগ/বাদ — তালিকার সারি, কাগজের পাতা আর ইনবক্সে একই বোতাম (মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ সাধারণ ফর্ম, জাভাস্ক্রিপ্ট ছাড়া; চাপলে একই পাতায় ফেরে। `aria-pressed` বলে এখন প্রিয় কিনা, লেবেলে কাগজের নাম।
    ⓘ `$label` দিলে তারকার পাশে লেখাও (কাগজের পাতা, ইনবক্সের বোতাম); না দিলে কেবল তারকা (তালিকার সারি)।
--}}
@php
    $on = (bool) ($on ?? false);
    $label ??= null;
@endphp
<form method="POST" action="{{ route('documents.favourite.toggle', $document) }}" class="inline" data-doc-star>
    @csrf
    <button type="submit" aria-pressed="{{ $on ? 'true' : 'false' }}"
            aria-label="{{ __($on ? 'documents::action.unfavourite' : 'documents::action.favourite', ['name' => $document->name]) }}"
            title="{{ __($on ? 'documents::action.unfavourite' : 'documents::action.favourite', ['name' => $document->name]) }}"
            @class([
                'inline-flex min-h-(--spacing-touch) min-w-6 items-center justify-center gap-1.5 rounded-(--radius-field) px-2 text-sm transition-colors hover:bg-(--color-surface-hover)',
                'text-(--color-badge-warning-ink)' => $on,
                'text-(--color-ink-muted)' => ! $on,
                'border border-(--color-border) bg-(--color-surface-card) font-medium' => $label !== null,
            ])>
        <span aria-hidden="true" class="text-base leading-none">{{ $on ? '★' : '☆' }}</span>
        @if ($label !== null)<span>{{ $label }}</span>@endif
    </button>
</form>
