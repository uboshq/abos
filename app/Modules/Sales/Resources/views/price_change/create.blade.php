{{--
    ⭐ পণ্য ও দাম › দাম বদল (ক) — মালিকের "ওকে" দেওয়া নমুনা `দাম-বদল-নমুনা.html` #a, 12 Dec 2026 ([[PriceChangeController::create()]])।
    ⓘ সারি আর একসাথের হিসাব [[price-change.js]]-এ; দাম বসে কেবল অনুমোদনে ([[PriceChanges]])।
    ⛔ লাইভ চলে @alpinejs/csp-এ — বাঁধনে কেবল ডাক আর সরল পথ।
--}}
@php
    $t = fn (string $k, array $r = []) => __('sales::price_change.'.$k, $r);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $t('title') }}</x-slot:title>
    <x-page-js name="counter" />
    <x-page-css name="price-change" />

    <div data-pch
         data-live-still x-data="priceChange({
             products: @js($products),
             max: @js($max),
             draftKey: @js($draftKey),
             texts: {
                 shown: @js($t('shown', ['shown' => ':shown', 'all' => ':all'])),
                 picked: @js($t('picked', ['n' => ':n'])),
                 nProducts: @js($t('n_products', ['n' => ':n'])),
                 clearConfirm: @js($t('clear_confirm')),
             },
         })">
        <div class="ph">
            <h1 data-page-title>{{ $t('products_and_prices') }} · {{ $t('title') }}</h1>
            <span class="sp"></span>
            <span class="tag t-a">{{ $t('draft_here') }}</span>
            @can('sales.price_change.view')
                <a class="btn" href="{{ route('sales.price_change.index') }}">{{ $t('papers_link') }}</a>
            @endcan
        </div>

        @if ($errors->any())
            <div class="note" role="alert" style="margin-bottom: 12px">
                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('sales.price_change.store') }}" class="pc" @submit="submit($event)">
            @csrf
            <template x-for="(r, i) in changed" :key="r.id">
                <span hidden>
                    <input type="hidden" :name="field(i, 'product_id')" :value="r.id">
                    <input type="hidden" :name="field(i, 'new_price')" :value="sendValue(r)">
                </span>
            </template>

            <div class="lc">
                <section class="card fbar2" aria-label="{{ $t('search') }}">
                    <label class="fsearch2">
                        <x-ui.licon name="search" :size="18" />
                        <span class="sr-only">{{ $t('search') }}</span>
                        <input type="search" x-model="q" placeholder="{{ $t('search') }}" autocomplete="off">
                    </label>
                    <label class="sr-only" for="pch-cat">{{ $t('col_category') }}</label>
                    <select id="pch-cat" class="sel" x-model="cat">
                        <option value="">{{ $t('all_categories') }}</option>
                        <template x-for="c in categories" :key="c"><option :value="c" x-text="c"></option></template>
                    </select>
                    <label class="sr-only" for="pch-brand">{{ $t('col_brand') }}</label>
                    <select id="pch-brand" class="sel" x-model="brand">
                        <option value="">{{ $t('all_brands') }}</option>
                        <template x-for="b in brands" :key="b"><option :value="b" x-text="b"></option></template>
                    </select>
                    <span class="muted num" x-text="shownText()"></span>
                </section>

                <div class="bulk" role="group" aria-label="{{ $t('together') }}">
                    <b class="num" x-text="pickedText()"></b><span>{{ $t('together') }}</span>
                    <span class="sg">
                        <button type="button" :class="dirClass('up')" :aria-pressed="dir === 'up'" @click="setDir('up')">{{ $t('raise') }}</button>
                        <button type="button" :class="dirClass('down')" :aria-pressed="dir === 'down'" @click="setDir('down')">{{ $t('lower') }}</button>
                    </span>
                    <label class="sr-only" for="pch-by">{{ $t('by') }}</label>
                    <input id="pch-by" class="amt num" inputmode="decimal" x-model="by">
                    <span class="sg">
                        <button type="button" :class="unitClass('pct')" :aria-pressed="unit === 'pct'" @click="setUnit('pct')">%</button>
                        <button type="button" :class="unitClass('tk')" :aria-pressed="unit === 'tk'" @click="setUnit('tk')">৳</button>
                    </span>
                    <label for="pch-round">{{ $t('round') }}</label>
                    <select id="pch-round" class="sel" x-model="round">
                        <option value="1">{{ $t('round_1') }}</option>
                        <option value="10">{{ $t('round_10') }}</option>
                        <option value="9">{{ $t('round_9') }}</option>
                    </select>
                    <button type="button" class="btn pri" @click="applyPicked()" :disabled="pickedCount === 0">{{ $t('apply_picked') }}</button>
                    <span class="sp"></span>
                    <button type="button" class="btn" @click="resetPrices()">{{ $t('reset') }}</button>
                </div>

                <section class="card tablecard">
                    <div class="tw">
                        <table class="ui-lines grid num">
                            <thead>
                                <tr>
                                    <th scope="col" style="width: 34px"><input type="checkbox" :checked="allPicked" @change="toggleAll()" aria-label="{{ $t('pick_all') }}"></th>
                                    <th scope="col">{{ $t('col_product') }}</th>
                                    <th scope="col">{{ $t('col_category') }}</th>
                                    <th scope="col">{{ $t('col_brand') }}</th>
                                    <th scope="col" class="r">{{ $t('col_cost') }}</th>
                                    <th scope="col" class="r">{{ $t('col_old') }}</th>
                                    <th scope="col" class="r">{{ $t('col_new') }}</th>
                                    <th scope="col" class="r">{{ $t('col_change') }}</th>
                                    <th scope="col" class="r">{{ $t('col_margin') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="r in shownRows" :key="r.id">
                                    <tr :class="rowClass(r)">
                                        <td><input type="checkbox" :checked="r.sel" @change="toggle(r)" :aria-label="r.name"></td>
                                        <td>
                                            <div class="pn">
                                                <span class="pimg" :style="avatarStyle(r)" aria-hidden="true" x-text="initials(r)"></span>
                                                <span><b x-text="r.name"></b><small x-text="r.code"></small></span>
                                            </div>
                                        </td>
                                        <td x-text="r.category"></td>
                                        <td x-text="r.brand"></td>
                                        <td class="r" x-text="costText(r)"></td>
                                        <td class="r" x-text="oldText(r)"></td>
                                        <td class="r"><input :class="npClass(r)" inputmode="decimal" x-model="r.nw" @change="save()" aria-label="{{ $t('col_new') }}" :aria-label="@js($t('col_new')) + ' — ' + r.name"></td>
                                        <td class="r"><span :class="deltaClass(r)" x-text="deltaText(r)"></span></td>
                                        <td class="r"><span :class="marginClass(r)" x-text="marginText(r)"></span></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <button type="button" class="btn more" x-show="more" @click="showMore()">+</button>
                    </div>
                    <div class="lfoot2"><span>{{ $t('foot_edit') }}</span><span class="sp"></span><span>{{ $t('foot_new') }}</span></div>
                </section>
            </div>

            <div class="rc">
                <section class="card box" aria-live="polite">
                    <h2>{{ $t('on_this_paper') }}</h2>
                    <dl class="kv num">
                        <dt>{{ $t('changing') }}</dt><dd x-text="changedText()"></dd>
                        <dt class="muted">{{ $t('going_up') }}</dt><dd class="up" x-text="upCount"></dd>
                        <dt class="muted">{{ $t('going_down') }}</dt><dd class="down" x-text="downCount"></dd>
                        <dt class="muted">{{ $t('below_cost') }}</dt><dd x-text="lossCount"></dd>
                    </dl>
                    <div style="margin-top: 12px; font-size: 13px; font-weight: 600">{{ $t('row_limit') }} <span class="num" x-text="limitText()"></span></div>
                    <div :class="limClass()"><i :style="limitStyle()"></i></div>
                    <div class="muted" style="font-size: 12.5px">{{ $t('row_limit_note', ['max' => $max]) }}</div>
                </section>

                <section class="card box">
                    <div class="fl">
                        <label for="pch-why">{{ $t('reason') }} <em>*</em></label>
                        <textarea id="pch-why" x-ref="why" name="reason" :class="whyClass()" x-model="reason" @input="reasonInput()"
                                  maxlength="500" placeholder="{{ $t('reason_hint') }}" :aria-invalid="reasonBad" aria-describedby="pch-why-err"></textarea>
                        <div id="pch-why-err" class="err" x-show="reasonBad" x-cloak>{{ $t('reason_needed') }}</div>
                    </div>
                </section>

                <section class="card box" style="flex: 1; display: flex; flex-direction: column; gap: 10px">
                    <h2>{{ $t('what_next') }}</h2>
                    <ol class="steps">
                        @if ($signer !== null)
                            <li><span class="d d1">1</span><span>{{ $t('next_1', ['who' => $signer]) }}</span></li>
                            <li><span class="d d2">2</span><span>{{ $t('next_2') }}</span></li>
                            <li><span class="d d3">3</span><span>{{ $t('next_3') }}</span></li>
                        @else
                            <li><span class="d d2">!</span><span>{{ $t('next_1_off') }}</span></li>
                        @endif
                    </ol>
                    <div class="note">{{ $t('next_note') }}</div>
                    <div style="margin-top: auto">
                        <button type="submit" class="go" :disabled="cannotSend">
                            <x-ui.licon name="check" :size="20" />{{ $signer !== null ? $t('send') : $t('send_now') }}
                        </button>
                    </div>
                </section>
            </div>
        </form>
    </div>
</x-layouts.app>
