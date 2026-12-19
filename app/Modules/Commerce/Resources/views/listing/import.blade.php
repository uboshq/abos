{{-- ⭐ গ্যাপ ১০ — দোকানে পণ্য আর পণ্যের পাতা CSV দিয়ে একসাথে ([[ListingImportController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::listing_import.title') }}</x-slot:title>

    <x-ui.page-header :title="__('commerce::listing_import.title')" />

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <section data-boxed aria-labelledby="import-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="import-h" class="font-semibold">{{ __('commerce::listing_import.title') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::listing_import.note', ['max' => $max]) }}</p>
            <p class="break-all font-mono text-xs">{{ implode(',', $columns) }}</p>
            <ul class="list-disc space-y-1 ps-5 text-sm text-(--color-ink-muted)">
                <li>{{ __('commerce::listing_import.rule_required') }}</li>
                <li>{{ __('commerce::listing_import.rule_published') }}</li>
                <li>{{ __('commerce::listing_import.rule_page') }}</li>
                <li>{{ __('commerce::listing_import.rule_all_or_nothing') }}</li>
            </ul>
            <p><a href="{{ route('commerce.listing.import.template') }}" class="text-sm underline">{{ __('commerce::listing_import.download') }}</a></p>
            <form method="POST" action="{{ route('commerce.listing.import.run') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                @csrf
                <label class="block space-y-1 text-sm">
                    <span class="font-medium">{{ __('commerce::listing_import.file') }}</span>
                    <x-ui.file-input name="file" accept=".csv,text/csv" required />
                </label>
                <x-ui.button type="submit" tone="primary">{{ __('commerce::listing_import.run') }}</x-ui.button>
            </form>
        </section>
    </div>
</x-layouts.app>
