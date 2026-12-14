{{-- ⭐ প্ল্যাটফর্ম › রেডিমেড ক্যাটালগ — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ৫ ওকে): চার সংখ্যা, মডেলের তালিকা, খসড়া আগে। --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
    $field = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-sm';
    $canEdit = auth()->user()->can('platform.catalog');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.catalog') }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-catalog-stats>
        <div class="{{ $card }}"><b class="block text-2xl tabular-nums">{{ $stats['brands'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('platform.catalog_brands') }}</span></div>
        <div class="{{ $card }}"><b class="block text-2xl tabular-nums">{{ $stats['models'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('platform.catalog_models') }} · {{ $stats['items'] }} {{ __('platform.catalog_items') }}</span></div>
        <div class="{{ $card }}"><b class="block text-2xl tabular-nums">{{ $stats['shops'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('platform.catalog_shops') }}</span></div>
        <div class="{{ $card }}"><b class="block text-2xl tabular-nums">{{ $stats['drafts'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('platform.catalog_drafts') }}</span></div>
    </div>

    <section class="{{ $card }}" data-platform-catalog>
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <input name="q" value="{{ $filters['q'] }}" placeholder="{{ __('platform.catalog_search') }}" aria-label="{{ __('platform.catalog_search') }}" class="{{ $field }} w-56">
                <select name="brand" aria-label="{{ __('platform.catalog_brand') }}" class="{{ $field }}">
                    <option value="">{{ __('platform.catalog_brand') }}: {{ __('platform.catalog_all') }}</option>
                    @foreach ($brandList as $b)<option value="{{ $b->id }}" @selected((string) $filters['brand'] === (string) $b->id)>{{ $b->name }}</option>@endforeach
                </select>
                <select name="status" aria-label="{{ __('platform.catalog_col_state') }}" class="{{ $field }}">
                    <option value="">{{ __('platform.catalog_col_state') }}: {{ __('platform.catalog_all') }}</option>
                    <option value="draft" @selected($filters['status'] === 'draft')>{{ __('platform.catalog_draft') }}</option>
                    <option value="published" @selected($filters['status'] === 'published')>{{ __('platform.catalog_published') }}</option>
                </select>
                <x-ui.button tone="secondary" type="submit">{{ __('platform.catalog_filter') }}</x-ui.button>
            </form>
            @if ($canEdit)
                <x-ui.button tone="primary" icon="plus" :href="route('platform.catalog.create')">{{ __('platform.catalog_new_model') }}</x-ui.button>
            @endif
        </div>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.catalog_note') }}</p>

        <div class="overflow-x-auto"><table class="ui-list w-full">
            <thead><tr>
                <th class="{{ $th }}">{{ __('platform.catalog_col_model') }}</th>
                <th class="{{ $th }}">{{ __('platform.catalog_col_versions') }}</th>
                <th class="{{ $th }} text-right">{{ __('platform.catalog_col_mrp') }}</th>
                <th class="{{ $th }}">{{ __('platform.catalog_col_state') }}</th>
                <th class="{{ $th }} text-right">{{ __('platform.catalog_col_shops') }}</th>
                <th class="{{ $th }}"></th>
            </tr></thead>
            <tbody>
            @foreach ($models as $m)
                @php
                    $versions = $m->versions->pluck('label')->filter();
                    $colourCount = $m->versions->flatMap->colours->unique('label')->count();
                    $mrps = $m->versions->pluck('mrp')->filter();
                @endphp
                <tr data-catalog-row="{{ $m->id }}">
                    <td class="{{ $td }}"><a href="{{ route('platform.catalog.edit', $m) }}" class="font-medium text-(--color-brand-700) hover:underline">{{ $m->fullName() }}</a><span class="block text-xs text-(--color-ink-muted)">{{ $m->category->name() }}</span></td>
                    <td class="{{ $td }} tabular-nums">{{ $versions->isEmpty() ? '—' : $versions->implode(' · ') }}@if ($colourCount > 0)<span class="block text-xs text-(--color-ink-muted)">{{ __('platform.catalog_colour_count', ['count' => $colourCount]) }}</span>@endif</td>
                    <td class="{{ $td }} text-right">@if ($mrps->isNotEmpty())<x-ui.amount :value="(string) $mrps->min()" />@else — @endif</td>
                    <td class="{{ $td }}"><x-ui.badge :tone="$m->status === 'published' ? 'success' : 'info'">{{ $m->status === 'published' ? __('platform.catalog_published') : __('platform.catalog_draft') }}</x-ui.badge></td>
                    <td class="{{ $td }} text-right tabular-nums">{{ $shops[$m->id] ?? 0 }}</td>
                    <td class="{{ $td }} text-right">
                        @if ($canEdit && $m->status === 'draft')
                            <form method="POST" action="{{ route('platform.catalog.publish', $m) }}">@csrf<x-ui.button tone="secondary" type="submit">{{ __('platform.catalog_publish') }}</x-ui.button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <x-ui.list-totals :rows="$models" />
        <x-ui.pager :rows="$models" />
    </section>
    @include('platform._audit', ['actions' => ['catalog']])
</x-layouts.app>
