{{--
    টাকার খাতের ঘর — আর খাত না থাকলে কী লেখা থাকবে।

    ── ⛔ কী ভাঙা ছিল, ৫ সেপ্টেম্বর ২০২৬ ───────────────────────────────
    এই ঘরগুলো আগে সরাসরি `<select>` আঁকত। যে কোম্পানিতে একটাও নগদ বা
    ব্যাংক খাত বসানো নেই, সেখানে ড্রপডাউনটা **খালি** খুলত — কোনো
    ব্যাখ্যা ছাড়া।

    ⚠️ আর ফলটা নীরব: খাত না দিলে সার্ভিস ধরে নেয় "টাকাটা আগেই দেওয়া
    হয়েছে" (পুরনো চুক্তি বসানোর জন্য ওটা দরকার), তাই চুক্তি খুলত,
    পর্দায় ১২,০০,০০০ লেখা উঠত, **অথচ খতিয়ানে একটা সারিও যেত না**।
    সংখ্যাটা থাকত, টাকাটা থাকত না।

    ⓘ ধরা পড়েছে ব্রাউজারে হাতে চালিয়ে — টেস্টে নয়, কারণ টেস্টের ডেমো
    কোম্পানিতে খাতগুলো আছে।

    ⭐ এখন খালি হলে ঘরটাই আসে না; বদলে লেখা থাকে কোথায় গিয়ে বসাতে হবে।
--}}
{{--
    ⓘ কম্পোনেন্ট নয়, `@include` — এই রিপোতে মডিউলের ভিউ কেবল
    `loadViewsFrom()` দিয়ে বসে ([[ModuleServiceProvider:88]]), অ্যানোনিমাস
    কম্পোনেন্টের namespace কেউ নিবন্ধন করে না। ⛔ `<x-finance::…>` লিখে
    দেখেছি — "Unable to locate"।
--}}
@php
    $name ??= 'money_account_id';
    $required ??= false;
    $blank ??= null;
@endphp

{{-- ⓘ `div`, `label` নয় — ভেতরের উপাদানের নিজের label আছে, আর
     label-এর ভেতরে label বসে না। --}}
<div class="grid gap-1">
    <span class="text-2xs text-(--color-ink-muted)">{{ $label }}</span>

    @if ($money->isEmpty())
        <span class="text-2xs text-(--color-badge-danger-ink)">
            {{ __('finance::message.rental_no_money_account') }}
        </span>
    @else
        {{-- ⓘ খালি বিকল্পটা কেবল তখনই, যখন "না দেওয়া"-রও একটা অর্থ
             আছে — যেমন পুরনো চুক্তি, যার টাকা আগেই দেওয়া।

             ⛔ ঘরটা আগে এখানেই আঁকা হত, আর তাই ভাড়ার চারটা পোস্ট-পথেই
             লেনদেন নম্বরের কোনো ঘর ছিল না — অথচ ব্যাংক খাত বাছলে
             [[VoucherService::assertBankReferenceIsFree()]] সেটা
             বাধ্যতামূলক করত। এখন দুইটা ঘর একসাথে আসে। --}}
        {{-- ⓘ aria-label: the caption above is a span (the component's own label stays off, it would nest), so
             without it a screen reader heard a nameless list (axe select-name, ERP audit 7 Dec 2026) --}}
        <x-ui.money-account :name="$name" :accounts="$money" :blank="$blank" codes compact
                            :required="$required" :aria-label="$label" />
    @endif
</div>
