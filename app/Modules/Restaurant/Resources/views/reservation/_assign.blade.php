{{-- ⓘ বুকিংয়ে টেবিল দেওয়া ([[ReservationController::assign()]]); সারির ⋮ মেনু এখানে নিয়ে আসে --}}
<form id="assign-{{ $b->id }}" method="POST" action="{{ route('restaurant.reservation.assign', $b->id) }}" class="flex items-end gap-2">
    @csrf
    <div class="[&_label]:sr-only">
        <x-ui.select :id="'assign-table-'.$b->id" name="table_id" :options="$tableOptions" :selected="$b->table_id" :label="__('restaurant::bookings.table')" />
    </div>
    <x-ui.button type="submit">{{ __('restaurant::bookings.give_table') }}</x-ui.button>
</form>
