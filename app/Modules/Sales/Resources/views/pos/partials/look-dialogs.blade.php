{{-- ⭐ দাম দেখা (Ctrl+P/F11) আর X রিপোর্ট (Ctrl+X) — কাউন্টারের পাতা থেকে আলাদা (১০০০ লাইনের সীমা; আচরণ একই) --}}
    {{-- Ctrl+P / F11 · দাম আর মজুদ দেখা — বিলে কিছু যোগ হয় না --}}
    <div x-show="checking" x-effect="panel($el, checking)" x-cloak class="pos-modal" @click.self="checking = false">
        <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-check-h">
            <h2 id="pos-check-h">{{ __('sales::counter.check_title') }}</h2>
            <p class="pos-hint">{{ __('sales::counter.check_hint') }}</p>
            <input type="search" x-model="checkTerm" x-ref="checkTerm" autocomplete="off" spellcheck="false"
                   placeholder="{{ __('sales::counter.search') }}" aria-label="{{ __('sales::counter.search') }}" class="pos-check-in">
            <table class="ui-lines pos-grid tabular-nums" x-show="checked.length > 0">
                <thead><tr>
                    <th scope="col">{{ __('sales::counter.col_product') }}</th>
                    <th scope="col" class="pos-r">{{ __('sales::counter.col_price') }}</th>
                    <th scope="col" class="pos-r">{{ __('sales::counter.col_stock') }}</th>
                </tr></thead>
                <tbody>
                    <template x-for="p in checked" :key="p.id">
                        <tr><td><b x-text="p.name"></b> <small class="pos-hint" x-text="p.code"></small></td>
                            {{-- ⭐ F11-এও পাইকারি বিক্রিতে পাইকারি দর; না থাকলে সাধারণ দাম আর নোট --}}
                            <td class="pos-r"><span x-text="'৳' + money(priceOf(p))"></span> <small class="pos-stk is-full" x-show="wholesale && wsaleOf(p) === null" x-cloak>{{ __('sales::counter.wsale_none') }}</small></td>
                            <td class="pos-r" :class="$num(p.available) <= 5 ? 'pos-low' : ''"><span x-text="qty(p.available)"></span> <span x-text="p.unit"></span></td></tr>
                    </template>
                </tbody>
            </table>
            <p class="pos-empty" x-show="checkTerm.trim() !== '' && checked.length === 0" x-cloak>{{ __('sales::counter.no_match') }}</p>
            <button type="button" class="pos-kb" @click="checking = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
        </div>
    </div>

    {{-- Ctrl+X · X রিপোর্ট — ক্যাশিয়ার কেবল গোনা দেখেন; নগদের অঙ্ক কেবল তত্ত্বাবধায়ক (না-দেখে গোনা রক্ষা) --}}
    <div x-show="xOpen" x-effect="panel($el, xOpen)" x-cloak class="pos-modal" @click.self="xOpen = false">
        <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-x-h">
            <h2 id="pos-x-h">{{ __('sales::counter.x_title', ['till' => $tillName]) }}</h2>
            <p class="pos-hint" x-show="xData === null && xError === ''">{{ __('sales::counter.x_loading') }}</p>
            <p class="pos-alert" role="alert" x-show="xError !== ''" x-text="xError"></p>
            <template x-if="xData">
                <div>
                    <dl class="pos-tot tabular-nums">
                        <div><dt>{{ __('sales::counter.x_number') }}</dt><dd x-text="xData.number"></dd></div>
                        <div><dt>{{ __('sales::counter.close_since') }}</dt><dd x-text="xData.since"></dd></div>
                        <div><dt>{{ __('sales::counter.x_bills') }}</dt><dd x-text="xData.bills"></dd></div>
                        <template x-if="xData.full">
                            <div class="is-muted"><dt>{{ __('sales::counter.x_opening') }}</dt><dd x-text="'৳' + money(xData.opening)"></dd></div>
                        </template>
                        <template x-if="xData.full">
                            <div class="is-muted"><dt>{{ __('sales::counter.x_cash_in') }}</dt><dd x-text="'৳' + money(xData.cash_in)"></dd></div>
                        </template>
                        <template x-if="xData.full">
                            <div class="is-muted"><dt>{{ __('sales::counter.x_cash_out') }}</dt><dd x-text="'৳' + money(xData.cash_out)"></dd></div>
                        </template>
                        <template x-if="xData.full">
                            <div><dt><b>{{ __('sales::counter.x_expected') }}</b></dt><dd><b x-text="'৳' + money(xData.expected)"></b></dd></div>
                        </template>
                    </dl>
                    <p class="pos-hint" x-show="!xData.full">{{ __('sales::counter.x_blind') }}</p>
                    <p class="pos-alert" role="status" x-show="xData.pickup_due">{{ __('sales::counter.x_pickup_due') }}</p>
                </div>
            </template>
            <button type="button" class="pos-kb" @click="xOpen = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
        </div>
    </div>
