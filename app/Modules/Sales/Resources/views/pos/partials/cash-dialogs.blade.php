{{-- ⭐ টাকা তোলা (Alt+T) আর ব্যাংকে জমা (Alt+B) — কাউন্টারের পাতা থেকে আলাদা (১০০০ লাইনের সীমা; আচরণ একই, সব চলক পাতার) --}}
    @php($depBack = old('_dialog') === 'deposit')
    @php($pickBack = old('_dialog') === 'pickup')
    {{-- Alt+T · টাকা তোলা — সাক্ষীর পিনে, সেফ/মূল ক্যাশে ([[ShiftMovements::pickup()]]); ⓘ Ctrl+T ব্রাউজার নিজে রাখে (নতুন ট্যাব), তাই Alt+T --}}
    {{-- ⓘ ভুল পিনে পর্দা আবার খোলে, লেখা থাকে, ভুলটা ভেতরে — ব্যাংকে জমার একই নিয়ম (POS gate round 2, web-design-guidelines) --}}
    <div x-show="picking" x-effect="panel($el, picking)" x-cloak class="pos-modal" @click.self="picking = false" @if ($pickBack) x-init="openPickup()" @endif>
        <form method="POST" action="{{ route('sales.pos.pickup', ['shift' => $shift->id, ...$stay]) }}" class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-pick-h">
            @csrf
            <input type="hidden" name="_dialog" value="pickup">
            <h2 id="pos-pick-h">{{ __('sales::counter.pickup_title') }}</h2>
            @if ($pickBack && $errors->any())
                <p class="pos-alert" role="alert">{{ $errors->first() }}</p>
            @endif
            <p class="pos-hint">{{ __('sales::counter.pickup_hint') }}</p>
            <label class="pos-field-row">{{ __('sales::counter.pickup_amount') }}
                <input type="number" name="amount" step="0.01" min="0.01" inputmode="decimal" autocomplete="off" required x-ref="pickAmount" value="{{ $pickBack ? old('amount') : '' }}">
            </label>
            <label class="pos-field-row">{{ __('sales::counter.pickup_to') }}
                <select name="to_account_id" required>
                    @foreach ($pickupTo as $account)
                        <option value="{{ $account->id }}" @selected($pickBack && old('to_account_id') == $account->id)>{{ $account->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="pos-field-row">{{ __('sales::counter.pickup_witness') }}
                <select name="witnessed_by" required>
                    <option value="">{{ __('sales::counter.giver_pick') }}</option>
                    @foreach ($witnesses as $w)
                        <option value="{{ $w->id }}" @selected($pickBack && old('witnessed_by') == $w->id)>{{ $w->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="pos-field-row">{{ __('sales::counter.pickup_pin') }}
                <input type="password" name="witness_pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" required autocomplete="off">
            </label>
            <label class="pos-field-row">{{ __('sales::counter.pickup_envelope') }}
                <input type="text" name="reference" maxlength="60" autocomplete="off" spellcheck="false" value="{{ $pickBack ? old('reference') : '' }}">
            </label>
            <div class="pos-row">
                <button type="submit" class="pos-kb is-pay">{{ __('sales::counter.pickup_go') }}</button>
                <button type="button" class="pos-kb" @click="picking = false">{{ __('core.action.cancel') }}<kbd>Esc</kbd></button>
            </div>
        </form>
    </div>

    {{-- Alt+B · ব্যাংকে জমা — টাকা তোলার একই ধাঁচ (মালিকের ok ১০ ডিসেম্বর ২০২৬): সাক্ষীর পিন, স্লিপ নম্বর বাধ্যতামূলক, ড্রয়ারের অঙ্কের বেশি নয় ([[ShiftMovements::bankDeposit()]]);
         ⓘ ব্যাংক খাত কেবল এই শিফটের শাখার ([[PosController]] bankTo) --}}
    {{-- ⓘ ভুল পিন/স্লিপে পর্দা নিজেই আবার খোলে, লেখা ঘর ভরা থাকে, ভুলটা ঘরের পাশে (web-design-guidelines: errors inline) — `_dialog` দিয়ে টাকা তোলার পুরোনো মান আলাদা --}}
    <div x-show="depositing" x-effect="panel($el, depositing)" x-cloak class="pos-modal" @click.self="depositing = false" @if ($depBack) x-init="openDeposit()" @endif>
        <form method="POST" action="{{ route('sales.pos.bank_deposit', ['shift' => $shift->id, ...$stay]) }}" class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-dep-h">
            @csrf
            <input type="hidden" name="_dialog" value="deposit">
            <h2 id="pos-dep-h">{{ __('sales::counter.deposit_title') }}</h2>
            @if ($depBack && $errors->any())
                <p class="pos-alert" role="alert">{{ $errors->first() }}</p>
            @endif
            <p class="pos-hint">{{ __('sales::counter.deposit_hint') }}</p>
            @if ($bankTo->isEmpty())
                <p class="pos-alert" role="status">{{ __('sales::counter.deposit_no_bank') }}</p>
            @endif
            <label class="pos-field-row">{{ __('sales::counter.pickup_amount') }}
                <input type="number" name="amount" step="0.01" min="0.01" inputmode="decimal" autocomplete="off" required x-ref="depAmount" value="{{ $depBack ? old('amount') : '' }}">
            </label>
            <label class="pos-field-row">{{ __('sales::counter.deposit_to') }}
                <select name="to_account_id" required>
                    @foreach ($bankTo as $account)
                        <option value="{{ $account->id }}" @selected($depBack && old('to_account_id') == $account->id)>{{ $account->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="pos-field-row">{{ __('sales::counter.deposit_slip') }}
                <input type="text" name="reference" maxlength="60" required autocomplete="off" spellcheck="false" value="{{ $depBack ? old('reference') : '' }}">
            </label>
            <label class="pos-field-row">{{ __('sales::counter.pickup_witness') }}
                <select name="witnessed_by" required>
                    <option value="">{{ __('sales::counter.giver_pick') }}</option>
                    @foreach ($witnesses as $w)
                        <option value="{{ $w->id }}" @selected($depBack && old('witnessed_by') == $w->id)>{{ $w->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="pos-field-row">{{ __('sales::counter.pickup_pin') }}
                <input type="password" name="witness_pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" required autocomplete="off">
            </label>
            <div class="pos-row">
                <button type="submit" class="pos-kb is-pay" @disabled($bankTo->isEmpty())>{{ __('sales::counter.deposit_go') }}</button>
                <button type="button" class="pos-kb" @click="depositing = false">{{ __('core.action.cancel') }}<kbd>Esc</kbd></button>
            </div>
        </form>
    </div>
