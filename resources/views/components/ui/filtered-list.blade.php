@props([
    /** [[Panel::of()]] / [[Facets::panel()]]-এর তথ্য — ডান পাশের প্যানেল আর বারের বোতাম, চিপ, তারিখ */
    'filters',
    /** খোঁজার ঘরের লেখা; `null` মানে এই তালিকায় খোঁজা নেই */
    'placeholder' => null,
    /** ঠিকানার যে চাবি ছাঁকনি নয়, দৃশ্যের অবস্থা (ট্যাব …) — ছাঁকলেও থাকে */
    'keep' => [],
    'title' => null,
])

{{--
    ⭐ হাতে আঁকা তালিকার ছাঁকনির বার — "তালিকার পাশে ফিল্টার বার বসবে সব জায়গায়" (মালিক, ৩০ ডিসেম্বর ২০২৬)।

    ⓘ যে তালিকা `x-ui.table` নয় (কার্ড, সারির ভেতরে ফর্ম), তার মাথায় একই বার আর একই ডান পাশের প্যানেল ([[filter-layout]],
      [[toolbar]])। ফর্মটা সারির ফর্মগুলোর বাইরে — ফর্মের ভেতরে ফর্ম চলে না।
--}}
<x-ui.filter-layout :filters="$filters" form="list-form">
    <form id="list-form" method="GET" class="contents">
        @foreach ($keep as $key)
            @if (\App\Core\Support\PhoneInput::text(request(), $key) !== '')
                <input type="hidden" name="{{ $key }}" value="{{ \App\Core\Support\PhoneInput::text(request(), $key) }}">
            @endif
        @endforeach
        <x-ui.toolbar :title="$title" :search="$placeholder !== null" :search-placeholder="$placeholder" :facets="$filters" :quiet="$keep"
            :export="false" :closes-export="false" :share="false" :print="false" :refresh="false" :density="false" />
    </form>

    {{ $slot }}
</x-ui.filter-layout>
