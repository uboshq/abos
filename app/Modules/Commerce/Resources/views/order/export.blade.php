{{-- ⭐ গ্যাপ ১৯ — অনলাইন অর্ডার CSV-তে ([[OrderExportController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::order_export.title') }}</x-slot:title>

    <x-ui.page-header :title="__('commerce::order_export.title')" />

    <div class="max-w-screen-2xl space-y-4">
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::order_export.intro', ['max' => $max]) }}</p>

        <form method="GET" action="{{ route('commerce.order.export.csv') }}" class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <x-ui.field name="from" type="date" :label="__('commerce::order_export.from')" :value="$filters['from']->format('Y-m-d')" required />
            <x-ui.field name="to" type="date" :label="__('commerce::order_export.to')" :value="$filters['to']->format('Y-m-d')" required />
            <x-ui.select name="shop" :label="__('commerce::order_export.shop')" :options="['' => __('commerce::order_export.all')] + $shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()"
                         :selected="$filters['shop'] ?? ''" />
            <x-ui.select name="status" :label="__('commerce::order_export.status')"
                         :options="['' => __('commerce::order_export.all')] + collect(\App\Modules\Commerce\Support\OnlineOrderStatus::cases())->mapWithKeys(fn ($s) => [$s->value => __('commerce::order.status.'.$s->value)])->all()"
                         :selected="$filters['status'] ?? ''" />
            <x-ui.button type="submit" tone="primary">{{ __('commerce::order_export.download') }}</x-ui.button>
        </form>
    </div>
</x-layouts.app>
