{{-- ⭐ S6 — সেবা চুক্তি, খসড়া ([[ContractController]]) --}}
@php
    use App\Modules\Service\Models\Contract;
    use App\Modules\Service\Models\JobCard;

    $items = old('items', $contract->relationLoaded('items') ? $contract->items->map(fn ($i) => $i->only(['code', 'device_type', 'brand', 'model', 'location']))->all() : []);
    $items = array_pad($items, max(count($items) + 3, 5), ['code' => '', 'device_type' => '', 'brand' => '', 'model' => '', 'location' => '']);
    $input = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.contract') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.contract')" :subtitle="__('service::field.contract_hint')" />

    <form method="POST" action="{{ $contract->exists ? route('service.contract.update', ['contract' => $contract->id]) : route('service.contract.store') }}">
        @csrf
        @if ($contract->exists) @method('PUT') @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.select name="kind" :label="__('service::field.contract_kind')" :selected="old('kind', $contract->kind)" required
                             :options="collect(Contract::KINDS)->mapWithKeys(fn ($k) => [$k => __('service::field.contract_kind_is.'.$k)])->all()" />
                <x-ui.field name="customer" :label="__('service::field.contract_customer')" :hint="__('service::field.contract_customer_hint')"
                            :value="old('customer', $contract->customer?->code)" required />
                <x-ui.field name="title" :label="__('service::field.contract_title')" :value="old('title', $contract->title)" required />
                <x-ui.field name="starts_on" type="date" :label="__('service::field.starts_on')" :value="old('starts_on', $contract->starts_on?->toDateString())" required />
                <x-ui.field name="ends_on" type="date" :label="__('service::field.ends_on')" :value="old('ends_on', $contract->ends_on?->toDateString())" required />
                <x-ui.field name="price" type="number" numeric :label="__('service::field.price')" :value="old('price', $contract->price)" required />
                <x-ui.select name="covers" :label="__('service::field.covers')" :selected="old('covers', $contract->covers)" required
                             :options="collect(Contract::COVERS)->mapWithKeys(fn ($k) => [$k => __('service::field.covers_is.'.$k)])->all()" />
                <x-ui.field name="visits_per_year" type="number" :label="__('service::field.visits_per_year')" :value="old('visits_per_year', $contract->visits_per_year)" />
                {{-- ⭐ ফাঁক ৭৩ — চুক্তির SLA --}}
                <x-ui.field name="sla_respond_hours" type="number" :label="__('service::field.sla_respond_hours')" :hint="__('service::field.sla_contract_hint')" :value="old('sla_respond_hours', $contract->sla_respond_hours)" />
                <x-ui.field name="sla_fix_hours" type="number" :label="__('service::field.sla_fix_hours')" :value="old('sla_fix_hours', $contract->sla_fix_hours)" />
            </div>

            <h2 class="mt-4 mb-1 font-semibold">{{ __('service::field.devices') }}</h2>
            <div class="overflow-x-auto">
                <div class="grid min-w-[44rem] grid-cols-[11rem_8rem_8rem_1fr_1fr] gap-2 text-xs font-medium text-(--color-ink-muted)">
                    <span>IMEI / {{ __('service::field.serial_no') }}</span><span>{{ __('service::field.device_type') }}</span>
                    <span>{{ __('service::field.brand') }}</span><span>{{ __('service::field.model') }}</span><span>{{ __('service::field.location') }}</span>
                </div>
                @foreach ($items as $i => $item)
                    <div class="mt-1 grid min-w-[44rem] grid-cols-[11rem_8rem_8rem_1fr_1fr] gap-2">
                        <input name="items[{{ $i }}][code]" value="{{ $item['code'] ?? '' }}" aria-label="IMEI" class="{{ $input }}">
                        <select name="items[{{ $i }}][device_type]" aria-label="{{ __('service::field.device_type') }}" class="{{ $input }}">
                            <option value="">—</option>
                            @foreach (JobCard::DEVICE_TYPES as $t)<option value="{{ $t }}" @selected(($item['device_type'] ?? '') === $t)>{{ __('service::field.device_type_is.'.$t) }}</option>@endforeach
                        </select>
                        <input name="items[{{ $i }}][brand]" value="{{ $item['brand'] ?? '' }}" aria-label="{{ __('service::field.brand') }}" class="{{ $input }}">
                        <input name="items[{{ $i }}][model]" value="{{ $item['model'] ?? '' }}" aria-label="{{ __('service::field.model') }}" class="{{ $input }}">
                        <input name="items[{{ $i }}][location]" value="{{ $item['location'] ?? '' }}" aria-label="{{ __('service::field.location') }}" class="{{ $input }}">
                    </div>
                @endforeach
            </div>

            <label for="terms" class="mt-3 block text-sm font-medium">{{ __('service::field.contract_terms') }}</label>
            <textarea id="terms" name="terms" rows="4" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('terms', $contract->terms) }}</textarea>
        </section>

        <x-ui.form-actions :cancel="$contract->exists ? route('service.contract.show', ['contract' => $contract->id]) : route('service.contract.index')" />
    </form>
</x-layouts.app>
