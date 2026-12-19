{{-- ⓘ রান্নাঘরে যাওয়া পদ সরানো — কারণসহ ([[OrderController::voidLine()]]); সারির ⋮ মেনু এখানে নিয়ে আসে --}}
<form id="void-{{ $l->id }}" method="POST" action="{{ route('restaurant.order.line.void', $l->id) }}" class="flex flex-wrap items-end gap-2">
    @csrf
    <div class="w-40 [&_label]:sr-only">
        <x-ui.field :id="'void-reason-'.$l->id" name="reason" required maxlength="200" :placeholder="__('restaurant::orders.void_reason')" :label="__('restaurant::orders.void_reason')" />
    </div>
    <x-ui.button type="submit" tone="danger">{{ __('restaurant::orders.void') }}</x-ui.button>
</form>
