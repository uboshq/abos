@props([
    'name',
    'value' => null,
    'required' => false,
    'readonly' => false,
    'hasError' => false,
    'describedBy' => null,
    'id' => null,

    /*
     * তারিখ বসলেই ফর্ম জমা — ছাঁকনির ঘরের জন্য।
     *
     * আগে কাঁচা ঘরে `onchange="this.form.submit()"` লেখা ছিল। ওটা এখানে
     * চলে না: Alpine-এর ভেতরে `this` মানে কম্পোনেন্ট, ইনপুট নয়। আর
     * লেখার ঘরে `change` ফোকাস ছাড়লে তবে ঘটে, তারিখ বসার সাথে নয় —
     * তাই জমাটা কম্পোনেন্ট থেকেই ডাকা হয়, মান পাকা হওয়ার পরে।
     *
     * ⓘ না দিলে (`null`) — `form` দেওয়া থাকলে জমা দেয়, নাহলে দেয় না (আগের আচরণ)। ⭐ রিপোর্টের ছাঁকনি প্যানেল
     *   `false` দেয়: তারিখ বসালেই রিপোর্ট চলে না, "দেখান" চাপলে চলে (মালিক, ২৩ নভেম্বর ২০২৬)।
     */
    'submitOnChange' => null,

    /*
     * সরু ঘর — কাউন্টারের ঠাসাঠাসি ছকের জন্য।
     *
     * ⭐ মালিক, ৫ সেপ্টেম্বর ২০২৬: *"বিলের তারিখ box slim koro"*।
     *
     * ⚠️ ঘরটা স্বাভাবিকভাবে **৬০px প্যাডিং** নেয় (`pe-9 ps-3`) —
     * ডানে ক্যালেন্ডারের বোতামের জায়গা। ℹ লেখাটা `05-09-2026`,
     * মাত্র ~৮০px — অর্থাৎ অর্ধেকের বেশি ঘর প্যাডিংই।
     *
     * ⛔ সরু কলামে তাই তারিখটা কেটে `05-09-2` হয়ে যেত, আর
     * **একটা কাটা তারিখ ভুল তারিখের চেয়েও খারাপ** — মানুষ
     * অর্ধেক পড়ে বাকিটা ধরে নেন।
     *
     * ⭐ `dense` প্যাডিং আর বোতাম দুইটাই ছোট করে (~১৫ px বাঁচে),
     * তাই ঘরটা সরু হয়েও তারিখ পুরোটা দেখায়।
     *
     * ℹ এটা **অপশন**, ডিফল্ট নয় — বাকি পর্দাগুলোতে ঘরটা
     * আগের মতোই বসে।
     */
    'dense' => false,

    /*
     * Alpine-এর লুপের ভেতরে বসার জন্য — নামটা সারির ক্রম ধরে বাঁধা।
     *
     * ── কেন এটা যোগ করতে হলো, ৫ সেপ্টেম্বর ২০২৬ ─────────────────────
     * লাইন-এডিটরে তারিখের ঘরটা কাঁচা `<input type="date">` ছিল, আর
     * তার পাশে লেখা ছিল কেন: এই কম্পোনেন্ট `name` একটা স্থির প্রপ
     * হিসেবে নেয়, অথচ ওখানে নামটা `lines[${i}][expiry_date]`।
     *
     * ⛔ ফল: ওই একটা ঘরে তারিখটা ব্রাউজারের নিজের ছকে আঁকা হত। ⚠️ আর
     * en-US-এ `05/06` মানে ৬ মে, বাংলাদেশে ৫ জুন — দুইটাই বৈধ, তাই
     * ভুলটা খাতা থেকে ধরা যায় না।
     *
     * ⭐ সমাধানটা সেখানেই লেখা ছিল: *"`x-ui.date`-কে বাঁধা নাম নিতে
     * শেখানো, আর সেটা কম্পোনেন্টের মালিকের কাজ।"* — এই তিনটা প্রপ
     * ঠিক সেটাই।
     *
     * ⓘ কোনোটাই না দিলে আচরণ হুবহু আগের মতো।
     */
    'bindName' => null,   // x-bind:name — Alpine expression
    'bindIso' => null,    // শুরুর মান কোথা থেকে — Alpine expression
    'bindModel' => null,  // পাকা ISO কোথায় ফিরে যাবে — Alpine expression

    /*
     * ক্যালেন্ডারের সীমা — ISO (`2026-10-11`), ব্রাউজারের পিকারে বসে।
     *
     * ⓘ কাঁচা `<input type="date" min max>` থেকে এই ঘরে আসা পাতাগুলো (১১ অক্টোবর ২০২৬, Design: তারিখের ঘর) সীমাটা হারায় না —
     * পিকার আগের মতোই সীমার বাইরের দিন ধূসর করে। ⚠️ হাতে লেখা তারিখ সীমা মানে না; আসল পাহারা সার্ভারের যাচাই, এটা কেবল সুবিধা।
     */
    'min' => null,
    'max' => null,
    // ⓘ Alpine-এর মান থেকে সীমা (কাউন্টারের হাতে লেখা বিলের তারিখ — খোলা সময়ের ভেতরে), পিকারেই বসে
    'bindMin' => null,
    'bindMax' => null,

    /*
     * ⭐ ঘরটা যে ফর্মের — ঘর ফর্মের বাইরে বসলে (ছাঁকনি প্যানেল, [[filter-layout]]; ১৪ নভেম্বর ২০২৬)। ⓘ দিলে তারিখ বসলেই
     *   সেই ফর্ম জমা হয়; না দিলে আচরণ আগের মতো।
     */
    'form' => null,
])

{{--
    তারিখের ঘর — দিন-মাস-বছর, সব কম্পিউটারে এক।

    ── কী ভাঙা ছিল ─────────────────────────────────────────────────────
    ঘরটা ছিল সাধারণ `<input type="date">`। ব্রাউজার ওটার ভেতরের লেখাটা
    **নিজের লোকেল ধরে** আঁকে, আর CSS দিয়ে ওটা বদলানো যায় না। এই
    কম্পিউটারে ইংরেজি (US) থাকায় ১৯ আগস্ট দেখাত `08/19/2026` — মাস আগে,
    আমেরিকান ছাঁদে। অথচ অ্যাপের বাকি সব জায়গায় তারিখ `17-08-2026`।

    ছোট দেখতে, কিন্তু ফলটা ছোট নয়। `08/19` পড়া যায় একভাবে, কারণ ১৯
    কোনো মাস নয়। **`05/06` পড়া যায় দুইভাবে** — ৫ জুন না ৬ মে, বলার
    কোনো উপায় নেই। একজন হিসাবরক্ষক মাসের ভুল ঘরে এন্ট্রি বসিয়ে দিলে সেটা
    খাতা থেকে ধরা প্রায় অসম্ভব, কারণ দুইটা তারিখই বৈধ।

    ── কেন নিজের কম্পোনেন্ট, ব্রাউজারেরটা নয় ───────────────────────────
    ওটাই একমাত্র উপায়। `type="date"`-এর প্রদর্শিত ছাঁদ বদলানোর কোনো
    API নেই — না CSS, না অ্যাট্রিবিউট। D365, SAP, Oracle — তিনটাই তাই
    নিজের তারিখ-নিয়ন্ত্রণ লেখে।

    ── ভেতরের গড়ন ─────────────────────────────────────────────────────
    দেখা যায় একটা লেখার ঘর (`17-08-2026`), আর সার্ভারে যায় লুকানো
    ISO ঘরটা (`2026-08-17`)। ক্যালেন্ডার বোতাম টিপলে ব্রাউজারের নিজের
    পিকারই খোলে — ওটা বাদ দেওয়ার কারণ নেই, কেবল ওর **লেখাটা** দেখানোর
    দরকার নেই।

    টাইপ করার সময় নিজে থেকেই `-` বসে, তাই কেউ `17082026` লিখলেও চলে।
--}}
@php
    // ⓘ এক পাতায় একই নামের দুই ঘর হলে দ্বিতীয়টার id আলাদা — নাহলে লেবেল প্রথমটাকেই ধরত ([[FieldId]])
    $id = $id ?? \App\Core\Support\FieldId::of((string) $name);
    // মান আসে ISO-তে (2026-08-17) — খালি বা ভুল হলে ঘরটাও খালি থাকে
    /*
     * ⛔ মন্তব্যটা আগেও "ভুল হলে খালি" বলত, কোডটা বলত না — `?from=xyz`
     * দিলে নিয়ন্ত্রণ ও নিরীক্ষার তিনটা তালিকা ৫০০ দিত (৩০ সেপ্টেম্বর ২০২৬)।
     * ⓘ কাঁচা মান এখানে আসে ঠিকানা থেকে, `old()` থেকে, পুরনো বুকমার্ক থেকে।
     */
    try {
        $iso = $value ? \Illuminate\Support\Carbon::parse($value)->toDateString() : '';
    } catch (\InvalidArgumentException) {
        $iso = '';
    }
@endphp

@php
    /*
     * ⚠️ এই টুকরোটা `{{ }}`-এর ভেতরে টার্নারি হিসেবে লেখা যায় না।
     *
     * ওখানে `'@js($iso)'` নিছক একটা স্ট্রিং — Blade `@js`-কে কম্পাইলের
     * সময় দেখে, রানটাইমে নয়। ⛔ ফল হত পর্দায় হুবহু `@js($iso)` লেখা।
     * ⓘ তাই বীজটা এখানেই পাকা করে নেওয়া হয়।
     *
     * ⚠️ `?? ''` এখানে লেখা হয় না — CSP-Alpine-এর পার্সার `??` চেনে না।
     * ফাঁকা মানটা `abosDate()` নিজেই সামলায় (`iso ?? ''`, date.js-এ)।
     */
    $seed = $bindIso !== null ? $bindIso : json_encode($iso);
@endphp

<div class="relative" x-data="abosDate({{ $seed }}, {{ json_encode($submitOnChange === null ? $form !== null : (bool) $submitOnChange) }})"
     @if ($form) data-form="{{ $form }}" @endif
     @if ($bindModel) x-effect="{{ $bindModel }} = iso" @endif>
    <input type="text"
           id="{{ $id }}"
           x-model="text"
           x-on:input="mask()"
           x-on:blur="commit()"
           inputmode="numeric"
           maxlength="10"
           autocomplete="off"
           placeholder="{{ __('core.form.date_hint') }}"
           @if ($required) required @endif
           @if ($readonly) readonly @endif
           @if ($hasError) aria-invalid="true" @endif
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           {{ $attributes->class([
               'num w-full rounded-(--radius-field) border',
               /*
                * ⚠️ উচ্চতাও `dense`-এর অংশ।
                *
                * ⛔ ঘরটা `--spacing-field` নিত, অথচ কাউন্টারের
                * বাকি সব ঘর `--spacing-field-dense` — ফলে তারিখের
                * ঘরটা পাশের ঘরগুলোর চেয়ে **১৬ px উঁচু** থাকত, আর
                * ছকের সারিটাও ততটাই উঁচু হয়ে যেত।
                *
                * ℹ এক সারিতে দুই মাপের ঘর চোখে লাগে না, কিন্তু
                * সারিটা অসমান দেখায় — আর মালিক লাল দাগ দিয়ে
                * ঠিক ঐ ফাঁকটাই দেখিয়েছেন।
                */
               'h-(--spacing-field) pe-9 ps-3' => ! $dense,
               'h-(--spacing-field-dense) pe-7 ps-2' => $dense,
               'bg-(--color-surface-card)',
               'bg-(--color-surface-app) text-(--color-ink-muted)' => $readonly,
               'border-(--color-danger)' => $hasError,
               'border-(--color-border)' => ! $hasError,
           ]) }}>

    {{-- সার্ভারে যায় এটাই — ISO, তাই ব্যাকএন্ডে কোনো বদল লাগেনি --}}
    <input type="hidden" @if ($form) form="{{ $form }}" @endif @if ($bindName) x-bind:name="{{ $bindName }}" @else name="{{ $name }}" @endif x-bind:value="iso">

    {{-- ব্রাউজারের নিজের পিকার — দেখা যায় না, কিন্তু কাজ করে।
         showPicker() Chrome/Edge ৯৯+ এ আছে; না থাকলে ঘরটায় হাতে লেখা যায়,
         তাই কোথাও আটকে যায় না। --}}
    <input type="date" x-ref="native" x-bind:value="iso" tabindex="-1" aria-hidden="true" aria-label="{{ __('core.form.pick_date') }}"
           @if ($min) min="{{ $min }}" @endif @if ($max) max="{{ $max }}" @endif
           @if ($bindMin) x-bind:min="{{ $bindMin }}" @endif @if ($bindMax) x-bind:max="{{ $bindMax }}" @endif
           x-on:change="fromNative($event.target.value)"
           @class(['pointer-events-none absolute bottom-0 h-0 w-0 opacity-0', 'end-9' => ! $dense, 'end-7' => $dense])>

    @unless ($readonly)
        <button type="button"
                x-on:click="pick()"
                @class(['absolute end-0 top-0 grid place-items-center
                       text-(--color-ink-muted) hover:text-(--color-ink)',
                    'h-(--spacing-field) w-9' => ! $dense,
                    'h-(--spacing-field-dense) w-7' => $dense])
                aria-label="{{ __('core.form.pick_date') }}" data-date-pick>
            <x-ui.icon name="calendar" class="size-4" />
        </button>
    @endunless
</div>
