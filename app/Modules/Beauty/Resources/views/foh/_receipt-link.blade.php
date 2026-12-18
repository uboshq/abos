{{-- ⓘ বিল হলো → রসিদ ছাপার লিংক ([[ReceiptController]]; কাগজ POS-এর রসিদের সেটিংয়ে) --}}
@if (session('beauty_receipt'))
    <p class="mb-3 text-sm" data-receipt-link>
        <x-ui.button :href="session('beauty_receipt')" target="_blank" icon="printer">{{ __('beauty::foh.receipt.print') }}</x-ui.button>
    </p>
@endif
