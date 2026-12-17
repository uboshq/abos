{{--
    ধাপের শ্রেণি — কোন সুযোগ-ধাপ পূর্বাভাসের কোন ঘরে। জেতা/হারা ধাপ নিজের ঘরে, বাছার কিছু নেই ([[Forecasts]])।
--}}
@php
    $options = collect(\App\Modules\Crm\Services\Forecasts::CATEGORIES)
        ->mapWithKeys(fn ($c) => [$c => __('crm::forecast.category.' . $c)]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::forecast.categories') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::forecast.categories')" :subtitle="__('crm::forecast.categories_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.forecast.categories.save') }}" class="space-y-4">
        @csrf
        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @foreach ($stages as $stage)
                @if ($stage->is_won || $stage->is_lost)
                    <p class="text-sm">
                        <span class="font-medium">{{ $stage->name_bn ?: $stage->name_en }}</span>
                        <span class="text-(--color-ink-muted)"> · {{ __('crm::forecast.won_lost') }}</span>
                    </p>
                @else
                    <x-ui.select :name="'category[' . $stage->id . ']'" :id="'category_' . $stage->id"
                                 :label="($stage->name_bn ?: $stage->name_en) . ' · ' . (int) $stage->probability . '%'"
                                 :options="$options" :placeholder="__('crm::forecast.auto')"
                                 :selected="old('category.' . $stage->id, $chosen[$stage->id] ?? null)" />
                @endif
            @endforeach
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.forecast.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
