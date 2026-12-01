{{--
    ⭐ সেলস ইন্টেলিজেন্সের সেটিংস — নমুনা v2-এর পর্দা ৬ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
    ⓘ দুই কার্ড: প্রাইমারি আর সেকেন্ডারি — প্রতিটায় "পণ্য ধরে বাধ্যতামূলক" সুইচ আলাদা, নিচে হাতে-মেলানো উদাহরণ।
    ⓘ সুইচ = আসল checkbox (role="switch"), তাই কিবোর্ড আর স্ক্রিন-রিডারে চলে; JS লাগে না।
--}}
@php
    $switch = function (string $key, string $label, string $on, string $off) use ($values) {
        $field = str_replace('.', '_', $key);
        return compact('key', 'label', 'on', 'off', 'field') + ['checked' => (bool) old($field, $values[$key])];
    };
    $cards = [
        ['title' => __('sales_intel::settings.card_primary'), 'example' => __('sales_intel::settings.example_primary'), 'rows' => [
            $switch('sales_intel.primary_product_required', __('sales_intel::settings.product_required'), __('sales_intel::settings.product_required_on'), __('sales_intel::settings.product_required_off')),
            $switch('sales_intel.free_goods_separate', __('sales_intel::settings.free_goods_separate'), __('sales_intel::settings.free_on'), __('sales_intel::settings.free_off')),
        ]],
        ['title' => __('sales_intel::settings.card_secondary'), 'example' => __('sales_intel::settings.example_secondary'), 'rows' => [
            $switch('sales_intel.secondary_product_required', __('sales_intel::settings.product_required'), __('sales_intel::settings.product_required_on'), __('sales_intel::settings.product_required_off')),
            $switch('sales_intel.outlet_required', __('sales_intel::settings.outlet_required'), __('sales_intel::settings.outlet_on'), __('sales_intel::settings.outlet_off')),
        ]],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::settings.title') }}</x-slot:title>

    <form method="POST" action="{{ route('sales_intel.settings.update') }}" class="space-y-4">
        @csrf
        @method('PUT')

        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-bold text-(--color-page-title,var(--color-ink))">{{ __('sales_intel::settings.title') }}</h1>
            <div class="ms-auto"><x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button></div>
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($cards as $card)
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="font-semibold">{{ $card['title'] }}</h2>
                    @foreach ($card['rows'] as $row)
                        <label class="flex items-start justify-between gap-4 border-b border-(--color-border) py-3 last:border-b-0" data-si-switch="{{ $row['key'] }}">
                            <span>
                                <span class="block font-semibold">{{ $row['label'] }}</span>
                                <span class="block text-sm text-(--color-ink-muted)">{{ $row['checked'] ? $row['on'] : $row['off'] }}</span>
                            </span>
                            <input type="hidden" name="{{ $row['field'] }}" value="0">
                            <input type="checkbox" role="switch" name="{{ $row['field'] }}" value="1" class="mt-1 size-6 shrink-0 accent-(--color-success)" @checked($row['checked'])>
                        </label>
                    @endforeach
                    <p class="mt-3 rounded-(--radius-field) bg-(--color-surface-sunken) p-3 text-sm">{{ $card['example'] }}</p>
                </section>
            @endforeach
        </div>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="max-w-xs">
                <x-ui.field name="sales_intel_entry_deadline" type="time" :label="__('sales_intel::settings.entry_deadline')"
                            :value="old('sales_intel_entry_deadline', $values['sales_intel.entry_deadline'])" :hint="__('sales_intel::settings.deadline_hint')" required />
            </div>
        </section>
    </form>
</x-layouts.app>
