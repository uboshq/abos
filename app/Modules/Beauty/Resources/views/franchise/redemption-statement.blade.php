{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — ক্রস-রিডেম্পশনের এক বিবরণী, পর্দায় ([[FranchiseOpsController::redemptionStatement()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $statement }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::franchise.xr.statement').' '.$statement"
        :subtitle="($partner?->name_bn ?: $partner?->name_en).' · '.$period" />

    <div class="print-hide mb-3 flex flex-wrap gap-2">
        <x-ui.button tone="secondary" icon="print" :href="route('beauty.franchise.redemptions.statement', ['statement' => $statement, 'print' => 1])" target="_blank" data-redemption-print>{{ __('beauty::franchise.xr.print') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('beauty.franchise.redemptions')">{{ __('beauty::franchise.xr.title') }}</x-ui.button>
    </div>

    <section data-boxed data-redemption-statement class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        @include('beauty::franchise.partials.redemption-rows')
    </section>
</x-layouts.app>
