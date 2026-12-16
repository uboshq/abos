{{--
    ⭐ বদল ও পুরনো কেনা — কাউন্টারের ভেতরেই (মালিক, ১৭ ডিসেম্বর ২০২৬: "বাই এবং এক্সচেঞ্জের নমুনা অনুযায়ী কাউন্টারগুলো করে ফেলো")।
    · বদল: ডানের "পুরনো ফোন" কার্ড থেকে এই পপআপ; দাম বিল থেকে বাদ যায়, বিলের সাথেই জমা (EX-…)।
    · পুরনো কেনা: বাঁয়ের বিলের জায়গায় বড় ঘর; ডানে "ক্রেতাকে দিতে হবে", জমা #pos-buyform → sales.pos.buy_back (BB-…)।
    ⓘ বিলের ফর্মের বাইরে — ফর্মের ভেতরে ফর্ম চলে না।
--}}
@if ($trade)
    {{-- বদলের পপআপ — পর্দার মাঝখানে --}}
    <div class="pos-cust-modal" x-show="tradeOpen && mode === 'swap'" x-cloak role="dialog" aria-modal="true" aria-labelledby="pos-trade-h" @click.self="tradeOpen = false">
        <div class="pos-cust-box pos-trade-box">
            <div class="pos-cust-head">
                <h2 id="pos-trade-h">{{ __('sales::counter.trade_swap_title') }}</h2>
                <button type="button" class="pos-cust-x" @click="tradeOpen = false">{{ __('sales::counter.cust_modal_close') }}</button>
            </div>
            @include('sales::pos.partials.trade-fields')
            <div class="pos-trade-foot">
                <span class="tabular-nums" x-show="tradeReady" x-cloak>{{ __('sales::counter.trade_off_bill') }} <b x-text="'৳' + money(trade.price)"></b></span>
                <button type="button" class="pos-trade-ok" @click="tradeOpen = false">{{ __('sales::counter.trade_done') }}</button>
            </div>
        </div>
    </div>

    {{-- পুরনো কেনার বড় ঘর — বিলের জায়গায় --}}
    <section class="pos-card pos-buy" aria-labelledby="pos-buy-h">
        <header class="pos-buy-head">
            <h2 id="pos-buy-h">{{ __('sales::counter.trade_buy_title') }}</h2>
            <p>{{ __('sales::counter.trade_buy_lead') }}</p>
        </header>
        @include('sales::pos.partials.trade-fields')
    </section>

    <form id="pos-buyform" method="POST" action="{{ route('sales.pos.buy_back', $stay) }}" hidden>
        @csrf
        <input type="hidden" name="customer_id" :value="custId">
        <input type="hidden" name="warehouse_id" value="{{ $warehouse?->id }}">
        <input type="hidden" name="trade_in[product_id]" :value="trade.product_id">
        <input type="hidden" name="trade_in[imei]" :value="trade.imei">
        <input type="hidden" name="trade_in[imei2]" :value="trade.imei2">
        <input type="hidden" name="trade_in[grade_id]" :value="trade.grade_id">
        <input type="hidden" name="trade_in[price]" :value="trade.price">
        <input type="hidden" name="trade_in[nid]" :value="trade.nid">
        <input type="hidden" name="trade_in[declared]" :value="trade.declared ? 1 : 0">
        <input type="hidden" name="trade_in[data_wiped]" :value="trade.data_wiped ? 1 : 0">
        <input type="hidden" name="trade_in[neir_checked]" :value="trade.neir_checked ? 1 : 0">
        <input type="hidden" name="trade_in[accessories]" :value="trade.accessories">
        <input type="hidden" name="trade_in[approver_id]" :value="trade.approver_id">
        <input type="hidden" name="trade_in[approver_pin]" :value="trade.approver_pin">
    </form>
@endif
