{{--
    ⭐ রিটেইল ক্রয় কাউন্টার v2 — মালিকের "ওকে" দেওয়া নমুনা পর্দা 2, 2খ, 2গ (12 Dec 2026;
    `মালিকের-ফাইল/রিটেইল-ম্যানেজমেন্ট-নমুনা-১২-ডিসেম্বর/নমুনা.html` #s2 #s2b #s2c)।
    ⓘ সারি মডেলপ্রতি একটা, নিচে রঙের ফিতা (রং = নিজের পণ্য, [[ProductVariants]]); IMEI পপআপ রং ধরে, পাতায় পাতায়; ছবি রং ধরে।
    ⓘ পাতার মাথায় ভাগের ট্যাব নেই — বাঁয়ের মেনুর ভিতরের মেনুতে (পারচেজ › ক্রয় কাউন্টার)।
    ⛔ নিজের নিশ্চিত-করার কোড নেই: ফর্ম যায় `purchase.direct.store`-এ, আগে সারাংশ `purchase.direct.overview` ([[DirectPurchaseController::counter()]])।
--}}
@php
    use App\Modules\Inventory\Models\Product;
    use App\Modules\Inventory\Services\ProductGallery;
    use Illuminate\Support\Facades\Route;

    $t = fn (string $k, array $r = []) => __('purchase::counter.'.$k, $r);
    $done = session('counter_done');
    // ⓘ খসড়া কেবল এই কম্পিউটারে — চাবিতে কোম্পানি · শাখা · মানুষ, তাই অন্য শাখা বা অন্য মানুষের হাতে যায় না
    $draftKey = 'abos.pcounter.'.\App\Core\Support\CompanyContext::id().'.'.(\App\Core\Support\CompanyContext::branchId() ?? 0).'.'.auth()->id();
    $newProduct = Route::has('inventory.product.create') ? route('inventory.product.create') : null;
    $fromPo = Route::has('purchase.order.index') ? route('purchase.order.index') : null;
    $labels = Route::has('inventory.label.index') ? route('inventory.label.index') : null;
    $canEdit = auth()->user()?->can('create', Product::class) ?? false;
    // ⓘ সাপ্লায়ারের বাক্সে দুই লাইন — নাম, তারপর মোবাইল · ছোট ঠিকানা (মালিক, ১৩ ডিসেম্বর ২০২৬ রাত)
    $supplierInfo = $suppliers->mapWithKeys(fn ($s) => [(string) $s->id => ['phone' => (string) ($s->phone ?? ''), 'code' => (string) $s->code,
        'short' => mb_substr((string) $s->name(), 0, 2), 'place' => \Illuminate\Support\Str::limit(trim((string) ($s->address() ?? '')), 40)]]);
    $newSupplier = Route::has('supplier.create') && (auth()->user()?->can('supplier.create') ?? false) ? route('supplier.create') : null;
    $id = '__ID__';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $t('title') }}</x-slot:title>
    <x-page-js name="counter" />
    <x-page-css name="purchase-counter" />

    <div data-pcounter
         data-live-still x-data="purchaseCounter({
             catalogue: @js($products),
             extras: @js($extras),
             packs: @js($packs),
             needsSignature: @js($priceNeedsSignature),
             canEdit: @js($canEdit),
             draftKey: @js($draftKey),
             defaults: { supplierId: @js((string) old('supplier_id', '')), warehouseId: @js((string) ($warehouse?->id ?? '')), today: @js(now()->toDateString()), done: @js($done !== null) },
             urls: {
                 piece: @js(route('pos.purchase.piece')), fresh: @js(route('pos.purchase.fresh')), loadedAt: @js(now()->getTimestamp()), piecesFile: @js(route('pos.purchase.pieces_file')), csrf: @js(csrf_token()),
                 colourStore: @js(route('inventory.product.colours.store', $id)),
                 photos: @js(route('inventory.product.photos', $id)),
                 photoStore: @js(route('inventory.product.photos.store', $id)),
                 photoMain: @js(route('inventory.product.photos.main', [$id, '__A__'])),
                 photoRemove: @js(route('inventory.product.photos.destroy', [$id, '__A__'])),
             },
             texts: {
                 notFound: @js($t('not_found')), pickPhoneFirst: @js($t('pick_phone_first')), dupInPaper: @js($t('dup_in_paper')),
                 imeiBad: @js($t('imei_bad')), checkFailed: @js($t('check_failed')), notNeeded: @js($t('not_needed')), notNeededShort: @js($t('not_needed_short')),
                 piecesLeft: @js($t('pieces_left')), piecesDone: @js($t('pieces_done')), clearConfirm: @js($t('clear_confirm')),
                 colourPieces: @js($t('colour_pieces')), pickColour: @js($t('pick_colour')), chkColour: @js($t('chk_colour')),
                 colourNow: @js($t('colour_now')), bulkAdded: @js($t('bulk_added')), csvOnly: @js($t('csv_only')), fileReading: @js($t('file_reading')), photoRemoveConfirm: @js($t('photo_remove_confirm')),
                 chkSupplier: @js($t('chk_supplier')), chkPrices: @js($t('chk_prices')), chkPieces: @js($t('chk_pieces')),
                 wholesaleShort: @js($t('wholesale_short')), chkMoney: @js($t('chk_money')), chkPrice: @js($t('chk_price')), chkPriceSign: @js($t('chk_price_sign')),
             },
         })"
         @keydown.window.f2.prevent="$refs.scan.focus()"
         @keydown.window.f4.prevent="current && openPieces(current)"
         @keydown.window.f9.prevent="save()"
         @keydown.window.f10.prevent="current && openPhotos(current)"
         @keydown.window.f12.prevent="go()"
         @keydown.window.escape="clearAll()">

        {{-- ⭐ মাথার সারি নেই — মালিক, ১৩ ডিসেম্বর ২০২৬ রাত: "ক্রয় কাউন্টার" লেখা আর "PO থেকে আনুন" উপরে থাকবে না; পাতার নাম বাঁয়ের মেনুতে জ্বলে,
             PO এখন সাপ্লায়ারের সারিতে, খসড়ার খবর নিচের চাবির সারিতে। ডানের মোট বিলের কলাম তাই একদম মাথা থেকে শুরু হয়। --}}
        <h1 class="sr-only" data-page-title>{{ $t('title') }}</h1>

        @if ($done)
            <div class="pc-done" role="status">
                <span>{{ $t('done', ['no' => $done['no'], 'party' => $done['party'], 'total' => $done['total']]) }}</span>
                <a class="pc-btn" href="{{ $done['view'] }}">{{ $t('view') }}</a>
                <a class="pc-btn" href="{{ $done['print'] }}" target="_blank" rel="noopener">{{ $t('print') }}</a>
            </div>
        @endif

        @if ($errors->any())
            <div class="pc-errors" role="alert">
                <ul class="m-0 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('purchase.direct.store') }}" data-confirm-overview="{{ route('purchase.direct.overview') }}" data-final-confirm
              class="pc-recv" @submit="busy = true">
            @csrf
            <input type="hidden" name="{{ \App\Core\Support\CounterMode::PARAM }}" value="1">
            <input type="hidden" name="from" value="pos">
            <input type="hidden" name="unload_mode" :value="unloadMode">
            <input type="hidden" name="bill_discount_mode" value="amount">

            {{-- ⓘ বিলের লাইন — রং-প্রতি একটা; পিস রং ধরে ([[purchase-counter.js]] postLines) --}}
            <template x-for="(r, i) in postLines" :key="r.k">
                <span hidden>
                    <input type="hidden" :name="field(i, 'product_id')" :value="r.c.id">
                    <input type="hidden" :name="field(i, 'unit_id')" :value="r.l.unitId" :disabled="!r.l.unitId">
                    <input type="hidden" :name="field(i, 'qty')" :value="r.c.qty">
                    <input type="hidden" :name="field(i, 'rate')" :value="r.l.rate">
                    <input type="hidden" :name="field(i, 'sales_price')" :value="r.l.sales">
                    <input type="hidden" :name="field(i, 'wholesale_price')" :value="r.l.wsale" :disabled="!r.l.wsale">
                    <input type="hidden" :name="field(i, 'mrp')" :value="r.l.mrp">
                    <template x-if="r.l.track"><input type="hidden" :name="field(i, 'serial_kind')" :value="r.l.kind"></template>
                    <template x-for="(p, j) in r.pieces" :key="p.no">
                        <span>
                            <input type="hidden" :name="serialField(i, j, 'no')" :value="p.no">
                            <input type="hidden" :name="serialField(i, j, 'no2')" :value="p.no2" :disabled="!p.no2">
                        </span>
                    </template>
                </span>
            </template>

            <div class="pc-lcol">
                {{-- ⭐ সাপ্লায়ারের সারি — মালিক, ১৩ ডিসেম্বর ২০২৬ রাত (নমুনা `ক্রয়-কাউন্টার-উপরের-সারি-নমুনা-১৩-ডিসেম্বর.html`, "ঠিক আছে"):
                     সরাসরি ক্রয়ের কাউন্টারের মতো বাঁয়ে রঙিন সাপ্লায়ারের বাক্স — শুধু নাম, নিচে মোবাইল · ছোট ঠিকানা; তারপর কেবল
                     বিলের তারিখ, বিল নম্বর, গুদাম আর "PO থেকে আনুন"। ⓘ চালান নম্বর আর মাল আসার দিন ঐচ্ছিক ([[DirectPurchaseRules]]) —
                     ঘর নেই, তবে খসড়ায় থাকা মান লুকানো ঘরে যায়, হারায় না। --}}
                <section class="pc-card pc-suphead">
                    <div class="pc-sbox">
                        <x-ui.licon name="search" :size="18" class="pc-sq" />
                        <div class="pc-sname">
                            <label class="sr-only" for="pc-supplier">{{ $t('supplier') }}</label>
                            <select id="pc-supplier" name="supplier_id" x-model="supplierId" required>
                                <option value="">{{ $t('find_supplier') }}</option>
                                @foreach ($suppliers as $s)
                                    <option value="{{ $s->id }}">{{ $s->name() }}</option>
                                @endforeach
                            </select>
                            <small class="pc-num" x-show="supplierId"
                                   x-text="supplierLine(@js($supplierInfo))"></small>
                        </div>
                        @if ($newSupplier)
                            <a class="pc-sadd" href="{{ $newSupplier }}" target="_blank" rel="noopener" aria-label="{{ $t('new_supplier') }}" title="{{ $t('new_supplier') }}">+</a>
                        @endif
                    </div>
                    <div>
                        <label for="pc-date">{{ $t('bill_date') }}</label>
                        {{-- ⓘ ABOS-এর নিজের তারিখের ঘর (দিন-মাস-বছর), ব্রাউজারের নয় — [[DatesAndNegativesReadTheSameEverywhereTest]] --}}
                        <x-ui.date dense id="pc-date" name="trx_date" bind-iso="trxDate" bind-model="trxDate" title="{{ $t('bill_date') }}" class="pc-num" />
                    </div>
                    <div>
                        <label for="pc-bill">{{ $t('supplier_bill') }}</label>
                        <input id="pc-bill" name="supplier_bill_no" x-model="supplierBillNo" maxlength="64" autocomplete="off" class="pc-num">
                    </div>
                    <div>
                        <label for="pc-wh">{{ $t('warehouse_short') }}</label>
                        <select id="pc-wh" name="warehouse_id" x-model="warehouseId">
                            @foreach ($warehouses as $w)
                                <option value="{{ $w->id }}">{{ $w->name() }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($fromPo)
                        <div>
                            <a class="pc-btn pc-po" href="{{ $fromPo }}">{{ $t('from_po') }} <kbd class="pc-kbd">F7</kbd></a>
                        </div>
                    @endif
                    <input type="hidden" name="supplier_challan_no" :value="supplierChallanNo">
                    <input type="hidden" name="received_on" :value="receivedOn" :disabled="!receivedOn">
                </section>

                <div>
                    <label class="pc-scanbar">
                        <x-ui.licon name="scan-barcode" :size="26" />
                        <span class="sr-only">{{ $t('scan') }}</span>
                        <input type="text" x-ref="scan" x-model="term" @input="search()" @keydown.enter.prevent="enter()"
                               placeholder="{{ $t('scan') }}" autocomplete="off" spellcheck="false">
                        <span class="pc-modes" role="group" aria-label="{{ $t('scan') }}">
                            <button type="button" :aria-pressed="mode === 'auto'" @click="setMode('auto')">{{ $t('mode_auto') }}</button>
                            <button type="button" :aria-pressed="mode === 'product'" @click="setMode('product')">{{ $t('mode_product') }}</button>
                            <button type="button" :aria-pressed="mode === 'piece'" @click="setMode('piece')">{{ $t('mode_piece') }}</button>
                        </span>
                        <kbd class="pc-kbd">F2</kbd>
                    </label>
                    <div class="pc-scanhelp">
                        <span>{!! $t('scan_help_box') !!}</span><span>{!! $t('scan_help_carton') !!}</span><span>{!! $t('scan_help_piece') !!}</span>
                    </div>
                    <p class="pc-miss" role="alert" x-show="miss" x-text="miss" style="margin-top: 6px"></p>
                    <ul class="pc-picks pc-card" x-show="picks.length" style="margin-top: 6px">
                        <template x-for="p in picks" :key="p.id">
                            <li><button type="button" @click="add(p)"><b x-text="p.name"></b><span class="pc-muted pc-num" x-text="p.code"></span></button></li>
                        </template>
                    </ul>
                    {{-- ⭐ বানান ভুলেও — কাছাকাছি পণ্য (মালিক, ২১ ডিসেম্বর ২০২৬) --}}
                    <div class="pc-picks pc-card" x-show="near.length" x-cloak data-pc-near>
                        <p class="pc-muted">{{ __('sales::counter.did_you_mean') }}</p>
                        <ul>
                            <template x-for="p in near" :key="p.id">
                                <li><button type="button" @click="add(p)"><b x-text="p.name"></b><span class="pc-muted pc-num" x-text="p.code"></span></button></li>
                            </template>
                        </ul>
                    </div>
                </div>

                <section class="pc-card pc-lines">
                    <table class="ui-lines pc-grid pc-num">
                        <thead>
                            <tr>
                                <th scope="col" style="width: 28px">#</th>
                                <th scope="col">{{ $t('col_product') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_qty') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_rate') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_sales') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_wholesale') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_mrp') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_margin') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_total') }}</th>
                                <th scope="col" style="width: 40px"><span class="sr-only">{{ $t('menu') }}</span></th>
                            </tr>
                        </thead>
                        <template x-for="(l, i) in lines" :key="l.key">
                            <tbody>
                                <tr :class="sel === l.key && 'is-sel'" @click="sel = l.key">
                                    <td x-text="i + 1"></td>
                                    <td>
                                        <div class="pc-pn">
                                            <button type="button" class="pc-phb" :class="photos(l) === 0 && 'is-add'" @click.stop="openPhotos(l)"
                                                    :aria-label="@js($t('photos')) + ' — ' + l.name">
                                                <x-ui.icon name="eye" :size="17" />
                                                <b x-text="photos(l) || '+'"></b>
                                            </button>
                                            <span>
                                                <b><span x-text="l.name"></span>
                                                    <span class="pc-tag pc-t-b" x-show="hasCartons(l)">{{ $t('carton_tag') }}</span>
                                                    <span class="pc-tag pc-t-a" x-show="priceChanged(l)" x-text="needsSignature ? @js($t('price_change_sign')) : @js($t('price_change'))"></span></b>
                                                <small><span x-text="l.code"></span>
                                                    <span x-show="priceChanged(l)" x-text="' · ' + @js($t('old_sales', ['amount' => '__A__'])).replace('__A__', oldSalesMoney(l))"></span></small>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="pc-r"><b x-text="qty(l)"></b></td>
                                    <td class="pc-r"><input class="pc-inp" inputmode="decimal" x-model="l.rate" aria-label="{{ $t('col_rate') }}"></td>
                                    <td class="pc-r"><input class="pc-inp" :class="priceChanged(l) && 'is-warn'" inputmode="decimal" x-model="l.sales" aria-label="{{ $t('col_sales') }}"></td>
                                    {{-- ⭐ the wholesale price (owner, 20 Dec 2026) - optional; blank leaves the product's own --}}
                                    <td class="pc-r"><input class="pc-inp" inputmode="decimal" x-model="l.wsale" aria-label="{{ $t('col_wholesale') }}"></td>
                                    <td class="pc-r"><input class="pc-inp" inputmode="decimal" x-model="l.mrp" aria-label="{{ $t('col_mrp') }}"></td>
                                    <td class="pc-r"><span class="pc-mg" :class="margin(l) === null ? '' : (margin(l) >= 0 ? 'is-up' : 'is-down')" x-text="margin(l) === null ? '—' : margin(l) + '%'"></span>
                                        <small class="block" x-show="wmargin(l) !== null" x-text="wmarginText(l)"></small></td>
                                    <td class="pc-r"><b x-text="money(lineTotal(l))"></b></td>
                                    <td>
                                        <div class="pc-menuwrap" @click.outside="menuFor === l.key && (menuFor = null)">
                                            <button type="button" class="pc-dots" @click.stop="menuFor = menuFor === l.key ? null : l.key"
                                                    :aria-expanded="menuFor === l.key" aria-haspopup="menu" aria-label="{{ $t('menu') }}">⋮</button>
                                            <ul class="pc-menu" role="menu" x-show="menuFor === l.key" x-cloak>
                                                @if ($labels)
                                                    <li role="none"><a role="menuitem" href="{{ $labels }}" target="_blank" rel="noopener">{{ $t('menu_label') }}</a></li>
                                                @endif
                                                <li role="none"><a role="menuitem" :href="@js(route('inventory.product.show', $id)).replace('__ID__', l.modelId)" target="_blank" rel="noopener">{{ $t('menu_history') }}</a></li>
                                                <li role="none" x-show="canEdit"><button type="button" role="menuitem" @click="openColourForm(l)">{{ $t('menu_colour') }}</button></li>
                                                <li role="none"><button type="button" role="menuitem" class="is-danger" @click="remove(l)">{{ $t('remove') }}</button></li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                                <tr class="pc-rib" :class="sel === l.key && 'is-sel'">
                                    <td></td>
                                    <td colspan="9">
                                        <div class="pc-ribbon">
                                            <span class="pc-rl">{{ $t('colour') }}</span>
                                            <template x-for="c in l.colours" :key="c.id">
                                                <span class="pc-rc" :class="{ 'is-todo': l.track && !colourDone(l, c), 'is-done': colourDone(l, c), 'is-active': l.active === c.id }">
                                                    <button type="button" class="pc-open" @click="l.track ? openPieces(l, c.id) : (l.active = c.id)"
                                                            :aria-label="(c.label || @js($t('no_colour'))) + ' — ' + colourTag(l, c)">
                                                        <i class="pc-sw" :style="swatchStyle(c)"></i>
                                                        <b x-text="c.label || @js($t('no_colour'))"></b>
                                                    </button>
                                                    <input class="pc-qty" inputmode="numeric" x-model="c.qty" aria-label="{{ $t('col_qty') }}" :aria-label="(c.label || @js($t('no_colour'))) + ' — ' + @js($t('col_qty'))">
                                                    <em :class="!l.track ? 'is-na' : (colourDone(l, c) ? 'is-ok' : 'is-left')" x-text="colourTag(l, c)"></em>
                                                    <u x-show="l.track" aria-hidden="true"><i :style="shareStyle(l, c)"></i></u>
                                                </span>
                                            </template>
                                            <template x-if="cf && cf.key === l.key">
                                                <span class="pc-cform">
                                                    <label class="sr-only" :for="cfId(l)">{{ $t('colour_name') }}</label>
                                                    <input type="text" :id="cfId(l)" x-ref="cfLabel" x-model="cf.label" maxlength="40" placeholder="{{ $t('colour_name') }}" aria-label="{{ $t('colour_name') }}" @keydown.enter.prevent="saveColour()">
                                                    <input type="color" x-model="cf.swatch" aria-label="{{ $t('colour_swatch') }}">
                                                    <button type="button" class="pc-btn is-pri" @click="saveColour()" :disabled="cf.busy">{{ $t('save') }}</button>
                                                    <button type="button" class="pc-btn" @click="cf = null">{{ $t('cancel') }}</button>
                                                    <span class="pc-miss" x-show="cf.err" x-text="cf.err"></span>
                                                </span>
                                            </template>
                                            <button type="button" class="pc-rc is-add" x-show="canEdit && !(cf && cf.key === l.key)" @click="openColourForm(l)">{{ $t('add_colour') }}</button>
                                            <span class="pc-sp"></span>
                                            <button type="button" class="pc-imgo" :class="goodPieces(l).length === qty(l) && 'is-ok'" x-show="l.track" @click="openPieces(l)">
                                                <span x-text="@js($t('pieces_button')).replace(':tag', pieceTag(l))"></span><kbd>F4</kbd>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </template>
                    </table>
                    <p class="pc-muted" x-show="!lines.length" style="padding: 24px; text-align: center; margin: 0">{{ $t('empty') }}</p>
                </section>
            </div>

            {{-- ⭐ ডানের কলাম — সরাসরি ক্রয়ের কাউন্টারের মতো (মালিকের স্ক্রিনশট, ১৩ ডিসেম্বর ২০২৬ রাত): মাথায় মোট বিল, নিচে বিলের হিসাব,
                 তারপর মাল আনার খরচ, পরিশোধ; "নিশ্চিত করার আগে" একদম নিচে, নিশ্চিত বোতামের ঠিক উপরে। --}}
            <div class="pc-rcol">
                <section class="pc-card pc-total pc-num">
                    <div class="pc-th"><span>{{ $t('bill_total') }}</span><b x-text="money(payable)"></b></div>
                    <div class="pc-tb">
                        <div class="pc-tl"><span x-text="@js($t('count', ['lines' => '__L__', 'pieces' => '__P__'])).replace('__L__', lines.length).replace('__P__', pieces)"></span></div>
                        <div class="pc-tl"><span>{{ $t('subtotal') }}</span><b x-text="money(goods)"></b></div>
                        <div class="pc-tl is-disc"><label for="pc-disc">{{ $t('bill_discount') }}</label><input id="pc-disc" name="bill_discount" inputmode="decimal" x-model="discount"></div>
                        <div class="pc-tl is-pay"><span>{{ $t('total_payable') }}</span><b x-text="money(payable)"></b></div>
                        <div class="pc-tl is-paid"><span>{{ $t('paid_this') }}</span><b x-text="paying > 0 ? money(paying) : '—'"></b></div>
                        <div class="pc-tl is-left"><span>{{ $t('bill_left') }}</span><b x-text="money(owed)"></b></div>
                    </div>
                </section>

                <section class="pc-card pc-cost pc-num">
                    <h2>{{ $t('cost_title') }} <small>{{ $t('cost_note') }}</small></h2>
                    <div class="pc-cl">
                        <label for="pc-fare">{{ $t('transport') }}<small>{{ $t('transport_tag') }}</small></label>
                        <input id="pc-fare" name="transport_cost" inputmode="decimal" x-model="transport">
                    </div>
                    <div class="pc-cl is-carrier" x-show="hasTransport()">
                        <label for="pc-carrier">{{ $t('carrier') }}</label>
                        <input id="pc-carrier" name="carrier_name" maxlength="120" :required="hasTransport()">
                    </div>
                </section>

                <section class="pc-card pc-money">
                    <div class="pc-payseg" role="group" aria-label="{{ $t('payable') }}">
                        <button type="button" :aria-pressed="payMode === 'cash'" @click="payMode = 'cash'">{{ $t('pay_cash') }}</button>
                        <button type="button" :aria-pressed="payMode === 'part'" @click="payMode = 'part'">{{ $t('pay_part') }}</button>
                        <button type="button" :aria-pressed="payMode === 'due'" @click="payMode = 'due'">{{ $t('pay_due') }}</button>
                    </div>
                    <div class="pc-sum pc-num" x-show="payMode !== 'due'">
                        <div x-show="payMode === 'part'"><label for="pc-paid">{{ $t('paid_now') }}</label><input id="pc-paid" inputmode="decimal" x-model="paidNow"></div>
                        <div><label for="pc-method">{{ $t('method') }}</label>
                            <select id="pc-method" x-model="methodId" :name="paying > 0 ? 'deposits[0][payment_method_id]' : ''">
                                <option value=""></option>
                                @foreach ($depositMethods as $m)
                                    <option value="{{ $m['id'] }}">{{ $m['label'] }}</option>
                                @endforeach
                            </select></div>
                        <div><label for="pc-acc">{{ $t('account') }}</label>
                            <select id="pc-acc" x-model="accountId" :name="paying > 0 ? 'deposits[0][account_id]' : ''">
                                <option value=""></option>
                                @foreach ($moneyAccounts as $a)
                                    <option value="{{ $a->id }}">{{ $a->name() }}</option>
                                @endforeach
                            </select></div>
                        <input type="hidden" :name="paying > 0 ? 'deposits[0][amount]' : ''" :value="(paying / 100).toFixed(2)">
                    </div>
                </section>

                <section class="pc-card pc-ready" aria-live="polite">
                    <h2>{{ $t('ready') }}</h2>
                    <ul>
                        <template x-for="c in checks" :key="c.text">
                            <li>
                                <span :class="c.ok === true ? 'is-ok' : (c.ok === false ? 'is-no' : 'is-warn')" aria-hidden="true"
                                      x-text="c.ok === true ? '✓' : (c.ok === false ? '✗' : '!')"></span>
                                <template x-if="c.pieces">
                                    <button type="button" class="pc-lnk" x-text="c.text" @click="openPiecesByKey(c.key)"></button>
                                </template>
                                <template x-if="!c.pieces"><span x-text="c.text"></span></template>
                            </li>
                        </template>
                    </ul>
                </section>

                <button type="submit" class="pc-go" x-ref="go" data-overview-trigger :disabled="!ready || busy">
                    <span>{{ $t('go') }}</span><kbd>F12</kbd>
                </button>
            </div>
        </form>

        <div class="pc-keys">
            <button type="button" class="pc-kb" @click="$refs.scan.focus()"><span>{{ $t('k_scan') }}</span><kbd>F2</kbd></button>
            @if ($newProduct)
                <a class="pc-kb" href="{{ $newProduct }}" target="_blank" rel="noopener" @keydown.window.f3.prevent="openNew(@js($newProduct))"><span>{{ $t('k_new') }}</span><kbd>F3</kbd></a>
            @endif
            <button type="button" class="pc-kb" @click="current && openPieces(current)" :disabled="!current || !current.track"><span>{{ $t('k_piece') }}</span><kbd>F4</kbd></button>
            @if ($fromPo)
                <a class="pc-kb" href="{{ $fromPo }}" @keydown.window.f7.prevent="goTo(@js($fromPo))"><span>{{ $t('k_po') }}</span><kbd>F7</kbd></a>
            @endif
            <button type="button" class="pc-kb" @click="save()"><span>{{ $t('k_draft') }}</span><kbd>F9</kbd></button>
            <button type="button" class="pc-kb" @click="current && openPhotos(current)" :disabled="!current"><span>{{ $t('k_photos') }}</span><kbd>F10</kbd></button>
            <span class="pc-sp"></span>
            <span class="pc-tag pc-t-a" role="status" x-text="savedAt ? @js($t('draft_saved', ['time' => '__T__'])).replace('__T__', savedAt) : @js($t('draft_here'))">{{ $t('draft_here') }}</span>
            <button type="button" class="pc-kb is-esc" @click="clearAll()"><span>{{ $t('k_cancel') }}</span><kbd>Esc</kbd></button>
            <button type="button" class="pc-kb is-ok" @click="go()" :disabled="!ready || busy"><span>{{ $t('k_go') }}</span><kbd>F12</kbd></button>
        </div>

        {{-- ═══ 2খ — IMEI ও রং ═══ --}}
        <template x-if="im && imLine">
            <div class="pc-veil" @click.self="im = null">
                <div class="pc-modal is-im" role="dialog" aria-modal="true" aria-labelledby="pc-im-title">
                    <div class="pc-mh">
                        <h2 id="pc-im-title" x-text="(imLine.kind === 'serial' ? @js($t('im_title_serial', ['name' => '__N__'])) : @js($t('im_title', ['name' => '__N__']))).replace('__N__', imLine.name)"></h2>
                        <span class="pc-tag pc-num" :class="goodPieces(imLine).length === qty(imLine) ? 'pc-t-g' : 'pc-t-a'" x-text="pieceTag(imLine)"></span>
                        <span class="pc-sp"></span>
                        <button type="button" class="pc-btn" @click="im = null">{{ $t('close') }} <kbd class="pc-kbd">Esc</kbd></button>
                    </div>
                    <div class="pc-ibody">
                        <div class="pc-ileft">
                            <label class="pc-iscan">
                                <x-ui.licon name="scan-barcode" :size="20" />
                                <span class="sr-only" x-text="imLine.kind === 'serial' ? @js($t('im_scan_serial')) : @js($t('im_scan'))"></span>
                                <input type="text" x-ref="imScan" x-model="im.scan" @keydown.enter.prevent="imScan()" :placeholder="imLine.kind === 'serial' ? @js($t('im_scan_serial')) : @js($t('im_scan'))" autocomplete="off" spellcheck="false">
                            </label>
                            <p class="pc-note" role="status" x-show="im.note" x-text="im.note" style="margin: 0"></p>
                            <div class="pc-bulk">
                                <label class="pc-bk">
                                    <x-ui.icon name="attachment" :size="20" />
                                    <b>{{ $t('im_file') }}</b><small>{{ $t('im_file_sub') }}</small>
                                    <input type="file" accept=".xlsx,.csv,.txt,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain" class="sr-only" @change="fileIn($event)">
                                </label>
                                <button type="button" class="pc-bk" @click="im.showPaste = !im.showPaste" :aria-expanded="im.showPaste">
                                    <x-ui.icon name="paper" :size="20" />
                                    <b>{{ $t('im_paste') }}</b><small>{{ $t('im_paste_sub') }}</small>
                                </button>
                                <template x-if="im.showPaste">
                                    <div style="display: grid; gap: 6px">
                                        <label class="sr-only" for="pc-paste">{{ $t('im_paste') }}</label>
                                        <textarea id="pc-paste" class="pc-paste pc-num" x-model="im.paste"></textarea>
                                        <button type="button" class="pc-btn is-pri" @click="pasteIn()">{{ $t('im_paste_go') }}</button>
                                    </div>
                                </template>
                                <button type="button" class="pc-bk" @click="focusImScan()">
                                    <x-ui.icon name="grid" :size="20" />
                                    <b>{{ $t('im_qr') }}</b><small>{{ $t('im_qr_sub') }}</small>
                                </button>
                            </div>
                            <h3 class="pc-ih">{{ $t('im_by_colour') }}</h3>
                            <div class="pc-cbar pc-num">
                                <template x-for="c in imLine.colours" :key="c.id">
                                    <button type="button" :aria-pressed="sameId(im.colour, c.id)" @click="pickImColour(c)">
                                        <i class="pc-sw pc-sw-14" :style="swatchStyle(c)"></i>
                                        <span x-text="c.label || @js($t('no_colour'))"></span>
                                        <u><em :style="shareStyle(imLine, c)"></em></u>
                                        <b x-text="goodPieces(imLine, c.id).length + ' / ' + c.qty"></b>
                                    </button>
                                </template>
                            </div>
                            <h3 class="pc-ih">{{ $t('im_rules') }}</h3>
                            <ul class="pc-rules">
                                <li x-show="imLine.kind !== 'serial'">✓ {{ $t('im_rule_luhn') }}</li>
                                <li x-text="'✓ ' + (imLine.kind === 'serial' ? @js($t('im_rule_dup_serial')) : @js($t('im_rule_dup')))"></li>
                                <li>✓ {{ $t('im_rule_stock') }}</li>
                                <li>✓ {{ $t('im_rule_colour') }}</li>
                            </ul>
                        </div>
                        <div class="pc-iright">
                            <div class="pc-itool">
                                <div class="pc-fseg pc-num" role="group" aria-label="{{ $t('col_state') }}">
                                    @foreach (['all' => 'f_all', 'ok' => 'f_ok', 'left' => 'f_left', 'bad' => 'f_bad'] as $f => $label)
                                        <button type="button" @if ($f === 'bad') class="is-bad" @endif :aria-pressed="im.filter === '{{ $f }}'" @click="imFilter('{{ $f }}')">{{ $t($label) }} <b x-text="imCount('{{ $f }}')"></b></button>
                                    @endforeach
                                </div>
                                <label class="sr-only" for="pc-im-q">{{ $t('im_search') }}</label>
                                <input id="pc-im-q" class="pc-fsearch pc-num" type="search" x-model="im.q" @input="im.page = 1" placeholder="{{ $t('im_search') }}" autocomplete="off">
                            </div>
                            <div class="pc-selbar" x-show="im.picked.length" role="group">
                                <b x-text="@js($t('im_picked', ['n' => '__N__'])).replace('__N__', im.picked.length)"></b>
                                <span>{{ $t('im_set_colour') }}</span>
                                <template x-for="c in imLine.colours" :key="c.id">
                                    <button type="button" class="pc-cl" @click="colourPicked(c.id)">
                                        <i class="pc-sw pc-sw-12" :style="swatchStyle(c)"></i>
                                        <span x-text="c.label || @js($t('no_colour'))"></span>
                                    </button>
                                </template>
                                <span class="pc-sp"></span>
                                <button type="button" class="pc-lnk" @click="im.picked = []">{{ $t('im_unpick') }}</button>
                            </div>
                            <div class="pc-itw">
                                <table class="ui-lines pc-grid pc-num pc-it">
                                    <thead>
                                        <tr>
                                            <th scope="col" style="width: 30px"><span class="sr-only">{{ $t('im_picked', ['n' => '']) }}</span></th>
                                            <th scope="col" style="width: 44px">#</th>
                                            <th scope="col" x-text="imLine.kind === 'serial' ? @js($t('col_serial')) : @js($t('col_imei1'))"></th>
                                            <th scope="col" x-show="imLine.kind !== 'serial'">{{ $t('col_imei2') }}</th>
                                            <th scope="col">{{ $t('colour') }}</th>
                                            <th scope="col">{{ $t('col_state') }}</th>
                                            <th scope="col" style="width: 40px"><span class="sr-only">{{ $t('piece_remove') }}</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="(r, n) in imPage().rows" :key="r.p ? 'p' + r.p.no + r.p.state : 'l' + r.colourId + n">
                                            <tr :class="{ 'is-left': !r.p, 'is-chk': r.p && im.picked.includes(r.p) }">
                                                <td><input type="checkbox" x-show="r.p" :checked="r.p && im.picked.includes(r.p)" @change="togglePick(r.p)" :aria-label="r.p ? r.p.no : ''"></td>
                                                <td x-text="(imPage().page - 1) * 50 + n + 1"></td>
                                                <td class="pc-mono" x-text="r.p ? r.p.no : '—'"></td>
                                                <td class="pc-mono" x-show="imLine.kind !== 'serial'" x-text="r.p && r.p.no2 ? r.p.no2 : '—'"></td>
                                                <td>
                                                    <template x-if="r.p">
                                                        <select :value="r.p.colourId" @change="setPieceColour(imLine, r.p, $event.target.value)" aria-label="{{ $t('colour') }}" :aria-label="@js($t('colour')) + ' — ' + r.p.no">
                                                            <template x-for="c in imLine.colours" :key="c.id">
                                                                <option :value="c.id" :selected="sameId(c.id, r.p.colourId)" x-text="c.label || @js($t('no_colour'))"></option>
                                                            </template>
                                                        </select>
                                                    </template>
                                                    <template x-if="!r.p"><span x-text="(colour(imLine, r.colourId) || {}).label || @js($t('no_colour'))"></span></template>
                                                </td>
                                                <td>
                                                    <span class="pc-tag" :class="{ 'pc-t-g': r.state === 'ok', 'pc-t-r': r.state === 'bad', 'pc-t-a': r.state === 'wait' || r.state === 'left' }"
                                                          x-text="r.state === 'ok' ? @js($t('st_ok')) : (r.state === 'bad' ? r.p.msg : (r.state === 'wait' ? @js($t('st_wait')) : @js($t('st_left'))))"></span>
                                                </td>
                                                <td><button type="button" class="pc-del" x-show="r.p" @click="dropPiece(imLine, r.p)" :aria-label="@js($t('piece_remove')) + ' ' + (r.p ? r.p.no : '')">×</button></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                            <div class="pc-ifoot pc-num">
                                <button type="button" class="pc-btn" @click="imPrev()" :disabled="imPage().page <= 1" aria-label="{{ $t('im_prev') }}">‹</button>
                                <span x-text="@js($t('im_page', ['p' => '__P__', 'n' => '__N__'])).replace('__P__', imPage().page).replace('__N__', imPage().pages)"></span>
                                <button type="button" class="pc-btn" @click="im.page = im.page + 1" :disabled="imPage().page >= imPage().pages" aria-label="{{ $t('im_next') }}">›</button>
                                <span class="pc-sp"></span>
                                <span class="pc-muted">{{ $t('im_later') }}</span>
                                <button type="button" class="pc-btn is-pri" @click="im = null">{{ $t('im_ok') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        {{-- ═══ 2গ — রং ধরে ছবি ═══ --}}
        <template x-if="gal && galLine">
            <div class="pc-veil" @click.self="gal = null">
                <div class="pc-modal is-ph" role="dialog" aria-modal="true" aria-labelledby="pc-ph-title">
                    <div class="pc-mh">
                        <h2 id="pc-ph-title" x-text="@js(__('inventory::gallery.title', ['name' => '__N__'])).replace('__N__', galLine.name)"></h2>
                        <span class="pc-tag pc-t-b">{{ __('inventory::gallery.by_colour') }}</span>
                        <span class="pc-sp"></span>
                        <button type="button" class="pc-btn" @click="gal = null">{{ $t('close') }} <kbd class="pc-kbd">Esc</kbd></button>
                    </div>
                    <div class="pc-pbody">
                        <div>
                            <nav class="pc-ctabs" aria-label="{{ __('inventory::gallery.by_colour') }}">
                                <template x-for="c in galColours()" :key="c.id">
                                    <button type="button" :aria-pressed="sameId(gal.tab, c.id)" @click="galTab(c.id)">
                                        <i class="pc-sw" :style="swatchStyle(c)"></i>
                                        <span x-text="c.label || @js($t('no_colour'))"></span>
                                    </button>
                                </template>
                                <button type="button" :aria-pressed="sameId(gal.tab, galLine.modelId)" @click="galTab(galLine.modelId)">
                                    <i class="pc-sw" style="background: conic-gradient(var(--color-brand-600) 0 33%, var(--color-ink) 0 66%, var(--color-success) 0)"></i>
                                    {{ __('inventory::gallery.all_colours') }}
                                </button>
                            </nav>
                            <p class="pc-miss" role="alert" x-show="gal.err" x-text="gal.err"></p>
                            <div class="pc-pgrid" :aria-busy="gal.busy">
                                <template x-for="a in gal.photos" :key="a.id">
                                    <figure class="pc-ptile" :class="gal.main === a.id && 'is-lead'">
                                        <button type="button" @click="gal.big = a.url" aria-label="{{ __('inventory::gallery.main') }}"><img :src="a.url" alt="" loading="lazy"></button>
                                        <figcaption class="pc-num">
                                            <span x-text="a.kb + ' KB'"></span>
                                            <span class="pc-tag pc-t-g" x-show="gal.main === a.id">{{ __('inventory::gallery.main') }}</span>
                                            <span class="pc-sp"></span>
                                            <template x-if="canEdit && gal.main !== a.id"><button type="button" class="pc-lnk" @click="photoMain(a)">{{ __('inventory::gallery.make_main') }}</button></template>
                                            <template x-if="canEdit"><button type="button" class="pc-lnk" style="color: var(--color-danger)" @click="photoRemove(a)">{{ __('inventory::gallery.remove') }}</button></template>
                                        </figcaption>
                                    </figure>
                                </template>
                                <figure class="pc-ptile is-add" x-show="canEdit && gal.photos.length < gal.max" @dragover.prevent @drop.prevent="photoAdd($event)">
                                    <label>
                                        <x-ui.icon name="plus" :size="28" />
                                        <b>{{ __('inventory::gallery.add') }}</b>
                                        <small>{{ __('inventory::gallery.add_hint') }}</small>
                                        <input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" multiple class="sr-only" @change="photoAdd($event)">
                                    </label>
                                </figure>
                            </div>
                            <p class="pc-muted" x-show="!gal.busy && !gal.photos.length && !canEdit">{{ __('inventory::gallery.none') }}</p>
                        </div>
                        <aside class="pc-pside">
                            <h3 class="pc-ih">{{ $t('photo_where') }}</h3>
                            <ul class="pc-rules">
                                <li><span>{!! $t('photo_where_pos') !!}</span></li>
                                <li><span>{{ $t('photo_where_colour') }}</span></li>
                            </ul>
                            <h3 class="pc-ih">{{ $t('photo_rules') }}</h3>
                            <ul class="pc-rules pc-muted">
                                <li><span>{{ $t('photo_rule_kb') }}</span></li>
                                <li><span>{{ $t('photo_rule_max', ['max' => ProductGallery::MAX_PER_PRODUCT]) }}</span></li>
                                <li><span>{{ $t('photo_rule_light') }}</span></li>
                            </ul>
                        </aside>
                    </div>
                    <div class="pc-mf">
                        <span class="pc-muted" style="margin-inline-end: auto; font-size: 13px">{{ __('inventory::gallery.stays') }}</span>
                        <button type="button" class="pc-btn is-pri" @click="gal = null">{{ $t('im_ok') }}</button>
                    </div>
                </div>
                <button type="button" class="pc-big-photo" x-show="gal.big" @click="gal.big = null" aria-label="{{ $t('close') }}"><img :src="gal.big" alt=""></button>
            </div>
        </template>

        <x-ui.confirm-overview :draft="false" />
    </div>
</x-layouts.app>
