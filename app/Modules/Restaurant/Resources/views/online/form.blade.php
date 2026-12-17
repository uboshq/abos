{{-- ⭐ অনলাইন চ্যানেল — লেখা/বদলানো ([[OnlineChannelController]]) --}}
@php($kinds = collect(\App\Modules\Restaurant\Models\OnlineChannel::KINDS)->mapWithKeys(fn ($k) => [$k => __('restaurant::screen.on_kind_is.'.$k)])->all())
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $channel->exists ? $channel->name : __('restaurant::screen.on_new') }}</x-slot:title>
    <x-ui.page-header :title="$channel->exists ? $channel->name : __('restaurant::screen.on_new')" />

    <form method="POST" action="{{ $channel->exists ? route('restaurant.online.update', ['channel' => $channel->id]) : route('restaurant.online.store') }}">
        @csrf
        @if ($channel->exists) @method('PUT') @endif
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.select name="kind" :label="__('restaurant::screen.on_kind')" :options="$kinds" :selected="old('kind', $channel->kind)" />
                <x-ui.field name="name" :label="__('restaurant::screen.name')" :value="old('name', $channel->name)" required />
                <x-ui.field name="store_ref" :label="__('restaurant::screen.on_store_ref')" :value="old('store_ref', $channel->store_ref)" />
                <x-ui.field name="commission_pct" type="number" step="0.01" numeric :label="__('restaurant::screen.on_commission')" :value="old('commission_pct', $channel->commission_pct)" required />
                <x-ui.field name="prep_minutes" type="number" numeric :label="__('restaurant::screen.on_prep')" :value="old('prep_minutes', $channel->prep_minutes)" />
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('restaurant::screen.on_customer') }}</span>
                    <x-ui.party-search name="customer_id" :options="$customers" :selected="old('customer_id', $channel->customer_id)" />
                </label>
            </div>
            <label class="mt-2 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $channel->is_active)) class="size-4">
                {{ __('restaurant::screen.on_active') }}
            </label>
            <p class="mt-1 text-xs text-(--color-text-muted)">{{ __('restaurant::screen.on_hint') }}</p>
        </section>
        <x-ui.form-actions :cancel="route('restaurant.online.index')" />
    </form>
</x-layouts.app>
