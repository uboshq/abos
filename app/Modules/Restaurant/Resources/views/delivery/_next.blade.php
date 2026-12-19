{{-- ⓘ ডেলিভারির পরের ধাপ — রাইডারের হাতে দিতে নাম লাগে ([[DeliveryController::advance()]]); সারির ⋮ মেনু এখানে নিয়ে আসে --}}
<form id="advance-{{ $o->id }}" method="POST" action="{{ route('restaurant.delivery.advance', $o->id) }}" class="flex flex-wrap items-end gap-2">
    @csrf
    @if ($next === 'out')
        <div class="w-28 [&_label]:sr-only"><x-ui.field :id="'rider-'.$o->id" name="rider_name" :value="$o->rider_name" required maxlength="80" :placeholder="__('restaurant::delivery.rider')" :label="__('restaurant::delivery.rider')" /></div>
        <div class="w-28 [&_label]:sr-only"><x-ui.field :id="'rider-phone-'.$o->id" name="rider_phone" :value="$o->rider_phone" maxlength="30" inputmode="tel" :placeholder="__('restaurant::delivery.rider_phone')" :label="__('restaurant::delivery.rider_phone')" /></div>
    @endif
    <x-ui.button type="submit" tone="primary">{{ __('restaurant::delivery.next_'.$next) }}</x-ui.button>
</form>
