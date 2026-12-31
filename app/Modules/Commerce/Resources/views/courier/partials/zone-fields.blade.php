{{-- ⓘ একটা জোনের ঘরগুলো — নতুন আর বদল দুই ফর্মেই ([[CourierController::saveZone()]]) --}}
<x-ui.field name="name" :label="__('commerce::shipment.zone_name')" :value="$zone?->name" required maxlength="80" />
<x-ui.field name="areas" :label="__('commerce::shipment.zone_areas')" :value="$zone?->areas" :hint="__('commerce::shipment.zone_areas_hint')" required maxlength="4000" />
<x-ui.select name="courier" :label="__('commerce::shipment.courier_label')" placeholder="—" :options="$courierOptions" :selected="$zone?->courier" />
{{-- ⭐ নম্বর হাতে না লিখে কুরিয়ারের তালিকা থেকে নাম দেখে বাছা ([[courier-places.js]]); JS ছাড়া ঘরগুলো আগের মতোই লেখা যায় --}}
<div class="block text-sm sm:col-span-3 lg:col-span-3" data-courier-places="{{ route('commerce.courier.places', '__courier__') }}"
     data-pick="{{ __('commerce::shipment.places.pick') }}" data-loading="{{ __('commerce::shipment.places.loading') }}" data-none="{{ __('commerce::shipment.places.none') }}"
     data-label-city="{{ __('commerce::shipment.places.city') }}" data-label-zone="{{ __('commerce::shipment.places.zone') }}" data-label-area="{{ __('commerce::shipment.places.area') }}">
    <x-ui.button type="button" tone="secondary" size="sm" data-places-open>{{ __('commerce::shipment.places.open') }}</x-ui.button>
    <div data-places-body class="mt-2 flex flex-wrap gap-2"></div>
</div>
<x-ui.field name="city_ref" type="number" min="1" :label="__('commerce::shipment.city_ref')" :value="$zone?->city_ref" />
<x-ui.field name="zone_ref" type="number" min="1" :label="__('commerce::shipment.zone_ref')" :value="$zone?->zone_ref" />
<x-ui.field name="area_ref" type="number" min="1" :label="__('commerce::shipment.area_ref')" :value="$zone?->area_ref" />
<x-ui.field name="charge" type="number" step="0.01" min="0" inputmode="decimal" :label="__('commerce::shipment.charge')" :value="$zone?->charge ?? '0'" required />
<x-ui.field name="days" type="number" min="0" max="60" :label="__('commerce::shipment.days')" :value="$zone?->days ?? 3" required />
{{-- ⭐ গ্যাপ ৫৬ — মালের অঙ্ক ধরে চার্জের ধাপ; প্রতি লাইনে "মাল=চার্জ" --}}
<div class="block text-sm sm:col-span-3 lg:col-span-2" data-zone-rates>
    <label for="zone-rates-{{ $zone?->id ?? 'new' }}">{{ __('commerce::zone_rates.field') }}</label>
    <textarea id="zone-rates-{{ $zone?->id ?? 'new' }}" name="rates" rows="2" maxlength="1000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono text-sm" placeholder="1000=80">{{ $zone?->ratesText() }}</textarea>
    <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::zone_rates.hint') }}</span>
</div>
{{-- ⭐ গ্যাপ ৬৬ — ওজন ধরে চার্জের ধাপ; প্রতি লাইনে "গ্রাম=চার্জ" --}}
<div class="block text-sm sm:col-span-3 lg:col-span-2" data-zone-weight-rates>
    <label for="zone-weight-rates-{{ $zone?->id ?? 'new' }}">{{ __('commerce::zone_rates.weight_field') }}</label>
    <textarea id="zone-weight-rates-{{ $zone?->id ?? 'new' }}" name="weight_rates" rows="2" maxlength="1000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono text-sm" placeholder="2000=100">{{ $zone?->ratesText(\App\Modules\Commerce\Models\ZoneRate::WEIGHT) }}</textarea>
    <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::zone_rates.weight_hint') }}</span>
</div>
<label class="flex items-end gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4" @checked($zone?->is_active ?? true)> {{ __('commerce::payment.on') }}</label>
