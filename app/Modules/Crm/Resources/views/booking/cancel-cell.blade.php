{{-- ⓘ সামনের সাক্ষাতের সারিতে বাতিল — কারণ লিখেই বাতিল ([[BookingPageController::cancel]]) --}}
<form method="POST" action="{{ route('crm.booking.cancel', $b->id) }}" class="flex items-center gap-2">
    @csrf
    <x-ui.field cell required name="reason" id="crm-booking-reason-{{ $b->id }}" label="{{ __('crm::booking.reason') }}" type="text" maxlength="200" placeholder="{{ __('crm::booking.reason') }}" class="w-40 text-xs" />
    <x-ui.button type="submit" tone="secondary">{{ __('crm::booking.cancel') }}</x-ui.button>
</form>
