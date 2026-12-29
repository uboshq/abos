@props([
    'name',
    // ⓘ ঘরের id — না দিলে নামই; একই নামের দুটো ঘর এক পাতায় থাকলে আলাদা দিন (ওয়েব-মান ধাপ ২, ২০ অক্টোবর ২০২৬)
    'id' => null,
    'label',
    'value' => null,
    'type' => 'text',
    'hint' => null,
    'required' => false,
    'numeric' => false,
    'readonly' => false,

    /*
     * ভুলের বার্তা কোন নামে খুঁজবে — না দিলে ঘরের নামেই।
     *
     * ── কেন এটা লাগল ────────────────────────────────────────────────
     * নিজস্ব ঘরের ইনপুটের নাম হয় custom[route_no], কারণ অ্যারে হিসেবে
     * যেতে হয়। কিন্তু ভ্যালিডেশন ভুল লেখে custom.route_no নামে। ফলে
     * $errors->has('custom[route_no]') কখনো সত্যি হত না, আর ভুলের
     * বার্তাটা কোনোদিন দেখা যেত না — ব্যবহারকারী শুধু দেখতেন ফর্মটা
     * ফিরে এসেছে, কেন তা নয়।
     */
    'errorKey' => null,

    /*
     * ⭐ type="money" — দেখানোর ঘর আর পাঠানোর ঘর আলাদা (fe, ২৪ অক্টোবর ২০২৬; [[registerMoneyDisplay]])।
     *   model       — পর্দার কোন ঘরে কাঁচা অঙ্ক থাকে (`amount`, `charge`, `gross` …)
     *   emptyShows  — ফাঁকা থাকলে কী দেখাবে (ব্যাংক চার্জে "0.00"); না দিলে ফাঁকাই
     * ⓘ দেখানোর ঘরের name নেই — পাঠানো হয় কেবল hidden ঘর, কাঁচা অঙ্কে; তাই কমা কোনো পথেই যায় না।
     */
    'model' => null,
    'emptyShows' => null,
    /*
     * ⭐ `cell` — সারির ছকের এক ঘর (x-for-এর ভেতরে; বিউটির প্যাকেজ-সারি, CO ২০ ডিসেম্বর ২০২৬): লেবেলটা থাকে কিন্তু
     *   চোখে নয় (sr-only — কলামের মাথাই চোখের লেবেল), আর ঘরের id Alpine-এ বাঁধা থাকলে (`x-bind:id`) লেবেলের `for`-ও
     *   একই প্রকাশে বাঁধা — প্রতিটা সারির লেবেল নিজের ঘর ধরে। না দিলে আগের মতোই।
     */
    'cell' => false,
])

{{--
    ফর্মের একটা ঘর — লেবেল, ইনপুট, সাহায্যের লাইন ও ভুলের বার্তা একসাথে।

    প্রথমে এটা Customer মডিউলের ভেতরে লেখা হয়েছিল, ইচ্ছাকৃতভাবে: এক
    ব্যবহারকারী দেখে শেয়ার্ড কম্পোনেন্ট বানালে পরেরজনের দরকারে সেটায় শর্ত
    জুড়তে হয় (সেকশন ১৯.৮)। Accounts মডিউল হুবহু একই জিনিস চেয়েছে —
    একটাও পার্থক্য ছাড়া — তাই এখন এটা core-এ।

    দ্বিতীয় ব্যবহারকারীই যথেষ্ট প্রমাণ। তৃতীয়টার জন্য অপেক্ষা করলে
    ততক্ষণে দুইটা কপি আলাদা হয়ে যেত, আর তখন একত্র করাটা মার্জ হয়ে
    দাঁড়াত, সরানো নয়।
--}}
@php
    // ⓘ এক পাতায় একই নামের দুই ঘর হলে দ্বিতীয়টার id আলাদা — নাহলে লেবেল প্রথমটাকেই ধরত ([[FieldId]])
    $fid = $id ?? \App\Core\Support\FieldId::of((string) $name);
    $key = $errorKey ?? $name;
    $hasError = $errors->has($key);
    /*
     * ⭐ ভুল হয়ে ফর্ম ফিরলে ফাঁকা ঘরে যা লেখা ছিল তা ফেরে — প্রায় ৬০০ জায়গায় `old()` লেখা ছিল না, মানুষ আবার সব লিখতেন
     * (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭; ২৯ ডিসেম্বর ২০২৬)।
     * ⛔ মান দেওয়া ঘরে নয়: এক পাতায় সারি-প্রতি একটা ফর্ম থাকলে সব সারিতে একজনের লেখা বসে যেত। আর পাসওয়ার্ড কখনো নয়।
     */
    if ($value === null && ! $readonly && $type !== 'password' && $errors->any()) {
        $typed = old(str_replace(['[', ']'], ['.', ''], (string) $name));
        $value = is_scalar($typed) ? (string) $typed : null;
    }
    // ⓘ সংখ্যার ঘরে ডাটাবেসের 4 দশমিক নয় — 200000.0000 → 200000, 15.5000 → 15.5; পাঠানো মান একই (অডিট, ২৫ নভেম্বর ২০২৬)
    if (($numeric || $type === 'number') && is_scalar($value) && preg_match('/^-?\d+\.(?:\d*0)$/', (string) $value) === 1) {
        $value = rtrim(rtrim((string) $value, '0'), '.');
    }
    $describedBy = collect([
        $hint ? "{$fid}-hint" : null,
        $hasError ? "{$fid}-error" : null,
    ])->filter()->implode(' ');
    // ⓘ সারির ঘরে id Alpine-এ বাঁধা (`x-bind:id`) — লেবেলের for তাকে ধরতে পারে না, তাই ঘরের নিজের aria-label (কম্পোনেন্টে Alpine নেই, [[AlpineHandlersHaveAScopeTest]])
    if ($cell && $attributes->has('x-bind:id') && ! $attributes->has('aria-label')) {
        $attributes = $attributes->merge(['aria-label' => (string) $label]);
    }
@endphp

<div>
    <label for="{{ $fid }}" @class(['sr-only' => $cell, 'mb-1 block text-sm font-medium' => ! $cell])>
        {{ $label }}
        @if ($required)
            {{-- তারকাটা সাজসজ্জা নয়, তাই স্ক্রিন রিডারেও বোঝা যায় এমন
                 লেখা সাথে থাকে — aria-required-এর উপর ছেড়ে দিলে চোখে
                 দেখা আর শোনা দুই রকম তথ্য দিত। --}}
            <span class="text-(--color-danger)" aria-hidden="true">*</span>
            <span class="sr-only">({{ __('core.form.required') }})</span>
        @endif
    </label>

    @if ($type === 'date')
        {{--
            তারিখ ব্রাউজারের নিজের ঘরে যায় না।

            `<input type="date">` তার লেখাটা **লোকেল ধরে** আঁকে, আর ওটা
            বদলানোর কোনো API নেই — না CSS, না অ্যাট্রিবিউট। এই কম্পিউটারে
            en-US থাকায় ১৯ আগস্ট দেখাত `08/19/2026`, অথচ বাকি সব জায়গায়
            `17-08-2026`। `05/06` পড়া যায় দুইভাবে, আর দুইটাই বৈধ তারিখ —
            তাই ভুলটা খাতা থেকে ধরাই যায় না।

            এখানে ধরায় বলে ৪২টা ফর্ম একসাথে ঠিক হলো, একটাও না ছুঁয়ে।
        --}}
        <x-ui.date :name="$name" :id="$fid" :value="$value"
                   :required="$required" :readonly="$readonly"
                   :hasError="$hasError" :describedBy="$describedBy ?: null"
                   {{ $attributes }} />
    @elseif ($type === 'month')
        {{-- ⭐ মাসও ব্রাউজারের ঘরে নয় — একই কারণ ("October 2026" ইংরেজিতে); [[x-ui.month]] বাংলায় (পাতা সাজানো ধাপ ১,
             ১০ অক্টোবর ২০২৬) --}}
        <x-ui.month :name="$name" :id="$fid" :value="$value" :required="$required"
                    :class="'h-(--spacing-field) w-full rounded-(--radius-field) border bg-(--color-surface-card) px-3 '
                        .($hasError ? 'border-(--color-danger)' : 'border-(--color-border)')" />
    @elseif ($type === 'money')
        {{-- ⓘ দেখানোর ঘর — name নেই, লাখ-কমা কেবল চোখের জন্য; ডানে, দশমিক এক লাইনে --}}
        <input id="{{ $fid }}"
               type="text" inputmode="decimal" autocomplete="off"
               data-money-shown="{{ $name }}"
               @if ($model) x-money-display="{{ $model }}" @endif
               @if ($emptyShows !== null) data-money-empty="{{ $emptyShows }}" @endif
               value="{{ $value === null || $value === '' ? ($emptyShows ?? '') : $value }}"
               @if ($required) required @endif
               @if ($readonly) readonly @endif
               @if ($hasError) aria-invalid="true" @endif
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               {{ $attributes->class([
                   'h-(--spacing-field) w-full rounded-(--radius-field) border px-3 num text-end',
                   'bg-(--color-surface-card)',
                   'bg-(--color-surface-app) text-(--color-ink-muted)' => $readonly,
                   'border-(--color-danger)' => $hasError,
                   'border-(--color-border)' => ! $hasError,
               ]) }}>
        {{-- ⭐ পাঠানোর ঘর — কাঁচা অঙ্ক, কমা ছাড়া (সাধারণ post, পপ-আপের FormData, দুবার জমা — সবাই এটাই পড়ে) --}}
        <input type="hidden" name="{{ $name }}" value="{{ str_replace(',', '', (string) $value) }}" @if ($model) :value="{{ $model }}" @endif>
    @else
    <input id="{{ $fid }}"
           name="{{ $name }}"
           type="{{ $type }}"
           value="{{ $value }}"
           @if ($required) required @endif
           @if ($readonly) readonly @endif
           @if ($hasError) aria-invalid="true" @endif
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           {{ $attributes->class([
               'h-(--spacing-field) w-full rounded-(--radius-field) border px-3',
               'bg-(--color-surface-card)',
               // readonly ঘর দেখতেই আলাদা হতে হবে — নাহলে ব্যবহারকারী
               // টাইপ করতে গিয়ে বুঝতে পারে না কেন কিছু হচ্ছে না
               'bg-(--color-surface-app) text-(--color-ink-muted)' => $readonly,
               // টাকা ও সংখ্যা ডানে — এক কলামে দশমিক বিন্দু এক লাইনে না
               // থাকলে চোখ প্রতিটা সারিতে নতুন করে জায়গা খোঁজে।
               'num text-end' => $numeric,
               'border-(--color-danger)' => $hasError,
               'border-(--color-border)' => ! $hasError,
           ]) }}>
    @endif

    @if ($hint)
        <p id="{{ $fid }}-hint" class="mt-1 text-2xs text-(--color-ink-muted)">{{ $hint }}</p>
    @endif

    @error($key)
        {{-- ভুলটা ঘরের পাশেই — উপরের তালিকায় থাকলে লম্বা ফর্মে কোন ঘরটা
             ভুল সেটা খুঁজতে হয় (সেকশন ১৫.২৩)। --}}
        <p id="{{ $fid }}-error" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p>
    @enderror
</div>
