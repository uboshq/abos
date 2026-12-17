{{--
    ⭐ ক্রেতার দিকের ডিসপ্লে — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা "ক্রেতার-ডিসপ্লে-নমুনা.html", "ওকে")।

    তিন অবস্থা: বিক্রি চলছে / পরিশোধ শেষ / কেউ নেই (অফার)। ⓘ নিজের খোল — মেনু, বার কিছুই নেই, পুরো পর্দা ক্রেতার।
    ⓘ মাপ পর্দার চওড়া ধরে (`html { font-size: 1.25vw }` → 1280px-এ 16px, 1920px-এ 24px) — ১০" ট্যাব থেকে টিভি, একই নকশা।
    ⛔ যা আসে তা কেবল [[CustomerDisplayState]]-এর ঘর; কেনা দাম, লাভ, মজুদ, পুরনো বাকি এই পাতায় কখনো পৌঁছায় না।
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-customer-display>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $shop }} — {{ __('pos::display.title') }}</title>
    <link rel="icon" href="{{ config('abos.login_brand') === 'managio' ? asset('brand/managio/favicon.svg').'?v=final-13dec' : asset('favicon.ico') }}">
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/js/app.js'])
    <style @nonce>
        html { font-size: 1.25vw; }
        body.cd { margin: 0; height: 100vh; overflow: hidden; background: #eef3fb; color: #152238; font-family: Inter, "Hind Siliguri", system-ui, sans-serif; }
        .cd-wrap { height: 100vh; display: flex; flex-direction: column; }
        .cd-top { flex: none; height: 4.75rem; background: #152238; color: #fff; display: flex; align-items: center; gap: 1rem; padding: 0 1.75rem; }
        .cd-logo { width: 2.75rem; height: 2.75rem; border-radius: .75rem; background: linear-gradient(135deg, #2160d8, #6d28d9); display: grid; place-items: center; font-weight: 800; font-size: 1.375rem; }
        .cd-shop { font-size: 1.375rem; font-weight: 700; line-height: 1.25; }
        .cd-shop small { display: block; font-size: .875rem; font-weight: 400; color: #aebbd0; }
        .cd-who { margin-left: auto; text-align: right; font-size: .9375rem; color: #cfd8e6; }
        .cd-who b { display: block; color: #fff; font-size: 1.125rem; }
        .cd-body { flex: 1; min-height: 0; display: grid; grid-template-columns: 1fr 26.25rem; }
        .cd-list { padding: 1.125rem 1.375rem; overflow: hidden; display: flex; flex-direction: column; justify-content: flex-end; gap: .625rem; }
        .cd-row { display: grid; grid-template-columns: 1fr auto; gap: .875rem; align-items: center; background: #fff; border: 1px solid #e1e7f1; border-radius: .75rem; padding: .75rem 1rem; }
        .cd-row.is-fresh { border-color: #2160d8; box-shadow: 0 0 0 3px #e6eefc; }
        .cd-nm { font-size: 1.25rem; font-weight: 600; line-height: 1.3; min-width: 0; }
        .cd-nm small { display: block; font-size: .9375rem; font-weight: 400; color: #5f6f8a; }
        .cd-chip { display: inline-flex; align-items: center; gap: .375rem; font-size: .875rem; color: #33415c; background: #f4f7fc; border-radius: 999px; padding: .125rem .625rem; margin-top: .25rem; }
        .cd-dot { width: .75rem; height: .75rem; border-radius: 50%; }
        .cd-amt { text-align: right; font-size: 1.375rem; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .cd-amt small { display: block; font-size: .9375rem; font-weight: 400; color: #5f6f8a; }
        .cd-off { color: #15803d; font-weight: 600; }
        .cd-side { background: #fff; border-left: 1px solid #e1e7f1; display: flex; flex-direction: column; padding: 1.375rem 1.625rem; gap: .875rem; }
        .cd-sum { display: flex; justify-content: space-between; gap: 1rem; font-size: 1.125rem; color: #33415c; font-variant-numeric: tabular-nums; }
        .cd-sum.is-good { color: #15803d; font-weight: 600; }
        .cd-pay { border-top: 2px dashed #e1e7f1; padding-top: .875rem; }
        .cd-pay span { font-size: 1.0625rem; color: #5f6f8a; }
        .cd-pay b { display: block; font-size: 3.5rem; line-height: 1.1; font-weight: 800; font-variant-numeric: tabular-nums; }
        .cd-qr { display: flex; gap: 1rem; align-items: center; background: #f1eafe; border-radius: .875rem; padding: .875rem; }
        .cd-qr img { flex: none; width: 7rem; height: 7rem; background: #fff; border-radius: .5rem; padding: .375rem; }
        .cd-qr p { font-size: 1rem; line-height: 1.45; color: #33415c; }
        .cd-qr p b { display: block; font-size: 1.1875rem; color: #6d28d9; }
        .cd-pts { background: #fff3df; border-radius: .75rem; padding: .625rem .875rem; font-size: 1rem; line-height: 1.5; color: #b45309; }
        .cd-foot { flex: none; height: 3.25rem; background: #fff; border-top: 1px solid #e1e7f1; display: flex; align-items: center; gap: 1.625rem; padding: 0 1.75rem; font-size: 1rem; color: #5f6f8a; }
        .cd-foot b { color: #152238; }
        .cd-foot .cd-r { margin-left: auto; }
        .cd-thanks { flex: 1; display: grid; grid-template-columns: 1fr 1fr; align-items: center; padding: 2.5rem 4.375rem; gap: 3.125rem; }
        .cd-ok { width: 6.875rem; height: 6.875rem; border-radius: 50%; background: #e7f6ec; display: grid; place-items: center; margin-bottom: 1.375rem; }
        .cd-ok svg { width: 3.5rem; height: 3.5rem; }
        .cd-thanks h1 { font-size: 3.25rem; line-height: 1.15; font-weight: 700; }
        .cd-thanks .cd-lead { font-size: 1.375rem; color: #33415c; margin-top: .75rem; line-height: 1.5; }
        .cd-card { background: #fff; border: 1px solid #e1e7f1; border-radius: 1rem; padding: 1.625rem 1.875rem; display: flex; flex-direction: column; gap: .75rem; }
        .cd-card .cd-sum { font-size: 1.25rem; }
        .cd-change { background: #e7f6ec; border-radius: .75rem; padding: 1rem 1.125rem; display: flex; justify-content: space-between; align-items: center; color: #15803d; font-size: 1.1875rem; }
        .cd-change b { font-size: 2.75rem; font-variant-numeric: tabular-nums; }
        .cd-idle { flex: 1; min-height: 0; display: grid; grid-template-columns: 1.25fr 1fr; }
        .cd-hero { position: relative; background: linear-gradient(140deg, #2160d8 0%, #4338ca 55%, #6d28d9 100%); color: #fff; padding: 3.5rem 3.75rem; display: flex; flex-direction: column; justify-content: center; gap: 1.125rem; overflow: hidden; }
        .cd-tag { align-self: flex-start; background: rgba(255, 255, 255, .18); border-radius: 999px; padding: .375rem 1rem; font-size: 1.0625rem; }
        .cd-hero h2 { font-size: 3.625rem; line-height: 1.1; font-weight: 700; }
        .cd-hero p { font-size: 1.375rem; color: #dfe7ff; max-width: 32rem; line-height: 1.5; }
        .cd-until { font-size: 1.125rem; color: #dfe7ff; }
        .cd-tiles { display: grid; grid-auto-rows: 1fr; gap: .875rem; padding: 1.375rem; }
        .cd-tile { border-radius: .875rem; padding: 1.125rem 1.375rem; display: flex; flex-direction: column; justify-content: center; gap: .375rem; }
        .cd-tile b { font-size: 1.5rem; }
        .cd-tile span { font-size: 1.0625rem; color: #5f6f8a; line-height: 1.45; }
        .cd-tile.is-v { background: #f1eafe; } .cd-tile.is-a { background: #fff3df; } .cd-tile.is-g { background: #e7f6ec; }
        /* ⭐ s14 (নমুনা v2) — বিক্রির অবস্থা: সাদা বিল বাঁয়ে, হালকা ঘর ডানে; নেভি মাথা/পট্টি নেই */
        .cd-wrap.is-sale .cd-top, .cd-wrap.is-sale .cd-foot { display: none; }
        .cd-wrap.is-sale .cd-body { grid-template-columns: 1.45fr 1fr; background: #fff; }
        .cd-bill { display: flex; flex-direction: column; min-height: 0; padding: 1.25rem 1.75rem 1.5rem; }
        .cd-bhd { display: flex; align-items: center; gap: .875rem; padding-bottom: .75rem; }
        .cd-bhd .cd-shop { color: #152238; font-size: 1.5rem; font-weight: 800; }
        .cd-bhd .cd-shop small { color: #5f6f8a; }
        .cd-logo.is-g { background: #166050; color: #fff; }
        .cd-bno { margin-left: auto; text-align: right; font-size: .875rem; color: #33415c; display: grid; gap: .25rem; }
        .cd-bno b { display: block; font-size: 1rem; color: #152238; }
        .cd-wrap.is-sale .cd-list { flex: 1; justify-content: flex-start; padding: 0; gap: 0; }
        .cd-wrap.is-sale .cd-row { background: transparent; border: 0; border-bottom: 1px solid #e1e7f1; border-radius: 0; padding: .875rem .25rem; }
        .cd-wrap.is-sale .cd-row.is-fresh { box-shadow: none; background: #f6f9ff; }
        .cd-amt s { font-size: .9375rem; font-weight: 400; color: #5f6f8a; margin-right: .5rem; }
        .cd-tot { display: grid; gap: .5rem; padding-top: 1rem; }
        .cd-wrap.is-sale .cd-pay { display: flex; justify-content: space-between; align-items: baseline; border-top: 1px solid #e1e7f1; padding-top: .75rem; }
        .cd-wrap.is-sale .cd-pay span { font-size: 1.75rem; font-weight: 800; color: #152238; }
        .cd-wrap.is-sale .cd-pay b { font-size: 2.25rem; color: #166050; }
        .cd-wrap.is-sale .cd-side { background: #f4f6fa; border-left: 1px solid #e1e7f1; justify-content: center; align-items: center; padding: 2rem; }
        .cd-brand { display: flex; flex-direction: column; align-items: center; gap: 1rem; width: 100%; text-align: center; }
        .cd-logo.is-big { width: 4.5rem; height: 4.5rem; border-radius: 1rem; font-size: 2.25rem; }
        .cd-brand h2 { font-size: 2.25rem; font-weight: 800; }
        .cd-offer { width: 100%; background: #166050; color: #fff; border-radius: 1rem; padding: 1.5rem 1.75rem; text-align: left; display: grid; gap: .5rem; }
        .cd-offer small { color: #cfe7df; font-size: .875rem; }
        .cd-offer b { font-size: 1.625rem; }
        .cd-offer span { color: #e3f1ec; font-size: 1rem; }
        .cd-dots { display: flex; gap: .375rem; }
        .cd-dots i { width: .5rem; height: .5rem; border-radius: 50%; background: #cbd5e1; }
        .cd-dots i.is-on { background: #166050; }
        .cd-body.is-qr .cd-qr { flex-direction: column; text-align: center; background: transparent; padding: 0; gap: .75rem; }
        .cd-body.is-qr .cd-qr img { width: min(22rem, 100%); height: auto; aspect-ratio: 1; border: 1px solid #e1e7f1; border-radius: 1rem; padding: 1rem; }
        .cd-qr-lead { font-size: 1.125rem; color: #33415c; }
        .cd-qr-amt { font-size: 3rem; font-weight: 800; color: #152238; font-variant-numeric: tabular-nums; }
        .cd-body:not(.is-qr) .cd-qr-lead, .cd-body:not(.is-qr) .cd-qr-amt { display: none; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="cd">
    <div class="cd-wrap" :class="isSale() ? 'is-sale' : ''" x-data="customerDisplay(@js(['stateUrl' => $stateUrl, 'paidSeconds' => $paidSeconds, 'slides' => count($offers)]))" data-customer-display-root>
        <header class="cd-top">
            <div class="cd-logo" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop, 0, 1)) }}</div>
            <div class="cd-shop">{{ $shop }}@if ($place !== '')<small>{{ $place }}</small>@endif</div>
            <div class="cd-who" x-show="hasCustomer()" x-cloak>{{ __('pos::display.customer') }}<b><span x-text="customerName()"></span><span x-show="customerTier() !== ''"> · ★ <span x-text="customerTier()"></span></span></b></div>
            @if ($hours !== '')
                <div class="cd-who" x-show="! hasCustomer()">{{ __('pos::display.open') }}<b>{{ $hours }}</b></div>
            @endif
        </header>

        {{--
            ১. বিক্রি চলছে — নমুনা v2 s14 (মালিকের ok, ১১ ডিসেম্বর ২০২৬): বাঁয়ে সাদা বিল (দোকান, বিল নম্বর, গ্রাহক, সারি, নিচে হিসাব),
            ডানে হালকা ঘর — অফার ঘোরে, বাংলা QR এলে বড় QR (অঙ্কসহ)। ⓘ এই অবস্থায় নেভি মাথা আর নিচের পট্টি নেই (.cd-wrap.is-sale)।
        --}}
        <main class="cd-body" :class="hasQr() ? 'is-qr' : ''" x-show="isSale()" x-cloak data-display-phase="sale">
            <section class="cd-bill">
                <header class="cd-bhd">
                    <div class="cd-logo is-g" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop, 0, 1)) }}</div>
                    <div class="cd-shop">{{ $shop }}@if ($place !== '')<small>{{ $place }}</small>@endif</div>
                    <div class="cd-bno">
                        <span x-show="s.bill_no !== ''">{{ __('pos::display.bill') }}<b x-text="s.bill_no"></b></span>
                        <small x-show="hasCustomer()"><span x-text="customerName()"></span><span x-show="customerTier() !== ''"> · <span x-text="customerTier()"></span></span></small>
                    </div>
                </header>
                <div class="cd-list" aria-live="polite">
                    <template x-for="(line, i) in s.lines" :key="i">
                        <div class="cd-row" :class="line.fresh ? 'is-fresh' : ''">
                            <div class="cd-nm">
                                <span x-text="line.name"></span>
                                <small><span x-show="line.detail !== ''" x-text="line.detail"></span><span x-show="line.detail !== ''"> · </span><span x-text="lineSub(line)"></span></small>
                                <span class="cd-chip" x-show="hasColour(line)"><span class="cd-dot" :style="swatchStyle(line)"></span><span x-text="colourName(line)"></span></span>
                            </div>
                            <div class="cd-amt">
                                <s x-show="hasLineDiscount(line)" x-text="taka(lineWas(line))"></s>
                                <span x-text="taka(line.amount)"></span>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="cd-tot tabular-nums">
                    <div class="cd-sum"><span>{{ __('pos::display.goods') }} · <span x-text="pieces()"></span> {{ __('pos::display.pieces') }}</span><span x-text="taka(s.totals.gross)"></span></div>
                    <div class="cd-sum is-good" x-show="hasDiscount()"><span>{{ __('pos::display.saved') }}</span><span x-text="minus(s.totals.discount)"></span></div>
                    <div class="cd-sum" x-show="hasPointsSpent()"><span>{{ __('pos::display.points_spent') }}</span><span x-text="minus(s.totals.points)"></span></div>
                    <div class="cd-pay"><span>{{ __('pos::display.payable') }}</span><b data-display-payable x-text="taka(s.totals.payable)"></b></div>
                    <div class="cd-pts" x-show="hasPoints()">★ {{ __('pos::display.points_earn') }} <b>+<span x-text="pointsEarn()"></span></b> · {{ __('pos::display.points_now') }} <span x-text="pointsBalance()"></span></div>
                </div>
            </section>
            <aside class="cd-side">
                <div class="cd-qr" x-show="hasQr()">
                    <p class="cd-qr-lead">{{ __('pos::display.qr_scan') }}</p>
                    <img :src="qrSrc()" alt="{{ __('pos::display.qr_title') }}">
                    <b class="cd-qr-amt" x-text="taka(s.totals.payable)"></b>
                    <p><span x-show="s.bill_no !== ''">{{ __('pos::display.qr_bill') }} <span x-text="s.bill_no"></span> · </span>{{ __('pos::display.qr_set') }}</p>
                </div>
                <div class="cd-brand" x-show="! hasQr()">
                    <div class="cd-logo is-g is-big" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop, 0, 1)) }}</div>
                    <h2>{{ $shop }}</h2>
                    @foreach ($offers as $at => $offer)
                        <div class="cd-offer" x-show="isSlide({{ $at }})" @if ($at > 0) x-cloak @endif>
                            <small>{{ __('pos::display.offer_tag') }}</small>
                            <b>{{ $offer['name'] }}</b>
                            @if ($offer['summary'] !== null)<span>{{ $offer['summary'] }}</span>@endif
                        </div>
                    @endforeach
                    @if (count($offers) > 1)
                        <div class="cd-dots" aria-hidden="true">
                            @foreach ($offers as $at => $offer)<i :class="isSlide({{ $at }}) ? 'is-on' : ''"></i>@endforeach
                        </div>
                    @endif
                </div>
            </aside>
        </main>

        {{-- ২. পরিশোধ শেষ --}}
        <main class="cd-thanks" x-show="isPaid()" x-cloak data-display-phase="paid">
            <div>
                <div class="cd-ok"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" fill="none" stroke="#15803d" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
                <h1 data-page-title><span x-show="hasCustomer()">{{ __('pos::display.thanks_named') }} <span x-text="customerName()"></span>!</span><span x-show="! hasCustomer()">{{ __('pos::display.thanks') }}</span></h1>
                <p class="cd-lead">{{ __('pos::display.thanks_lead') }}</p>
            </div>
            <div class="cd-card">
                <div class="cd-sum"><span>{{ __('pos::display.bill_total') }}</span><b x-text="taka(s.totals.payable)"></b></div>
                <template x-for="(part, i) in parts()" :key="i">
                    <div class="cd-sum"><span x-text="part.label"></span><span x-text="taka(part.amount)"></span></div>
                </template>
                <div class="cd-change" x-show="hasChange()"><span>{{ __('pos::display.change') }}</span><b x-text="taka(change())"></b></div>
                <div class="cd-sum is-good" x-show="hasPoints()"><span>{{ __('pos::display.points_added') }}</span><span>+<span x-text="pointsEarn()"></span> · {{ __('pos::display.points_now') }} <span x-text="pointsBalance()"></span></span></div>
            </div>
        </main>

        {{-- ৩. কেউ নেই — অফার (Promotion মডিউলের চলমান, এই শাখার সবার জন্য খোলা অফার; [[SalesOffers::showcase()]]) --}}
        <main class="cd-idle" x-show="isIdle()" data-display-phase="idle">
            <section class="cd-hero">
                @forelse ($offers as $at => $offer)
                    <div x-show="isSlide({{ $at }})" @if ($at > 0) x-cloak @endif data-display-offer>
                        <span class="cd-tag">{{ __('pos::display.offer_tag') }}</span>
                        <h2>{{ $offer['name'] }}</h2>
                        @if ($offer['summary'] !== null)<p>{{ $offer['summary'] }}</p>@endif
                        @if ($offer['ends_on'] !== '')<p class="cd-until">{{ __('pos::display.until', ['date' => \Illuminate\Support\Carbon::parse($offer['ends_on'])->format('d M Y')]) }}</p>@endif
                    </div>
                @empty
                    <span class="cd-tag">{{ __('pos::display.welcome_tag') }}</span>
                    <h2>{{ $shop }}</h2>
                    <p>{{ __('pos::display.welcome') }}</p>
                @endforelse
            </section>
            <section class="cd-tiles">
                <div class="cd-tile is-v"><b>{{ __('pos::display.tile_see') }}</b><span>{{ __('pos::display.tile_see_body') }}</span></div>
                <div class="cd-tile is-g"><b>{{ __('pos::display.tile_pay') }}</b><span>{{ __('pos::display.tile_pay_body') }}</span></div>
                {{-- ⓘ পয়েন্টের টাইল কেবল অফার/পয়েন্টের ব্যবস্থা চালু থাকলে — না থাকা সুবিধার কথা পর্দায় নয় --}}
                @if ($loyalty)
                    <div class="cd-tile is-a"><b>{{ __('pos::display.tile_points') }}</b><span>{{ __('pos::display.tile_points_body') }}</span></div>
                @endif
            </section>
        </main>

        <footer class="cd-foot">
            <span x-show="! isIdle()">{{ __('pos::display.bill') }} <b x-text="s.bill_no"></b></span>
            @if ($wifi !== '')
                <span x-show="isIdle()">Wi-Fi: <b>{{ $wifi }}</b></span>
            @endif
            <span class="cd-r">{{ __('pos::display.foot') }}</span>
        </footer>
    </div>
</body>
</html>
