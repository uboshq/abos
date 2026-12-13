{{-- ⭐ প্ল্যাটফর্ম › রেডিমেড ক্যাটালগ › মডেল — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ৫): ব্র্যান্ড, ক্যাটাগরি, নাম, IMEI,
     আর সংস্করণ এক ঘরে লাইনপ্রতি একটা ([[CatalogDesk::parseVersions()]])। --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-5';
    $field = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-sm';
    $label = 'block text-xs font-semibold text-(--color-ink-muted)';
    $canEdit = auth()->user()->can('platform.catalog');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $model?->fullName() ?? __('platform.catalog_new_model') }}</x-slot:title>
    @include('platform._nav')

    <form method="POST" action="{{ $model === null ? route('platform.catalog.store') : route('platform.catalog.update', $model) }}" class="{{ $card }} max-w-4xl" data-catalog-form>
        @csrf
        @if ($model !== null) @method('PUT') @endif

        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-semibold">{{ $model?->fullName() ?? __('platform.catalog_new_model') }}</h2>
            @if ($model !== null)
                <x-ui.badge :tone="$model->status === 'published' ? 'success' : 'info'">{{ $model->status === 'published' ? __('platform.catalog_published') : __('platform.catalog_draft') }}</x-ui.badge>
            @endif
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label class="{{ $label }}" for="cat-brand">{{ __('platform.catalog_brand') }}</label>
                <input id="cat-brand" name="brand" list="cat-brands" required maxlength="80" value="{{ old('brand', $model?->brand->name) }}" class="{{ $field }} mt-1">
                <datalist id="cat-brands">@foreach ($brandNames as $n)<option value="{{ $n }}"></option>@endforeach</datalist>
            </div>
            <div>
                <label class="{{ $label }}" for="cat-category">{{ __('platform.catalog_category') }}</label>
                <select id="cat-category" name="category_id" required class="{{ $field }} mt-1">
                    @foreach ($categoryList as $c)<option value="{{ $c->id }}" @selected((string) old('category_id', $model?->category_id) === (string) $c->id)>{{ $c->name() }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="{{ $label }}" for="cat-name">{{ __('platform.catalog_name') }}</label>
                <input id="cat-name" name="name" required maxlength="120" value="{{ old('name', $model?->name) }}" class="{{ $field }} mt-1">
            </div>
        </div>

        <label class="mt-4 flex items-center gap-2 text-sm">
            <input type="hidden" name="track_serial" value="0">
            <input type="checkbox" name="track_serial" value="1" @checked(old('track_serial', $model?->track_serial ?? true))> {{ __('platform.catalog_track_serial') }}
        </label>

        <div class="mt-4">
            <label class="{{ $label }}" for="cat-versions">{{ __('platform.catalog_versions') }}</label>
            <textarea id="cat-versions" name="versions" rows="8" maxlength="4000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 font-mono text-sm">{{ old('versions', $versionsText) }}</textarea>
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('platform.catalog_versions_hint') }}</p>
        </div>

        @if ($canEdit)
            <div class="mt-5 flex justify-end gap-2">
                <x-ui.button tone="secondary" :href="route('platform.catalog.index')">{{ __('platform.cancel') }}</x-ui.button>
                <x-ui.button tone="primary" type="submit">{{ __('platform.save') }}</x-ui.button>
            </div>
        @endif
    </form>

    @if ($canEdit && $model !== null && $model->status === 'draft')
        <form method="POST" action="{{ route('platform.catalog.publish', $model) }}" class="mt-3 flex max-w-4xl justify-end">
            @csrf
            <x-ui.button tone="primary" type="submit">{{ __('platform.catalog_publish') }}</x-ui.button>
        </form>
    @endif
</x-layouts.app>
