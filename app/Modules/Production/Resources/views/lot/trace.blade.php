{{--
    ⭐ লটের বংশলতিকা ([[LotTraceController]], [[LotGenealogy]]; প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ২, ২৩ ডিসেম্বর ২০২৬)।
    ⓘ উপরে লট বাছা (GET ফর্ম, জাভাস্ক্রিপ্ট নেই), নিচে দুই কলাম: পেছনে (যা থেকে বানানো) আর সামনে (যেখানে গেল)। গাছ
      নিজের partial-এ, নিজেকেই ডাকে — আধা-তৈরি মালের প্রতিটা স্তর একটা ধাপ ভেতরে।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::report.lot_genealogy') }}</x-slot:title>

    <x-ui.page-header :title="__('production::report.lot_genealogy')" :subtitle="__('production::report.lot_lead')" />

    @if ($batches->isEmpty())
        <p class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-sm text-(--color-ink-muted)" data-lot-empty>
            {{ __('production::report.lot_no_lots') }}
        </p>
    @else
        <form method="GET" class="mb-4 flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-lot-pick>
            <x-ui.select name="batch" :label="__('production::report.lot_pick')" :hint="__('production::report.lot_pick_hint')"
                         :options="$batches->mapWithKeys(fn ($b) => [$b->id => $b->product?->name().' · '.$b->batch_no])->all()"
                         :selected="$batch?->id" required />
            <x-ui.button type="submit" tone="primary" icon="search">{{ __('production::report.lot_genealogy') }}</x-ui.button>
        </form>
    @endif

    @if ($batch)
        <div class="grid gap-4 lg:grid-cols-2">
            <section data-boxed data-lot-back class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('production::report.lot_back') }}</h2>
                @include('production::lot.partials.back', ['node' => $back])
            </section>
            <section data-boxed data-lot-ahead class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('production::report.lot_ahead') }}</h2>
                @include('production::lot.partials.ahead', ['node' => $ahead])
            </section>
        </div>
    @endif
</x-layouts.app>
