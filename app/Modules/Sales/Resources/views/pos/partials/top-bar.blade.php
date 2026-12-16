{{--
    ⭐ POS কাউন্টারের দুই সারির টপ বার — মালিকের ok করা নমুনা v2 (১৭ ডিসেম্বর ২০২৬, POS-গ্যাজেট-কাউন্টার-নমুনা-১১-ডিসেম্বর/নমুনা-v2-টপবার.html)।
    উপরে: কোম্পানির লোগো + বড় মোটা নাম, নিচে শাখা · গ্রাহক (চাপলে মাঝখানে খোঁজা/নতুনের পপআপ, F3) · ফোন নম্বর · পয়েন্ট · আইটেম ·
          হলুদ ঘরে বিক্রয়কর্মী আর বিক্রির ধরন · ডানে অনলাইন, লেনদেন নং, টার্মিনাল, ＋, ঘণ্টা, বন্ধ।
    নিচে: তারিখ/সময়, শিফট, সদস্য, অনলাইন অর্ডার, বাকির সীমা।
    ⓘ বদল আর পুরনো কেনা "বিক্রির ধরন"-এ (কাউন্টার দুটো পরে — মালিক); ফেরত নিচের ডানের বোতামে (F8)। ওয়াইফাইয়ের চিহ্ন নেই।
    ⓘ বিক্রয়কর্মীর ঘর বিলের ফর্মের বাইরে, তাই `form=` দিয়ে সেই ফর্মেই জমা হয়।
--}}
@php
    $u = auth()->user();
    $company = $u?->currentCompany;
    $logo = $company?->logo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($company->logo_path) : null;
    $txn = $resumedId ? (\App\Modules\Sales\Models\SalesInvoice::query()->whereKey($resumedId)->value('document_no') ?? '—') : __('sales::counter.txn_new');
@endphp
<header class="pos-top" data-pos-top>
    <div class="pos-top-r1">
        <span class="pos-top-co">
            @if ($logo)
                <img src="{{ $logo }}" alt="" class="pos-top-logo">
            @else
                <span class="pos-top-logo is-text" aria-hidden="true">{{ mb_substr((string) $company?->name(), 0, 1) }}</span>
            @endif
            <span><b title="{{ $company?->name() }}">{{ $company?->name() }}</b><small>{{ $u?->currentBranch?->name() }}</small></span>
        </span>
        <button type="button" class="pos-top-f is-cust" @click="focusCustomer()" :class="custOpen && 'is-on'" data-pos-top-customer
                title="{{ __('sales::counter.top_customer_tip') }}">
            <span class="pos-top-av" x-text="(custName || '?').trim().charAt(0)"></span>
            <span><small>{{ __('sales::counter.top_customer') }} ▾</small><b :title="custName" x-text="custName || @js(__('sales::counter.top_walkin'))"></b></span>
        </button>
        <span class="pos-top-f"><small>{{ __('sales::counter.top_phone') }}</small><b class="tabular-nums" x-text="custPhone || '—'"></b></span>
        <span class="pos-top-f"><small>{{ __('sales::counter.points') }}</small><b class="tabular-nums" x-text="pointsInfo ? qty(pointsInfo.points) : '0'"></b></span>
        <span class="pos-top-f"><small>{{ __('sales::counter.cnt_items') }}</small><b class="tabular-nums" x-text="cartItems"></b></span>
        <span class="pos-top-yb">
            @if ($salespersonMode !== 'off')
                <label><small>{{ __('sales::counter.salesperson') }}@if ($salespersonMode === 'required') *@endif</small>
                    <select name="sales_person_id" form="pos-billform" @if ($salespersonMode === 'required') required @endif>
                        <option value="">{{ __('sales::counter.salesperson_pick') }}</option>
                        @foreach ($salespeople as $sp)
                            <option value="{{ $sp->id }}" @selected((string) old('sales_person_id') === (string) $sp->id)>{{ $sp->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label><small>{{ __('sales::counter.top_kind') }}</small>
                <select data-pos-sale-kind aria-label="{{ __('sales::counter.top_kind') }}">
                    <option selected>{{ __('sales::counter.top_kind_sale') }}</option>
                    <option disabled>{{ __('sales::counter.mode_swap') }} — {{ __('sales::counter.mode_soon') }}</option>
                    <option disabled>{{ __('sales::counter.mode_buy') }} — {{ __('sales::counter.mode_soon') }}</option>
                </select>
            </label>
        </span>
        <span class="pos-top-sp"></span>
        {{-- ⓘ নেটের অবস্থা — নেট গেলে লাল ([[pos.js]] init শোনে online/offline) --}}
        <span class="pos-net" role="status" data-pos-net>
            <i aria-hidden="true"></i><span data-on>{{ __('sales::counter.net_on') }}</span><span data-off hidden>{{ __('sales::counter.net_off') }}</span>
        </span>
        <span class="pos-top-kv"><small>{{ __('sales::counter.txn_label') }}</small><b class="tabular-nums">{{ $txn }}</b></span>
        <span class="pos-top-kv"><small>{{ __('sales::counter.top_terminal') }}</small><b>{{ $tillName }}</b></span>
        <span class="pos-top-tools">
            <x-shell.create-menu />
            <x-shell.notification-bell />
            <button type="button" data-counter-close class="pos-top-close">✕ {{ __('core.counter.close') }}</button>
        </span>
    </div>
    <div class="pos-top-r2 tabular-nums">
        <span><b>{{ __('sales::counter.top_when') }}:</b> <span x-text="clock"></span></span>
        <span><b>{{ __('sales::counter.top_shift') }}:</b> {{ __('sales::counter.top_shift_from', ['time' => $shift->opened_at?->format('H:i')]) }}</span>
        <span><b>{{ __('sales::counter.top_online') }}:</b> {{ __('sales::counter.top_no') }}</span>
        <span><b>{{ __('sales::counter.top_billing_by') }}:</b> {{ $u?->name }}</span>
    </div>
</header>
