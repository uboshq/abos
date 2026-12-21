{{--
    ⭐ পিস বাছাই (Alt+I, s2) আর সারি সম্পাদনা (⋮, s2b) — [[counter.blade.php]] থেকে হুবহু সরানো, যাতে পর্দা ১০০০ লাইনের নিচে থাকে ([[NoScreenGrowsPastAThousandLinesTest]]);
      মূল পাতার সব চলক @include দিয়ে আসে।
--}}
        {{-- Alt+I · পিস বাছুন — এই পণ্যের এই গুদামের পিস, পুরনোটা আগে (FIFO); বিক্রিযোগ্য নয় এমন পিস ধূসর (মালিকের ok করা নমুনা, ১১ ডিসেম্বর ২০২৬) --}}
        <div x-show="pieceOpen" x-effect="panel($el, pieceOpen)" x-cloak class="pos-modal" @click.self="pieceOpen = false">
            <template x-if="pieceOpen">
            <div class="pos-dialog pos-pieces pos-sdlg" role="dialog" aria-modal="true" aria-labelledby="pos-piece-h">
                {{-- ⭐ নমুনা v2 s2 হুবহু (মালিক, ১৮ ডিসেম্বর ২০২৬): মাথায় বেগুনি স্ক্যান-চিহ্ন আর ডানে "বন্ধ · Esc" --}}
                <div class="pos-sdlg-h">
                    <svg viewBox="0 0 24 24" class="pos-sdlg-ic" aria-hidden="true"><path d="M4 7V4h3M17 4h3v3M20 17v3h-3M7 20H4v-3M7 8v8M10 8v8M13 8v8M16 8v8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <h2 id="pos-piece-h" x-text="@js(__('sales::counter.piece_title', ['product' => '__P__'])).replace('__P__', pieceLineNow ? pieceLineNow.name : '')"></h2>
                    <span class="pos-hint tabular-nums" x-text="pieceCountText"></span>
                    <button type="button" class="pos-cust-x" @click="pieceOpen = false">{{ __('sales::counter.cust_modal_close') }} · Esc</button>
                </div>
                <div class="pos-sdlg-b">
                <div class="pos-row3">
                    <label class="pos-f3"><span><span x-text="pieceNoLabel">IMEI-1</span> <span class="pos-req">*</span> — {{ __('sales::counter.piece_scan1') }}</span>
                        <span class="pos-in is-focus">
                            <input type="text" inputmode="text" autocomplete="off" spellcheck="false" x-ref="pieceScan" x-model="pieceScan"
                                   :placeholder="pieceImei1" @keydown.enter.prevent="pieceScan.trim() === '' ? donePieces() : scanPiece()" class="tabular-nums">
                            <em x-show="pieceLuhn !== ''" x-text="pieceLuhn"></em>
                        </span></label>
                    <div class="pos-f3" x-show="! pieceIsSerial"><span>IMEI-2 — {{ __('sales::counter.piece_imei2_auto') }}</span>
                        <span class="pos-in is-ok tabular-nums"><b x-text="pieceImei2 || '—'"></b><em>{{ __('sales::counter.piece_from_book') }}</em></span></div>
                    <div class="pos-f3"><span>{{ __('sales::counter.piece_06') }}</span>
                        {{-- নমুনা-v2: একটাই টিকের ঘর — টিক দিলে সবুজ --}}
                        <label class="pos-c06" :class="piece06 ? 'is-ok' : ''"><input type="checkbox" x-model="piece06">
                            <span>{{ __('sales::counter.piece_06_yes') }}</span> <em>{{ __('sales::counter.piece_06_opt') }}</em></label></div>
                </div>
                <p class="pos-note is-g" x-show="piecePicked" x-cloak><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 5 5 9-10" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span x-text="pieceFromText"></span></p>
                <p class="pos-alert" role="alert" x-show="pieceErr !== ''" x-text="pieceErr"></p>
                <p class="pos-hint" role="status" x-show="pieceLoading">{{ __('sales::counter.piece_loading') }}</p>
                <div class="pos-scroll pos-piece-list" tabindex="0" role="region" aria-labelledby="pos-piece-h" x-show="! pieceLoading">
                    <table class="ui-lines pos-ctable pos-ptable tabular-nums">
                        <thead>
                            <tr>
                                <th scope="col"><span class="sr-only">{{ __('sales::counter.piece_pick') }}</span></th>
                                <th scope="col" x-text="pieceNoLabel">IMEI-1</th>
                                <th scope="col" x-show="! pieceIsSerial">IMEI-2</th>
                                <th scope="col">{{ __('sales::counter.piece_colour') }}</th>
                                <th scope="col">{{ __('sales::counter.piece_came') }}</th>
                                <th scope="col" class="r">{{ __('sales::counter.piece_days') }}</th>
                                <th scope="col">{{ __('sales::counter.piece_state') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {{-- ⓘ সারিতে চাপলেই বাছা/ছাড়া (নমুনা) — চেকবক্স নেই; কী-বোর্ডে Space/Enter --}}
                            <template x-for="piece in pieceList" :key="piece.number">
                                <tr :class="pieceRowClass(piece)" @click="togglePiece(piece)" tabindex="0" role="button" :aria-pressed="isPicked(piece) ? 'true' : 'false'"
                                    @keydown.space.prevent="togglePiece(piece)" @keydown.enter.prevent.stop="togglePiece(piece)" data-pos-piece-row>
                                    <td>
                                        <b x-show="isPicked(piece)">{{ __('sales::counter.piece_picked') }}</b>
                                        <span class="pos-ctag is-type" x-show="piece.number === firstSellable && ! isPicked(piece)">{{ __('sales::counter.piece_first') }}</span>
                                    </td>
                                    <td x-text="piece.imei1 || piece.number"></td>
                                    <td x-show="! pieceIsSerial" x-text="piece.imei2 || '—'"></td>
                                    <td x-text="pieceColour(piece)"></td>
                                    <td x-text="piece.received || '—'"></td>
                                    <td class="r" x-text="pieceDays(piece)"></td>
                                    <td><span class="pos-stag" :class="pieceTagClass(piece)" x-text="piece.label"></span></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="pos-empty" x-show="pieceList.length === 0 && pieceErr === ''">{{ __('sales::counter.piece_none') }}</p>
                </div>
                <p class="pos-note is-a" x-show="pieceFifoText !== ''"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 21h20L12 3Zm0 6v5m0 3v.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span x-text="pieceFifoText"></span></p>
                </div>
                <div class="pos-sdlg-f">
                    <span class="pos-hint">{{ __('sales::counter.piece_foot_rule') }}</span>
                    <span class="pos-sp"></span>
                    <a class="pos-btn2" :href="pieceHistoryUrl" target="_blank" rel="noopener" @keydown.window.alt.h.prevent="openPieceHistory()">{{ __('sales::counter.piece_history') }} <kbd>Alt+H</kbd></a>
                    <button type="button" class="pos-btn2 is-pri" @click="donePieces()">{{ __('sales::counter.piece_done') }} <kbd>Enter</kbd></button>
                </div>
            </div>
            </template>
        </div>

        {{-- ⋮ → সম্পাদনা · ২খ (মালিকের ok করা নমুনা s2b, ১১ ডিসেম্বর ২০২৬): পিস ও IMEI · অন্য শাখার মজুদ · ওয়ারেন্টি · দাম বদল (অনুমোদন লাগে).
             ⓘ পিস বদল কার্টেই — বিল পাকা হলে "আগে → এখন" খাতায় ([[PosController]] piece_swaps); আগের পিস তখনো গুদামেই, কারণ নম্বর বেরোয় কেবল বিল পাকা হলে --}}
        <div x-show="editAt !== null" x-effect="panel($el, editAt !== null)" x-cloak class="pos-modal" @click.self="editAt = null"
             @keydown.enter="$event.target.tagName === 'BUTTON' ? null : saveEdit()">
            <template x-if="editAt !== null">
            <div class="pos-dialog pos-pieces pos-edit pos-sdlg" role="dialog" aria-modal="true" aria-labelledby="pos-edit-h">
                {{-- ⭐ নমুনা v2 s2b হুবহু (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
                <div class="pos-sdlg-h">
                    <svg viewBox="0 0 24 24" class="pos-sdlg-ic" aria-hidden="true"><path d="M4 7V4h3M17 4h3v3M20 17v3h-3M7 20H4v-3M7 8v8M10 8v8M13 8v8M16 8v8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <h2 id="pos-edit-h" x-text="editLine ? @js(__('sales::counter.edit_title', ['n' => '__N__', 'product' => '__P__'])).replace('__N__', editAt + 1).replace('__P__', editLine.name) : ''"></h2>
                    <button type="button" class="pos-cust-x" @click="editAt = null">{{ __('sales::counter.cust_modal_close') }} · Esc</button>
                </div>
                <div class="pos-sdlg-b">
                <div class="pos-tabs" role="tablist" aria-label="{{ __('sales::counter.edit_tabs') }}">
                    <button type="button" role="tab" id="pos-tab-piece" aria-controls="pos-tp-piece" x-show="editLine && editLine.serial" :aria-selected="isTab('piece') ? 'true' : 'false'" @click="showTab('piece')">{{ __('sales::counter.tab_piece') }}</button>
                    <button type="button" role="tab" id="pos-tab-elsewhere" aria-controls="pos-tp-elsewhere" :aria-selected="isTab('elsewhere') ? 'true' : 'false'" @click="showTab('elsewhere')">{{ __('sales::counter.tab_elsewhere') }}</button>
                    <button type="button" role="tab" id="pos-tab-warranty" aria-controls="pos-tp-warranty" x-show="editLine && editLine.serial" :aria-selected="isTab('warranty') ? 'true' : 'false'" @click="showTab('warranty')">{{ __('sales::counter.tab_warranty') }}</button>
                    <button type="button" role="tab" id="pos-tab-price" aria-controls="pos-tp-price" :aria-selected="isTab('price') ? 'true' : 'false'" @click="showTab('price')">{{ app(\App\Core\Engines\Approval\ApprovalEngine::class)->hasFlow('sales', \App\Modules\Sales\Services\MarginGuard::APPROVAL_ACTION, 'DeliveryChallan') ? __('sales::counter.tab_price') : __('sales::counter.tab_price_plain') }}</button>
                </div>

                {{-- পিস ও IMEI --}}
                <div id="pos-tp-piece" role="tabpanel" aria-labelledby="pos-tab-piece" x-show="isTab('piece')" class="pos-tp">
                    <div class="pos-row3">
                        <label class="pos-f3"><span><span x-text="pieceNoLabel">IMEI-1</span> <span class="pos-req">*</span> — {{ __('sales::counter.piece_scan1') }}</span>
                            <span class="pos-in is-focus">
                                <input type="text" inputmode="text" autocomplete="off" spellcheck="false" x-model="pieceScan" :placeholder="pieceImei1"
                                       @keydown.enter.prevent.stop="scanPiece()" class="tabular-nums">
                                <em x-show="pieceLuhn !== ''" x-text="pieceLuhn"></em>
                            </span></label>
                        <div class="pos-f3" x-show="! pieceIsSerial"><span>IMEI-2 — {{ __('sales::counter.piece_imei2_auto') }}</span>
                            <span class="pos-in is-ok tabular-nums"><b x-text="pieceImei2 || '—'"></b><em>{{ __('sales::counter.piece_from_book') }}</em></span></div>
                        <div class="pos-f3"><span>{{ __('sales::counter.piece_06') }}</span>
                            {{-- নমুনা-v2: একটাই টিকের ঘর — টিক দিলে সবুজ --}}
                            <label class="pos-c06" :class="piece06 ? 'is-ok' : ''"><input type="checkbox" x-model="piece06">
                                <span>{{ __('sales::counter.piece_06_yes') }}</span> <em>{{ __('sales::counter.piece_06_opt') }}</em></label></div>
                    </div>
                    <p class="pos-note is-b" x-show="swapNote !== ''"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h11l-3-3M17 17H6l3 3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span x-text="swapNote"></span></p>
                    <p class="pos-alert" role="alert" x-show="pieceErr !== ''" x-text="pieceErr"></p>
                    <p class="pos-hint" role="status" x-show="pieceLoading">{{ __('sales::counter.piece_loading') }}</p>
                    <div class="pos-scroll pos-piece-list" tabindex="0" role="region" aria-label="{{ __('sales::counter.tab_piece') }}" x-show="! pieceLoading">
                        <table class="ui-lines pos-ctable pos-ptable tabular-nums">
                            <thead>
                                <tr>
                                    <th scope="col"><span class="sr-only">{{ __('sales::counter.piece_pick') }}</span></th>
                                    <th scope="col" x-text="pieceNoLabel">IMEI-1</th>
                                    <th scope="col" x-show="! pieceIsSerial">IMEI-2</th>
                                    <th scope="col">{{ __('sales::counter.piece_colour') }}</th>
                                    <th scope="col">{{ __('sales::counter.piece_came') }}</th>
                                    <th scope="col" class="r">{{ __('sales::counter.piece_days') }}</th>
                                    <th scope="col">{{ __('sales::counter.piece_state') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="piece in pieceList" :key="'e' + piece.number">
                                    <tr :class="pieceRowClass(piece)" @click="togglePiece(piece)" tabindex="0" role="button" :aria-pressed="isPicked(piece) ? 'true' : 'false'"
                                        @keydown.space.prevent="togglePiece(piece)" @keydown.enter.prevent.stop="togglePiece(piece)">
                                        <td>
                                            <span class="pos-ctag" x-show="editBefore.includes(piece.number)">{{ __('sales::counter.piece_now') }}</span>
                                            <b x-show="isPicked(piece) && ! editBefore.includes(piece.number)">{{ __('sales::counter.piece_new_pick') }}</b>
                                            <span class="pos-ctag is-type" x-show="piece.number === firstSellable && ! isPicked(piece) && ! editBefore.includes(piece.number)">{{ __('sales::counter.piece_first') }}</span>
                                        </td>
                                        <td x-text="piece.imei1 || piece.number"></td>
                                        <td x-show="! pieceIsSerial" x-text="piece.imei2 || '—'"></td>
                                        <td x-text="pieceColour(piece)"></td>
                                        <td x-text="piece.received || '—'"></td>
                                        <td class="r" x-text="pieceDays(piece)"></td>
                                        <td><span class="pos-stag" :class="pieceTagClass(piece)" x-text="piece.label"></span></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <p class="pos-empty" x-show="pieceList.length === 0 && pieceErr === ''">{{ __('sales::counter.piece_none') }}</p>
                    </div>
                    <p class="pos-note is-a" x-show="pieceFifoText !== ''"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 21h20L12 3Zm0 6v5m0 3v.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span x-text="pieceFifoText"></span></p>
                </div>

                {{-- অন্য শাখার মজুদ — কেবল দেখা, এই কোম্পানির শাখাগুলো --}}
                <div id="pos-tp-elsewhere" role="tabpanel" aria-labelledby="pos-tab-elsewhere" x-show="isTab('elsewhere')" class="pos-tp">
                    <p class="pos-hint" role="status" x-show="elsewhereLoading">{{ __('sales::counter.piece_loading') }}</p>
                    <p class="pos-alert" role="alert" x-show="elsewhereErr !== ''" x-text="elsewhereErr"></p>
                    <table class="ui-lines pos-grid tabular-nums" x-show="! elsewhereLoading && elsewhere.length > 0">
                        <thead><tr>
                            <th scope="col">{{ __('sales::counter.col_branch') }}</th>
                            <th scope="col">{{ __('sales::counter.col_warehouse') }}</th>
                            <th scope="col" class="pos-r">{{ __('sales::counter.col_stock') }}</th>
                        </tr></thead>
                        <tbody>
                            <template x-for="row in elsewhere" :key="'w' + row.warehouse_id">
                                <tr :class="row.here ? 'is-cursor' : ''"><td x-text="row.branch"></td><td x-text="row.warehouse"></td><td class="pos-r" x-text="qty(row.qty)"></td></tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="pos-empty" x-show="! elsewhereLoading && elsewhere.length === 0 && elsewhereErr === ''">{{ __('sales::counter.elsewhere_none') }}</p>
                </div>

                {{-- ওয়ারেন্টি --}}
                <div id="pos-tp-warranty" role="tabpanel" aria-labelledby="pos-tab-warranty" x-show="isTab('warranty')" class="pos-tp">
                    <template x-if="editLine">
                        <label class="pos-field-row">{{ __('sales::counter.piece_warranty') }}
                            <input type="number" min="0" max="600" step="1" inputmode="numeric" autocomplete="off" x-model="editLine.warranty" class="tabular-nums">
                        </label>
                    </template>
                    <p class="pos-hint tabular-nums" x-show="editLine && warrantyEnd(editLine) !== ''"
                       x-text="editLine ? @js(__('sales::counter.piece_warranty_until', ['months' => '__M__', 'date' => '__D__'])).replace('__M__', editLine.warranty).replace('__D__', warrantyEnd(editLine)) : ''"></p>
                </div>

                {{-- দাম বদল · ছাড় — মালিকের সই লাগে (বিল পাকার সময় সার্ভার চায়, [[PosService]]) --}}
                <div id="pos-tp-price" role="tabpanel" aria-labelledby="pos-tab-price" x-show="isTab('price')" class="pos-tp">
                    <template x-if="editLine">
                        <div class="pos-piece-row">
                            <label class="pos-field-row">{{ __('sales::counter.col_price') }}
                                <input type="number" step="0.01" min="0" inputmode="decimal" autocomplete="off" x-model="editLine.rate" class="tabular-nums">
                            </label>
                            @if ($discountOn)
                                <label class="pos-field-row">{{ __('sales::counter.col_disc') }}
                                    <input id="pos-edit-disc" type="number" step="0.01" min="0" inputmode="decimal" autocomplete="off" x-model="editLine.discount" :max="lineBase(editLine)" class="tabular-nums">
                                </label>
                            @endif
                        </div>
                    </template>
                    {{-- ⛔ অনুমোদনের ছক না থাকলে (Managio-তে সব বন্ধ) এই কথা নয় — দাম বদলে বিল সাথে সাথে পোস্ট হয় (মালিক, ২১ ডিসেম্বর ২০২৬ রাত) --}}
                    @if (app(\App\Core\Engines\Approval\ApprovalEngine::class)->hasFlow('sales', \App\Modules\Sales\Services\MarginGuard::APPROVAL_ACTION, 'DeliveryChallan'))
                        <p class="pos-note is-a">{{ __('sales::counter.price_note') }}</p>
                    @endif
                </div>

                </div>
                <div class="pos-sdlg-f">
                    <span class="pos-hint">{{ __('sales::counter.edit_foot') }}</span>
                    <span class="pos-sp"></span>
                    <a class="pos-btn2" :href="pieceHistoryUrl" target="_blank" rel="noopener" x-show="editLine && editLine.serial">{{ __('sales::counter.piece_history') }} <kbd>Alt+H</kbd></a>
                    <button type="button" class="pos-btn2 is-red" @click="voidFromEdit()"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>{{ __('sales::counter.m_void_row') }} <kbd>Del</kbd></button>
                    <button type="button" class="pos-btn2 is-pri" @click="saveEdit()">{{ __('sales::counter.update') }} <kbd>Enter</kbd></button>
                </div>
            </div>
            </template>
        </div>
