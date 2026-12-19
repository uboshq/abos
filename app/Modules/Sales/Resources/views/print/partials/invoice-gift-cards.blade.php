{{--
    ⭐ এই বিলে বেচা গিফট কার্ড — নম্বর, মূল্য; গোপন কোড কেবল প্রথম ছাপায়, পরে ঢাকা (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[CounterGiftCards::receiptCards()]])।
    ⓘ চাই: `$sourceDocument` (আসল বিল — [[SalesPrintController::pdf()]] পাঠায়; `$doc` ছাপার কাগজ, বিল নয়)।
    ⛔ এক ছাপায় একবারই (@once) — থার্মাল আর "জমার ছক" দুই জায়গা থেকে ডাকা হলেও কোড একবারই পড়া হয়।
--}}
@if (($sourceDocument ?? null) instanceof \App\Modules\Sales\Models\SalesInvoice)
    @once
        @php
            $billCards = app(\App\Core\Contracts\CounterGiftCards::class)->receiptCards((int) $sourceDocument->id);
        @endphp
        @if ($billCards !== [])
            <div style="margin-top: 1.5mm; border-top: 1px dashed #000; padding-top: 1mm" data-bill-gift-cards>
                <div style="font-size: 8pt"><strong>{{ __('pos::gift.receipt_title') }}</strong></div>
                @foreach ($billCards as $bc)
                    <div style="font-size: 8pt" data-bill-gift-card>{{ $bc['code'] }} · ৳{{ \App\Core\Support\Money::format($bc['amount']) }} · {{ __('pos::gift.pin') }}: {{ $bc['pin'] ?? __('pos::gift.receipt_pin_hidden') }}</div>
                @endforeach
            </div>
        @endif
    @endonce
@endif
