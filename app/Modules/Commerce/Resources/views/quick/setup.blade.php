{{-- ⭐ D7 (29 Dec 2026) — হাব/ডার্ক স্টোর আর রাইডার ([[QuickController::setup()]]); প্রতিটা সারি নিজের ফর্মে বদলানো যায় --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::quick.setup_title') }}</x-slot:title>

    <x-ui.page-header :title="__('commerce::quick.setup_title')" />

    @php($shopOptions = $shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name_en])->all())
    @php($hubOptions = $hubs->mapWithKeys(fn ($h) => [$h->id => $h->name])->all())

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <section data-boxed aria-labelledby="hubs-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="hubs-h" class="text-base font-semibold">{{ __('commerce::quick.hubs') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::quick.hubs_note') }}</p>

            @foreach ($hubs->push(null) as $hub)
                @php($key = $hub?->id ?? 'new')
                <form method="POST" action="{{ route('commerce.quick.hub.save', $hub) }}" class="grid grid-cols-1 gap-3 border-t border-(--color-border) pt-3 md:grid-cols-3 lg:grid-cols-6">
                    @csrf
                    <p class="text-sm font-semibold md:col-span-3 lg:col-span-6">{{ $hub?->name ?? __('commerce::quick.add_hub') }}</p>
                    <x-ui.select name="storefront_id" :id="'hub-shop-'.$key" :label="__('commerce::quick.shop')" :options="$shopOptions" :selected="$hub?->storefront_id" required />
                    <x-ui.select name="warehouse_id" :id="'hub-wh-'.$key" :label="__('commerce::quick.warehouse')" :options="$warehouses" :selected="$hub?->warehouse_id" required />
                    <x-ui.field name="name" :id="'hub-name-'.$key" :label="__('commerce::quick.name')" :value="$hub?->name" required />
                    <x-ui.field name="promise_minutes" :id="'hub-min-'.$key" type="number" :label="__('commerce::quick.promise_minutes')" :value="$hub?->promise_minutes ?? 30" required />
                    <x-ui.field name="opens_at" :id="'hub-open-'.$key" type="time" :label="__('commerce::quick.opens_at')" :value="$hub?->opens_at ? substr((string) $hub->opens_at, 0, 5) : null" />
                    <x-ui.field name="closes_at" :id="'hub-close-'.$key" type="time" :label="__('commerce::quick.closes_at')" :value="$hub?->closes_at ? substr((string) $hub->closes_at, 0, 5) : null" />
                    <div class="md:col-span-2 lg:col-span-4">
                        <x-ui.field name="areas" :id="'hub-areas-'.$key" :label="__('commerce::quick.areas')" :value="implode(', ', $hub?->areas ?? [])" required />
                    </div>
                    <x-ui.field name="max_open" :id="'hub-max-'.$key" type="number" :label="__('commerce::quick.max_open')" :value="$hub?->max_open ?? 0" />
                    <div class="flex items-end gap-4">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4" @checked($hub?->is_active ?? true)> {{ __('commerce::quick.active') }}</label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::quick.save') }}</x-ui.button>
                    </div>
                </form>
            @endforeach
        </section>

        <section data-boxed aria-labelledby="riders-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="riders-h" class="text-base font-semibold">{{ __('commerce::quick.riders') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::quick.riders_note') }}</p>

            @foreach ($riders->push(null) as $rider)
                @php($key = $rider?->id ?? 'new')
                <form method="POST" action="{{ route('commerce.quick.rider.save', $rider) }}" class="grid grid-cols-1 gap-3 border-t border-(--color-border) pt-3 md:grid-cols-3 lg:grid-cols-6">
                    @csrf
                    <x-ui.field name="name" :id="'rdr-name-'.$key" :label="$rider === null ? __('commerce::quick.add_rider') : __('commerce::quick.name')" :value="$rider?->name" required />
                    <x-ui.field name="phone" :id="'rdr-phone-'.$key" type="tel" :label="__('commerce::quick.phone')" :value="$rider?->phone" required />
                    <x-ui.select name="hub_id" :id="'rdr-hub-'.$key" :label="__('commerce::quick.hub')" :placeholder="__('commerce::quick.any_hub')" :options="$hubOptions" :selected="$rider?->hub_id" />
                    <x-ui.field name="pay_per_drop" :id="'rdr-pay-'.$key" type="number" :label="__('commerce::quick.pay_per_drop')" :value="$rider ? \App\Core\Support\Money::round($rider->pay_per_drop, 2) : null" required />
                    <div class="flex items-end gap-4 lg:col-span-2">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4" @checked($rider?->is_active ?? true)> {{ __('commerce::quick.active') }}</label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::quick.save') }}</x-ui.button>
                    </div>
                </form>
            @endforeach
        </section>
    </div>
</x-layouts.app>
