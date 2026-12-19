{{-- ⓘ দলের বুকিংয়ের সারি: সেবা চলছে → বিল (একসাথে বা অতিথি ধরে); আগে → জমার পে-লিংক, পরে → বাকি টাকার --}}
<div class="flex flex-wrap items-end gap-2" data-group-actions="{{ $a->id }}">
    @if ($a->state === 'in_service' || ($a->state === 'completed' && ! $a->sales_invoice_id))
        @can('beauty.checkout')
            <x-ui.button :href="route('beauty.checkout.booking', $a->public_id)" data-group-bill>{{ __('beauty::foh.today.bill') }}</x-ui.button>
        @endcan
    @endif
    {{-- ⭐ সারি 52: ব্রাইডাল কোটেশন আর কিস্তির সূচি — আগামী বুকিংয়ে নতুন, চালু কোটেশন থাকলে সেটাই খোলে --}}
    @can('beauty.quote.manage')
        @if (\Illuminate\Support\Facades\Route::has('beauty.quote.create'))
            @php($liveQuote = \App\Modules\Beauty\Models\Quote::query()->where('appointment_id', $a->id)->where('state', '!=', 'replaced')->latest('id')->value('public_id'))
            @if ($liveQuote)
                <x-ui.button :href="route('beauty.quote.show', $liveQuote)" tone="secondary" data-group-quote>{{ __('beauty::quote.open_link') }}</x-ui.button>
            @elseif (in_array($a->state, ['requested', 'confirmed'], true) && $a->customer_id)
                <x-ui.button :href="route('beauty.quote.create', $a->public_id)" tone="secondary" data-group-quote>{{ __('beauty::quote.new') }}</x-ui.button>
            @endif
        @endif
    @endcan
    @if (in_array($a->state, ['requested', 'confirmed', 'arrived', 'in_service'], true))
        @include('beauty::foh._pay-link', ['appointment' => $a, 'purpose' => in_array($a->state, ['requested', 'confirmed'], true) ? 'deposit' : 'balance'])
    @endif
</div>
