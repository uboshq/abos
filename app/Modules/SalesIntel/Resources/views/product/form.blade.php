{{--
    ⭐ একটা পণ্যের দর — নমুনা v4-এর পর্দা ১৪-এর সারিতে চাপলে (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।

    ⓘ উপরে এখনকার তিন দর আর কার্টনে কত (ইনভেন্টরির প্যাক থেকে, বদলাতে ইনভেন্টরির পণ্যের পাতা);
      তারপর নতুন দর (কবে থেকে) — আর নিচে আগের সব দর, নতুনটা আগে। দর বদলালে আগের এন্ট্রি বদলায় না।
--}}
@php
    use App\Core\Support\Money;
    $name = $product->name_bn ?: $product->name_en;
    $show = fn ($v) => $v === null ? __('sales_intel::product.no_price') : '৳'.Money::format($v);
    $canManage = auth()->user()?->can('sales_intel.master.manage');
    // ⓘ পাতার শিরোনাম এখানেই h1 — নিচের দরের ইতিহাসের টুলবার তাই h2 ([[PageHeading]])
    $headingTag = \App\Core\Support\PageHeading::tag();
    $columns = [
        ['key' => 'from', 'label' => __('sales_intel::product.col_from'), 'width' => '9rem', 'render' => fn ($p) => $p->effective_from->format('d-m-Y')],
        ['key' => 'company_rate', 'label' => __('sales_intel::product.col_company_rate'), 'numeric' => true, 'render' => fn ($p) => $show($p->company_rate)],
        ['key' => 'distributor_rate', 'label' => __('sales_intel::product.col_distributor_rate'), 'numeric' => true, 'render' => fn ($p) => $show($p->distributor_rate)],
        ['key' => 'outlet_rate', 'label' => __('sales_intel::product.col_outlet_rate'), 'numeric' => true, 'render' => fn ($p) => $show($p->outlet_rate)],
        ['key' => 'by', 'label' => __('sales_intel::product.col_by'), 'render' => fn ($p) => $p->creator?->name ?? '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $name }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <{{ $headingTag }} data-page-title class="text-xl font-bold text-(--color-ink)">
                <span translate="no">{{ $product->code }}</span> · {{ $name }}
                <x-ui.page-info :text="__('sales_intel::product.info')" />
            </{{ $headingTag }}>
            <div class="ms-auto flex gap-2">
                <x-ui.button tone="secondary" :href="route('sales_intel.products.index')">{{ __('sales_intel::product.back') }}</x-ui.button>
                {{-- ⓘ শুধু সেলস ইন্টেলিজেন্সের সংস্করণে মজুদের দরজা বন্ধ — তখন বোতামটা ৪০৪-এ নিত, তাই দেখায় না --}}
                @if (auth()->user()?->can('inventory.product.view') && ! app(\App\Http\Middleware\RefuseSwitchedOffScreens::class)->refuses('inventory.product.show'))
                    <x-ui.button tone="secondary" :href="route('inventory.product.show', $product)">{{ __('sales_intel::product.open_inventory') }}</x-ui.button>
                @endif
            </div>
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        <dl data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3 lg:grid-cols-6">
            <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::product.col_unit') }}</dt><dd class="font-semibold">{{ $product->unit?->name_bn ?: ($product->unit?->name_en ?: '—') }}</dd></div>
            <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::product.col_carton') }}</dt><dd class="font-semibold num">{{ $carton ?? '—' }}</dd></div>
            <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::product.col_company_rate') }}</dt><dd class="font-semibold num">{{ $show($current?->company_rate) }}</dd></div>
            <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::product.col_distributor_rate') }}</dt><dd class="font-semibold num">{{ $show($current?->distributor_rate) }}</dd></div>
            <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::product.col_outlet_rate') }}</dt><dd class="font-semibold num">{{ $show($current?->outlet_rate) }}</dd></div>
            <div><dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::product.col_from') }}</dt><dd class="font-semibold num">{{ $current?->effective_from?->format('d-m-Y') ?? '—' }}</dd></div>
        </dl>

        @if ($canManage)
            <form method="POST" action="{{ route('sales_intel.products.update', $product) }}" data-boxed data-price-form
                  class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                @method('PUT')
                <h2 class="mb-3 text-sm font-bold">{{ __('sales_intel::product.new_price') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.field name="company_rate" type="text" inputmode="decimal" numeric :label="__('sales_intel::product.col_company_rate')" :value="old('company_rate', $current?->company_rate)" />
                    <x-ui.field name="distributor_rate" type="text" inputmode="decimal" numeric :label="__('sales_intel::product.col_distributor_rate')" :value="old('distributor_rate', $current?->distributor_rate)" />
                    <x-ui.field name="outlet_rate" type="text" inputmode="decimal" numeric :label="__('sales_intel::product.col_outlet_rate')" :value="old('outlet_rate', $current?->outlet_rate)" />
                    <x-ui.field name="effective_from" type="date" :label="__('sales_intel::product.col_from')" :value="old('effective_from', now()->toDateString())" required />
                </div>
                <p class="mt-2 text-2xs text-(--color-ink-muted)"><span aria-hidden="true">ⓘ</span> {{ __('sales_intel::product.rule_hint') }}</p>
                <div class="mt-3"><x-ui.button type="submit" tone="primary">{{ __('sales_intel::product.save') }}</x-ui.button></div>
            </form>
        @endif

        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :title="__('sales_intel::product.history')" :columns="$columns" :search="false" :filter="false" :quiet="['page']"
                :count="trans_choice('sales_intel::product.history_count', $history->total(), ['count' => $history->total()])" />
            <x-ui.table :rows="$history" :columns="$columns" :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::product.no_history')" />
            <x-ui.pager :rows="$history" />
            <x-ui.list-totals :rows="$history" :columns="$columns" />
        </div>
    </div>
</x-layouts.app>
