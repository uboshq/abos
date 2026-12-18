{{-- ⭐ সার্ভিসের ফাঁক ৮৬ — নতুন এস্টিমেট: গ্রাহক, যন্ত্র, দামের তালিকার কাজ আর হাতে লেখা সারি --}}
@php
    use App\Modules\Service\Models\JobCard;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.estimate_new') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.estimate_new')" />

    <form method="POST" action="{{ route('service.estimate.store') }}" data-estimate-form>
        @csrf
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="customer_name" :label="__('service::field.customer_name')" :value="old('customer_name')" required />
                <x-ui.field name="customer_phone" type="tel" :label="__('service::field.customer_phone')" :value="old('customer_phone')" />
                <x-ui.select name="device_type" :label="__('service::field.device_type')"
                             :options="collect(JobCard::DEVICE_TYPES)->mapWithKeys(fn ($t) => [$t => __('service::field.device_type_is.'.$t)])->all()"
                             :selected="old('device_type', 'phone')" required />
                <x-ui.field name="brand" :label="__('service::field.brand')" :value="old('brand')" />
                <x-ui.field name="model" :label="__('service::field.model')" :value="old('model')" />
                <x-ui.field name="problem" :label="__('service::field.problem')" :value="old('problem')" />
            </div>
        </section>

        @if ($items->isNotEmpty())
            <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 font-semibold">{{ __('service::field.estimate_price_items') }}</h2>
                @error('price_items')<p class="mb-2 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
                <div class="grid gap-1 sm:grid-cols-2">
                    @foreach ($items as $item)
                        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                            <input type="checkbox" name="price_items[]" value="{{ $item->id }}" class="size-4" @checked(in_array($item->id, array_map('intval', (array) old('price_items', [])), true))>
                            <span>{{ $item->name }}@if ($item->device_type) · {{ __('service::field.device_type_is.'.$item->device_type) }}@endif @if ($item->model) · {{ $item->model }}@endif · {{ \App\Core\Support\Money::format((string) $item->labour_price) }}@if ($item->part) + {{ \App\Core\Support\Money::format((string) ($item->part->sale_price ?? '0')) }}@endif</span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endif

        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('service::field.estimate_lines') }}</h2>
            @for ($i = 0; $i < 3; $i++)
                <div class="grid gap-2 sm:grid-cols-[1fr_10rem]">
                    <x-ui.field name="lines[{{ $i }}][description]" :label="__('service::field.description')" :value="old('lines.'.$i.'.description')" />
                    <x-ui.field name="lines[{{ $i }}][amount]" type="number" numeric :label="__('service::field.amount')" :value="old('lines.'.$i.'.amount')" />
                </div>
            @endfor
        </section>

        <x-ui.form-actions :cancel="route('service.estimate.index')" />
    </form>
</x-layouts.app>
