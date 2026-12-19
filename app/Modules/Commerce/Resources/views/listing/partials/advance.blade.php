{{-- ⭐ গ্যাপ ৬৫ — প্রি-অর্ডার/ব্যাক-অর্ডার আর আসার দিন ([[ListingAdvanceController]]); খালি = সাধারণ (মজুদ ধরে) --}}
<form method="POST" class="flex flex-wrap items-center gap-1" action="{{ route('commerce.listing.advance', $row) }}" data-listing-advance>
    @csrf
    @method('PUT')
    <select name="advance_mode" aria-label="{{ __('commerce::advance.column') }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-1 py-0.5 text-sm">
        <option value="" @selected($row->advance_mode === null)>{{ __('commerce::advance.mode.none') }}</option>
        @foreach (\App\Modules\Commerce\Models\StorefrontProduct::ADVANCE_MODES as $m)
            <option value="{{ $m }}" @selected($row->advance_mode === $m)>{{ __('commerce::advance.mode.'.$m) }}</option>
        @endforeach
    </select>
    <input type="date" name="available_on" value="{{ $row->available_on?->toDateString() }}" aria-label="{{ __('commerce::advance.available_on') }}"
           class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-1 py-0.5 text-sm">
    <button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">{{ __('commerce::limits.save') }}</button>
</form>
