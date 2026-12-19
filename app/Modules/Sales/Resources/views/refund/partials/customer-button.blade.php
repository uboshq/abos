{{-- ⭐ গ্রাহকের পাতার "জমা টাকা নগদে ফেরত" (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬) — কেবল যাঁর চাবি আছে, আর গ্রাহকের জমা থাকলে --}}
@if (auth()->user()?->can('sales.refund.cash_back') && bccomp($customer->outstanding(), '0', 4) < 0)
    <x-ui.button tone="secondary" :href="route('sales.refund.advance.create', $customer)" data-advance-refund>
        {{ __('sales::refund.advance_title') }}
    </x-ui.button>
@endif
