{{--
    ⭐ বদল ও পুরনো কেনা — কাউন্টারের ভেতরেই (মালিক, ১৭ ডিসেম্বর ২০২৬: "বাই এবং এক্সচেঞ্জের নমুনা অনুযায়ী কাউন্টারগুলো করে ফেলো")।
    · বদল: ডানের "পুরনো ফোন" কার্ড থেকে এই পপআপ; দাম বিল থেকে বাদ যায়, বিলের সাথেই জমা (EX-…)।
    · পুরনো কেনা: বাঁয়ের বিলের জায়গায় বড় ঘর; ডানে "ক্রেতাকে দিতে হবে", জমা #pos-buyform → sales.pos.buy_back (BB-…)।
    ⓘ বিলের ফর্মের বাইরে — ফর্মের ভেতরে ফর্ম চলে না।
--}}
@if ($trade)
    {{-- বদল — পপআপ নয়, বাঁয়ের নিজের কলাম (নমুনা s3: তিন কলাম — পুরনো ফোন · বিল · টাকা; ১৮ ডিসেম্বর ২০২৬) --}}
    @include('sales::pos.partials.trade-swap')

    {{-- পুরনো কেনার বড় ঘর — বিলের জায়গায় --}}
    <section class="pos-card pos-buy" aria-labelledby="pos-buy-h">
        <header class="pos-buy-head">
            {{-- ⓘ নমুনা s4-এ শিরোনাম নেই — কলামগুলোই শুরু; পর্দা-পাঠকের জন্য থাকে --}}
            <h2 id="pos-buy-h" class="sr-only">{{ __('sales::counter.trade_buy_title') }}</h2>
        </header>
        {{-- ⭐ নমুনা s4-এর হুবহু বাঁ আর মাঝের কলাম (১৮ ডিসেম্বর ২০২৬); ডানের টাকার কলাম pay-panel-এর .pos-buypay --}}
        @include('sales::pos.partials.buy-fields')
    </section>

    {{-- ⓘ ছবির ঘরগুলো ফর্মের বাইরে, form="pos-buyform" দিয়ে এই ফর্মের — তাই multipart --}}
    @if ($buyFinishUrl ?? null)
        <form id="pos-buyfinish" method="POST" action="{{ $buyFinishUrl }}" hidden>@csrf</form>
    @endif
    <form id="pos-buyform" method="POST" action="{{ route('sales.pos.buy_back', $stay) }}" enctype="multipart/form-data" hidden>
        @csrf
        <input type="hidden" name="customer_id" :value="custId">
        <input type="hidden" name="warehouse_id" value="{{ $warehouse?->id }}">
        <input type="hidden" name="trade_in[product_id]" :value="trade.product_id">
        <input type="hidden" name="trade_in[imei]" :value="trade.imei">
        <input type="hidden" name="trade_in[imei2]" :value="trade.imei2">
        <input type="hidden" name="trade_in[grade_id]" :value="trade.grade_id">
        <input type="hidden" name="trade_in[price]" :value="trade.price">
        <input type="hidden" name="trade_in[nid]" :value="trade.nid">
        <input type="hidden" name="trade_in[nid_kept]" :value="buyNidKept ? 1 : 0">
        <input type="hidden" name="trade_in[declared]" :value="trade.declared ? 1 : 0">
        <input type="hidden" name="trade_in[data_wiped]" :value="trade.data_wiped ? 1 : 0">
        <input type="hidden" name="trade_in[neir_checked]" :value="trade.neir_checked ? 1 : 0">
        <input type="hidden" name="trade_in[accessories]" :value="trade.accessories">
        <input type="hidden" name="trade_in[approver_id]" :value="trade.approver_id">
        <input type="hidden" name="trade_in[approver_pin]" :value="trade.approver_pin">
        <input type="hidden" name="trade_in[ask_phone]" :value="buy.ask_phone ? 1 : 0">
        {{-- ⭐ নমুনা s4 — বিক্রেতা কত চাইলেন, ১২টা যাচাই, টাকার পথ ([[TradeInService::assertBuyBackEvidence()]]) --}}
        <input type="hidden" name="trade_in[asked_price]" :value="buy.asked">
        @foreach (array_keys(\App\Modules\Sales\Support\BuyBackChecks::QUESTIONS) as $check)
            <input type="hidden" name="trade_in[checks][{{ $check }}]" :value="buy.checks.{{ $check }}">
        @endforeach
        <input type="hidden" name="trade_in[pay_by]" :value="buy.pay_by">
        <input type="hidden" name="trade_in[pay_method_id]" :value="buy.pay_method_id">
        <input type="hidden" name="trade_in[pay_ref]" :value="buy.pay_ref">
    </form>
@endif
