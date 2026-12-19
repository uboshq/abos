{{-- ⓘ দলের বুকিংয়ের সারি: সেবা চলছে → বিল (একসাথে বা অতিথি ধরে); আগে → জমার পে-লিংক, পরে → বাকি টাকার --}}
<div class="flex flex-wrap items-end gap-2" data-group-actions="{{ $a->id }}">
    @if ($a->state === 'in_service' || ($a->state === 'completed' && ! $a->sales_invoice_id))
        @can('beauty.checkout')
            <x-ui.button :href="route('beauty.checkout.booking', $a->public_id)" data-group-bill>{{ __('beauty::foh.today.bill') }}</x-ui.button>
        @endcan
    @endif
    @if (in_array($a->state, ['requested', 'confirmed', 'arrived', 'in_service'], true))
        @include('beauty::foh._pay-link', ['appointment' => $a, 'purpose' => in_array($a->state, ['requested', 'confirmed'], true) ? 'deposit' : 'balance'])
    @endif
</div>
