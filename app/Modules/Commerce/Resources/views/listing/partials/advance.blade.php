{{-- ⭐ গ্যাপ ৬৫ — প্রি-অর্ডার/ব্যাক-অর্ডার আর আসার দিন ([[ListingAdvanceController]]); খালি = সাধারণ (মজুদ ধরে) --}}
<form method="POST" class="flex flex-wrap items-center gap-1" action="{{ route('commerce.listing.advance', $row) }}" data-listing-advance>
    @csrf
    @method('PUT')
    <x-ui.select name="advance_mode" :id="'advance-mode-'.$row->id" :label="__('commerce::advance.column')" cell
                 :options="['' => __('commerce::advance.mode.none')] + collect(\App\Modules\Commerce\Models\StorefrontProduct::ADVANCE_MODES)->mapWithKeys(fn ($m) => [$m => __('commerce::advance.mode.'.$m)])->all()"
                 :selected="(string) $row->advance_mode" />
    <x-ui.field type="date" name="available_on" :id="'advance-on-'.$row->id" :label="__('commerce::advance.available_on')" cell :value="$row->available_on?->toDateString()" />
    <button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">{{ __('commerce::limits.save') }}</button>
</form>
