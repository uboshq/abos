{{--
    ⭐ POS কাউন্টার বন্ধ — নমুনার চাবি Ctrl+H (মালিকের ok করা নমুনা, ৮ ডিসেম্বর ২০২৬)। পর্দা ১-এর একই গোনার ছক ([[pos-open.js]])।
    ⓘ ড্রয়ারে কত থাকার কথা দেখানো হয় না (blind count); জমা দিলে [[CounterDesk::close()]] মেলায়, Z বসায়, তারপর শিফটের পাতায় পার্থক্য।
    ⓘ সংখ্যা সবসময় ইংরেজি অঙ্কে।
--}}
@php
    $coins = [5, 2, 1];
    $notesShown = array_values(array_diff($notes, $coins));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::counter.close_title', ['till' => $shift->till?->name() ?? '—']) }}</x-slot:title>
    <x-page-css name="pos" />

    <form method="POST" action="{{ route('sales.pos.close.store', ['shift' => $shift->id, 'counter' => 1]) }}" data-pos-open data-pos-close novalidate>
        @csrf
        <h1 class="sr-only">{{ __('sales::counter.close_title', ['till' => $shift->till?->name() ?? '—']) }}</h1>

        <section class="pos-card" aria-labelledby="pos-shift">
            <div class="pos-step"><span class="pos-n is-done" aria-hidden="true"><x-ui.icon name="check" :size="16" /></span><h2 id="pos-shift">{{ __('sales::counter.close_shift') }}</h2></div>
            <dl class="pos-kv">
                <dt>{{ __('sales::counter.name') }}</dt><dd>{{ $shift->user?->name }}</dd>
                <dt>{{ __('sales::counter.close_till') }}</dt><dd>{{ $shift->till?->name() }}</dd>
                <dt>{{ __('sales::counter.close_since') }}</dt><dd class="tabular-nums">{{ $shift->opened_at?->format('d-m-Y H:i') ?? '—' }}</dd>
            </dl>
            <p class="pos-hint mt-4">{{ __('sales::counter.close_hint') }}</p>
            <a class="pos-back" href="{{ route('sales.pos.index', ['counter' => 1]) }}">← {{ __('sales::counter.close_back') }}</a>
        </section>

        <section class="pos-card" aria-labelledby="pos-count">
            <div class="pos-step"><span class="pos-n" aria-hidden="true">2</span><h2 id="pos-count">{{ __('sales::counter.close_count') }}</h2></div>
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
            @error('shift')<p class="pos-error" role="alert">{{ $message }}</p>@enderror
        </section>

        <section class="pos-card pos-giver" aria-labelledby="pos-z">
            <div class="pos-step"><span class="pos-n" aria-hidden="true">3</span><h2 id="pos-z">{{ __('sales::counter.close_z') }}</h2></div>
            <p class="pos-hint">{{ __('sales::counter.close_z_hint') }}</p>
            <div class="pos-sum tabular-nums"><span>{{ __('sales::counter.counted') }}</span><b data-pos-float>৳0</b></div>
            <div class="pos-field">
                <label for="pos-narration">{{ __('sales::counter.narration') }}</label>
                <textarea id="pos-narration" name="narration" maxlength="500" rows="2">{{ old('narration') }}</textarea>
            </div>
            <div class="mt-auto">
                <button type="submit" class="pos-go"><x-ui.icon name="lock" :size="24" /> {{ __('sales::counter.close_go') }} <kbd>Enter</kbd></button>
                <p class="pos-foot">{{ __('sales::counter.foot') }}</p>
            </div>
        </section>
    </form>
</x-layouts.app>
