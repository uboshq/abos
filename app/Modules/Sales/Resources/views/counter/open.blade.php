{{--
    ⭐ POS কাউন্টার খোলা — মালিকের ok করা নমুনার পর্দা ১ (৮ ডিসেম্বর ২০২৬; নমুনা-২ চিকন নেভি বার)।
    ⓘ বাঁয়ে 1 আপনি কে + 2 কোন কাউন্টার · মাঝে 3 নোট ধরে না-দেখে গোনা · ডানে 4 যিনি টাকা দিলেন তাঁর পিন আর "কাউন্টার খুলুন"।
    ⓘ নিয়ম সব [[CounterDesk::open()]]-এ; পর্দা কেবল জিজ্ঞেস করে। মোট গোনা হাতে-হাতে যোগ হয় ([[pos-open.js]]) — আশা করা অঙ্ক কখনো পাঠানো হয় না।
    ⓘ সংখ্যা সবসময় ইংরেজি অঙ্কে (মালিকের নিয়ম)।
--}}
@php
    use App\Core\Support\Money;

    $coins = [5, 2, 1];
    $notesShown = array_values(array_diff($notes, $coins));
    $free = $tills->where('state', 'free');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::counter.closed_pill') }}</x-slot:title>
    <x-page-css name="pos" />

    <form method="POST" action="{{ route('sales.pos.open.store', ['counter' => 1]) }}" data-pos-open novalidate>
        @csrf
        <h1 class="sr-only">{{ __('sales::counter.title') }}</h1>

        {{-- বাঁয়ে: 1 আপনি কে · 2 কোন কাউন্টার --}}
        <div class="pos-stack">
            <section class="pos-card" aria-labelledby="pos-who">
                <div class="pos-step"><span class="pos-n is-done" aria-hidden="true"><x-ui.icon name="check" :size="16" /></span><h2 id="pos-who">{{ __('sales::counter.step_who') }}</h2></div>
                <p class="pos-hint">{{ __('sales::counter.who_hint') }}</p>
                <dl class="pos-kv">
                    <dt>{{ __('sales::counter.name') }}</dt><dd>{{ $me->name }}</dd>
                    <dt>{{ __('sales::counter.right') }}</dt><dd>{{ __('sales::counter.right_yes') }}</dd>
                    <dt>{{ __('sales::counter.signed_in') }}</dt><dd class="tabular-nums">{{ $me->last_login_at?->format('d-m-Y H:i') ?? '—' }}</dd>
                </dl>
            </section>

            <section class="pos-card" aria-labelledby="pos-till">
                <div class="pos-step">
                    <span @class(['pos-n', 'is-done' => $chosen > 0]) aria-hidden="true">@if ($chosen > 0)<x-ui.icon name="check" :size="16" />@else 2 @endif</span>
                    <h2 id="pos-till">{{ __('sales::counter.step_till') }}</h2>
                </div>
                <p class="pos-hint">{{ __('sales::counter.till_hint') }}</p>
                @if ($tills->isEmpty())
                    <p class="pos-error" role="alert">{{ __('sales::counter.no_tills') }}</p>
                @else
                    <fieldset class="m-0 border-0 p-0">
                        <legend class="sr-only">{{ __('sales::counter.step_till') }}</legend>
                        <ul class="pos-tills">
                            @foreach ($tills as $t)
                                <li>
                                    <label class="pos-till" data-state="{{ $t->state }}">
                                        <input type="radio" name="cash_till_id" value="{{ $t->id }}" class="sr-only" data-pos-till
                                               @checked(old('cash_till_id', $chosen) == $t->id) @disabled($t->state !== 'free')>
                                        <x-ui.icon name="cash" :size="20" />
                                        <b>{{ $t->name }}</b>
                                        <span class="pos-st">{{ $t->note }}</span>
                                        <span class="pos-tag">{{ __('sales::counter.tag_'.$t->state) }}</span>
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                    </fieldset>
                    @error('cash_till_id')<p class="pos-error" role="alert">{{ $message }}</p>@enderror
                @endif
            </section>
        </div>

        {{-- মাঝে: 3 না-দেখে গোনা --}}
        <section class="pos-card" aria-labelledby="pos-count">
            <div class="pos-step"><span class="pos-n" aria-hidden="true">3</span><h2 id="pos-count">{{ __('sales::counter.step_count') }}</h2></div>
            <div class="pos-blind"><x-ui.icon name="eye_off" :size="20" class="shrink-0" /><span>{{ __('sales::counter.blind') }}</span></div>
            <table class="ui-lines pos-denom tabular-nums">
                <thead><tr><th scope="col">{{ __('sales::counter.col_note') }}</th><th scope="col">{{ __('sales::counter.col_count') }}</th><th scope="col">{{ __('sales::counter.col_amount') }}</th></tr></thead>
                <tbody>
                    @foreach ($notesShown as $note)
                        <tr>
                            <td>৳{{ number_format($note) }}</td>
                            <td><input type="text" inputmode="numeric" pattern="[0-9]*" name="notes[{{ $note }}]" value="{{ old('notes.'.$note) }}"
                                       data-pos-note="{{ $note }}" autocomplete="off" aria-label="{{ __('sales::counter.note_count', ['note' => number_format($note)]) }}"></td>
                            <td data-pos-line="{{ $note }}">৳0</td>
                        </tr>
                    @endforeach
                    {{-- ⓘ নমুনার মতো খুচরা এক ঘরে, টাকায় — ৳1-এর গোনা হিসেবে যায়, তাই মোট একই ([[CashCount::totalOf()]]) --}}
                    <tr>
                        <td>{{ __('sales::counter.coins') }}</td>
                        <td><input type="text" inputmode="numeric" pattern="[0-9]*" name="notes[1]" value="{{ old('notes.1') }}"
                                   data-pos-note="1" autocomplete="off" aria-label="{{ __('sales::counter.coins_label') }}"></td>
                        <td data-pos-line="1">৳0</td>
                    </tr>
                </tbody>
                <tfoot><tr><td>{{ __('sales::counter.counted') }}</td><td></td><td data-pos-counted aria-live="polite">৳0</td></tr></tfoot>
            </table>
            @error('notes')<p class="pos-error" role="alert">{{ $message }}</p>@enderror
        </section>

        {{-- ডানে: 4 যিনি দিলেন --}}
        <section class="pos-card pos-giver" aria-labelledby="pos-giver">
            <div class="pos-step"><span class="pos-n" aria-hidden="true">4</span><h2 id="pos-giver">{{ __('sales::counter.step_giver') }}</h2></div>
            <p class="pos-hint">{{ __('sales::counter.giver_hint') }}</p>

            <div class="pos-field">
                <label for="pos-handed-by">{{ __('sales::counter.giver') }}</label>
                <select id="pos-handed-by" name="handed_by" required data-pos-giver>
                    <option value="">{{ __('sales::counter.giver_pick') }}</option>
                    @foreach ($givers as $g)
                        <option value="{{ $g->id }}" @selected(old('handed_by') == $g->id)>{{ $g->name }}</option>
                    @endforeach
                    @if ($openAlone)
                        <option value="{{ $me->id }}" @selected(old('handed_by') == $me->id)>{{ __('sales::counter.giver_self') }}</option>
                    @endif
                </select>
                @if ($givers->isEmpty() && ! $openAlone)
                    <p class="pos-error" role="alert">{{ __('sales::counter.giver_none') }}</p>
                @endif
                @error('handed_by')<p class="pos-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <p class="pos-alt">{{ __('sales::counter.alt') }}</p>

            <div class="pos-field">
                <label for="pos-pin">{{ __('sales::counter.pin') }}</label>
                <input id="pos-pin" type="password" name="handed_pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" required
                       autocomplete="off" data-pin aria-describedby="@error('handed_pin') pos-pin-error @enderror">
                @error('handed_pin')<p id="pos-pin-error" class="pos-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="pos-sum tabular-nums">
                <span>{{ __('sales::counter.float') }}</span><b data-pos-float>৳0</b>
                <span>{{ __('sales::counter.difference_limit') }}</span><b>{{ __('sales::counter.difference_rule', ['limit' => '৳'.$differenceLimit]) }}</b>
                <span>{{ __('sales::counter.drawer_limit') }}</span><b>{{ __('sales::counter.drawer_rule', ['limit' => '৳'.$drawerLimit]) }}</b>
                <span>{{ __('sales::counter.rule') }}</span><b>{{ __('sales::counter.rule_own_drawer') }}</b>
            </div>

            <div class="pos-field">
                <label for="pos-narration">{{ __('sales::counter.narration') }}</label>
                <textarea id="pos-narration" name="narration" maxlength="500" rows="2">{{ old('narration') }}</textarea>
            </div>

            <div class="mt-auto">
                <button type="submit" class="pos-go" @disabled($free->isEmpty())>
                    <x-ui.icon name="lock" :size="24" /> {{ __('sales::counter.open') }} <kbd>Enter</kbd>
                </button>
                <p class="pos-foot">{{ __('sales::counter.foot') }}</p>
            </div>
        </section>
    </form>
</x-layouts.app>
