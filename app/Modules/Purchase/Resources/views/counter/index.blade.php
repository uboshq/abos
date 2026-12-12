{{--
    ⭐ রিটেইল ক্রয় কাউন্টার — মালিকের ok করা নমুনার পর্দা ২ (১২ ডিসেম্বর ২০২৬, "ওকে, শুরু করো কাজ";
    `মালিকের-ফাইল/রিটেইল-ম্যানেজমেন্ট-নমুনা-১২-ডিসেম্বর/নমুনা.html` #s2)।
    ⓘ বাঁয়ে সাপ্লায়ার · বড় স্ক্যান (তিন ধরন) · সারি আর IMEI-র ড্রয়ার; ডানে "নিশ্চিত করার আগে", মোট, নগদ/আংশিক/বাকি; নিচে চাবির সারি।
    ⛔ নিজের নিশ্চিত-করার কোড নেই: ফর্ম যায় `purchase.direct.store`-এ, আগে সারাংশ `purchase.direct.overview` ([[DirectPurchaseController::counter()]])।
--}}
@php
    use Illuminate\Support\Facades\Route;

    $t = fn (string $k, array $r = []) => __('purchase::counter.'.$k, $r);
    $done = session('counter_done');
    // ⓘ খসড়া কেবল এই কম্পিউটারে — চাবিতে কোম্পানি · শাখা · মানুষ, তাই অন্য শাখা বা অন্য মানুষের হাতে যায় না (এক পক্ষ, শাখাভেদে আলাদা)
    $draftKey = 'abos.pcounter.'.\App\Core\Support\CompanyContext::id().'.'.(\App\Core\Support\CompanyContext::branchId() ?? 0).'.'.auth()->id();
    $tabs = [
        ['pos.purchase', 'tab_counter'], ['purchase.bill.index', 'tab_list'], ['purchase.order.index', 'tab_order'], ['purchase.return.index', 'tab_return'],
    ];
    $newProduct = Route::has('inventory.product.create') ? route('inventory.product.create') : null;
    $fromPo = Route::has('purchase.order.index') ? route('purchase.order.index') : null;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $t('tab_counter') }}</x-slot:title>
    <x-page-css name="purchase-counter" />

    <div data-pcounter
         x-data="purchaseCounter({
             catalogue: @js($products),
             extras: @js($extras),
             needsSignature: @js($priceNeedsSignature),
             draftKey: @js($draftKey),
             defaults: { supplierId: @js((string) old('supplier_id', '')), warehouseId: @js((string) ($warehouse?->id ?? '')), done: @js($done !== null) },
             urls: { piece: @js(route('pos.purchase.piece')), csrf: @js(csrf_token()) },
             texts: {
                 notFound: @js($t('not_found')), pickPhoneFirst: @js($t('pick_phone_first')), dupInPaper: @js($t('dup_in_paper')),
                 imeiBad: @js($t('imei_bad')), checkFailed: @js($t('check_failed')), notNeeded: @js($t('not_needed')),
                 piecesLeft: @js($t('pieces_left')), piecesDone: @js($t('pieces_done')), clearConfirm: @js($t('clear_confirm')),
                 chkSupplier: @js($t('chk_supplier')), chkPrices: @js($t('chk_prices')), chkPieces: @js($t('chk_pieces')),
                 chkMoney: @js($t('chk_money')), chkPrice: @js($t('chk_price')), chkPriceSign: @js($t('chk_price_sign')),
             },
         })"
         @keydown.window.f2.prevent="$refs.scan.focus()"
         @keydown.window.f4.prevent="setMode('piece')"
         @keydown.window.f9.prevent="save()"
         @keydown.window.f12.prevent="go()"
         @keydown.window.escape="clearAll()">

        <div class="pc-ph">
            <h1>{{ $t('title') }}</h1>
            <nav class="pc-seg" aria-label="{{ $t('title') }}">
                @foreach ($tabs as [$route, $label])
                    @if (Route::has($route))
                        <a href="{{ route($route) }}" @if ($route === 'pos.purchase') aria-current="page" @endif>{{ $t($label) }}</a>
                    @endif
                @endforeach
            </nav>
            <span class="pc-sp"></span>
            <span class="pc-tag pc-t-a" role="status" x-text="savedAt ? @js($t('draft_saved', ['time' => '__T__'])).replace('__T__', savedAt) : @js($t('draft_here'))">{{ $t('draft_here') }}</span>
            @if ($fromPo)
                <a class="pc-btn" href="{{ $fromPo }}">{{ $t('from_po') }}</a>
            @endif
        </div>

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

            <div class="pc-lcol">
                <section class="pc-card pc-suphead">
                    <div>
                        <label for="pc-supplier">{{ $t('supplier') }}</label>
                        <select id="pc-supplier" name="supplier_id" x-model="supplierId" required>
                            <option value="">{{ $t('pick_supplier') }}</option>
                            @foreach ($suppliers as $s)
                                <option value="{{ $s->id }}">{{ $s->name() }} · {{ $s->code }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="pc-bill">{{ $t('supplier_bill') }}</label>
                        <input id="pc-bill" name="supplier_bill_no" x-model="supplierBillNo" maxlength="64" autocomplete="off" class="pc-num">
                        <div class="pc-s">{{ \App\Core\Support\DateFormat::format(now()) }}</div>
                    </div>
                    <div>
                        <label for="pc-wh">{{ $t('warehouse') }}</label>
                        <select id="pc-wh" name="warehouse_id" x-model="warehouseId">
                            @foreach ($warehouses as $w)
                                <option value="{{ $w->id }}">{{ $w->name() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label>{{ $t('unloading') }}</label>
                        <div class="pc-s" style="font-weight: 700; color: var(--color-ink); font-size: 15px">{{ $t('unload_supplier') }}</div>
                    </div>
                </section>

                <div>
                    <label class="pc-scanbar">
                        <x-ui.icon name="search" :size="26" />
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
                    <p class="pc-miss" role="alert" x-show="miss" x-text="miss" style="margin-top: 6px"></p>
                    <ul class="pc-picks pc-card" x-show="picks.length" style="margin-top: 6px">
                        <template x-for="p in picks" :key="p.id">
                            <li><button type="button" @click="add(p)"><b x-text="p.name"></b><span class="pc-muted pc-num" x-text="p.code"></span></button></li>
                        </template>
                    </ul>
                </div>

                <section class="pc-card pc-lines">
                    <table class="pc-grid pc-num">
                        <thead>
                            <tr>
                                <th scope="col" style="width: 28px">#</th>
                                <th scope="col">{{ $t('col_product') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_qty') }}</th>
                                <th scope="col">{{ $t('col_pieces') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_rate') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_sales') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_mrp') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_margin') }}</th>
                                <th scope="col" class="pc-r">{{ $t('col_total') }}</th>
                                <th scope="col"><span class="sr-only">{{ $t('remove') }}</span></th>
                            </tr>
                        </thead>
                        <template x-for="(l, i) in lines" :key="l.key">
                            <tbody>
                                <tr :class="sel === l.key && 'is-sel'" @click="sel = l.key">
                                    <td x-text="i + 1"></td>
                                    <td>
                                        <div class="pc-pn">
                                            <span class="pc-pimg" aria-hidden="true" x-text="(l.name || '?').slice(0, 2).toUpperCase()"></span>
                                            <span>
                                                <b><span x-text="l.name"></span>
                                                    <span class="pc-tag pc-t-a" x-show="priceChanged(l)" x-text="needsSignature ? @js($t('price_change_sign')) : @js($t('price_change'))"></span></b>
                                                <small><span x-text="l.barcode || l.code"></span>
                                                    <span x-show="priceChanged(l)" x-text="' · ' + @js($t('old_sales', ['amount' => '__A__'])).replace('__A__', money(Math.round(Number(l.oldSales) * 100)))"></span></small>
                                            </span>
                                        </div>
                                        <input type="hidden" :name="`lines[${i}][product_id]`" :value="l.id">
                                        <input type="hidden" :name="`lines[${i}][unit_id]`" :value="l.unitId" :disabled="!l.unitId">
                                        <template x-if="l.track">
                                            <input type="hidden" :name="`lines[${i}][serial_kind]`" :value="l.kind">
                                        </template>
                                        <template x-for="(p, j) in goodPieces(l)" :key="p.no">
                                            <input type="hidden" :name="`lines[${i}][serials][${j}][no]`" :value="p.no">
                                        </template>
                                    </td>
                                    <td class="pc-r">
                                        <span class="pc-step">
                                            <button type="button" @click.stop="bump(l, -1)" aria-label="{{ $t('less') }}">−</button>
                                            <input type="text" inputmode="numeric" :name="`lines[${i}][qty]`" x-model="l.qty" aria-label="{{ $t('col_qty') }}">
                                            <button type="button" @click.stop="bump(l, 1)" aria-label="{{ $t('more') }}">+</button>
                                        </span>
                                    </td>
                                    <td>
                                        <button type="button" class="pc-ser" :class="pieceTone(l)" x-show="l.track" @click.stop="sel = l.key; setMode('piece')" x-text="pieceTag(l)"></button>
                                        <span class="pc-muted" x-show="!l.track" x-text="pieceTag(l)"></span>
                                    </td>
                                    <td class="pc-r"><input class="pc-inp" inputmode="decimal" :name="`lines[${i}][rate]`" x-model="l.rate" aria-label="{{ $t('col_rate') }}"></td>
                                    <td class="pc-r"><input class="pc-inp" :class="priceChanged(l) && 'is-warn'" inputmode="decimal" :name="`lines[${i}][sales_price]`" x-model="l.sales" aria-label="{{ $t('col_sales') }}"></td>
                                    <td class="pc-r"><input class="pc-inp" inputmode="decimal" :name="`lines[${i}][mrp]`" x-model="l.mrp" aria-label="{{ $t('col_mrp') }}"></td>
                                    <td class="pc-r"><span class="pc-mg" :class="margin(l) === null ? '' : (margin(l) >= 0 ? 'is-up' : 'is-down')" x-text="margin(l) === null ? '—' : margin(l) + '%'"></span></td>
                                    <td class="pc-r"><b x-text="money(lineTotal(l))"></b></td>
                                    <td><button type="button" class="pc-del" @click.stop="remove(l)" aria-label="{{ $t('remove') }}"><x-ui.icon name="trash" :size="16" /></button></td>
                                </tr>
                                <tr x-show="l.track && sel === l.key">
                                    <td colspan="10" style="padding: 0">
                                        <div class="pc-drawer">
                                            <h2>
                                                <span x-text="@js($t('drawer', ['name' => '__N__'])).replace('__N__', l.name)"></span>
                                                <span class="pc-modes" role="group">
                                                    <button type="button" :aria-pressed="l.kind === 'imei'" @click="l.kind = 'imei'">{{ $t('kind_imei') }}</button>
                                                    <button type="button" :aria-pressed="l.kind === 'serial'" @click="l.kind = 'serial'">{{ $t('kind_serial') }}</button>
                                                </span>
                                                <span class="pc-muted" style="font-weight: 500">· {{ $t('drawer_hint') }}</span>
                                            </h2>
                                            <ul class="pc-chips pc-num">
                                                <template x-for="(p, j) in l.pieces" :key="p.no + j">
                                                    <li class="pc-chip" :class="{ 'is-ok': p.state === 'ok', 'is-bad': p.state === 'bad' }" :title="p.msg">
                                                        <span x-text="p.state === 'ok' ? '✓' : (p.state === 'bad' ? '✗' : '…')" aria-hidden="true"></span>
                                                        <span x-text="p.no"></span>
                                                        <span x-show="p.msg" x-text="'· ' + p.msg"></span>
                                                        <button type="button" @click="dropPiece(l, j)" aria-label="{{ $t('piece_remove') }}">×</button>
                                                    </li>
                                                </template>
                                                <li class="pc-chip is-empty" x-show="goodPieces(l).length < Number(l.qty)"
                                                    x-text="pieceTag(l)"></li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </template>
                    </table>
                    <p class="pc-muted" x-show="!lines.length" style="padding: 24px; text-align: center; margin: 0">{{ $t('empty') }}</p>
                </section>
            </div>

            <div class="pc-rcol">
                <section class="pc-card pc-ready" aria-live="polite">
                    <h2>{{ $t('ready') }}</h2>
                    <ul>
                        <template x-for="c in checks" :key="c.text">
                            <li>
                                <span :class="c.ok === true ? 'is-ok' : (c.ok === false ? 'is-no' : 'is-warn')" aria-hidden="true"
                                      x-text="c.ok === true ? '✓' : (c.ok === false ? '✗' : '!')"></span>
                                <span x-text="c.text"></span>
                            </li>
                        </template>
                    </ul>
                </section>

                <section class="pc-card pc-money">
                    <div class="pc-sum pc-num">
                        <div><span class="pc-sm" x-text="@js($t('count', ['lines' => '__L__', 'pieces' => '__P__'])).replace('__L__', lines.length).replace('__P__', pieces)"></span></div>
                        <div><span>{{ $t('goods') }}</span><b x-text="money(goods)"></b></div>
                        <div><label for="pc-disc">{{ $t('discount') }}</label><input id="pc-disc" name="bill_discount" inputmode="decimal" x-model="discount"></div>
                        <div><label for="pc-fare">{{ $t('transport') }} <span class="pc-tag pc-t-b">{{ $t('transport_tag') }}</span></label>
                            <input id="pc-fare" name="transport_cost" inputmode="decimal" x-model="transport"></div>
                        <div x-show="Number(transport) > 0"><label for="pc-carrier">{{ $t('carrier') }}</label>
                            <input id="pc-carrier" name="carrier_name" maxlength="120" :required="Number(transport) > 0"></div>
                    </div>
                    <div class="pc-big pc-num"><span>{{ $t('payable') }}</span><b x-text="money(payable)"></b></div>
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
                    <div class="pc-sum pc-num"><div><span class="pc-sm">{{ $t('owed') }}</span><b x-text="money(owed)"></b></div></div>
                    <button type="submit" class="pc-go" x-ref="go" data-overview-trigger :disabled="!ready || busy">
                        <span>{{ $t('go') }}</span><kbd>F12</kbd>
                    </button>
                </section>
            </div>
        </form>

        <div class="pc-keys">
            <button type="button" class="pc-kb" @click="$refs.scan.focus()"><span>{{ $t('k_scan') }}</span><kbd>F2</kbd></button>
            @if ($newProduct)
                <a class="pc-kb" href="{{ $newProduct }}" target="_blank" rel="noopener" @keydown.window.f3.prevent="window.open(@js($newProduct), '_blank', 'noopener')"><span>{{ $t('k_new') }}</span><kbd>F3</kbd></a>
            @endif
            <button type="button" class="pc-kb" @click="setMode('piece')"><span>{{ $t('k_piece') }}</span><kbd>F4</kbd></button>
            @if ($fromPo)
                <a class="pc-kb" href="{{ $fromPo }}"><span>{{ $t('k_po') }}</span><kbd>F7</kbd></a>
            @endif
            <button type="button" class="pc-kb" @click="save()"><span>{{ $t('k_draft') }}</span><kbd>F9</kbd></button>
            <span class="pc-sp"></span>
            <button type="button" class="pc-kb is-esc" @click="clearAll()"><span>{{ $t('k_cancel') }}</span><kbd>Esc</kbd></button>
            <button type="button" class="pc-kb is-ok" @click="go()" :disabled="!ready || busy"><span>{{ $t('k_go') }}</span><kbd>F12</kbd></button>
        </div>

        <x-ui.confirm-overview :draft="false" />
    </div>
</x-layouts.app>
