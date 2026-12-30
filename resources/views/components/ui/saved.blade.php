{{--
    ⭐ "সংরক্ষিত হয়েছে" — এক জায়গায়, এক চেহারায় (অডিট A-10, ৩০ ডিসেম্বর ২০২৬)।

    ⛔ আগে ৪৪৩টা পাতায় হাতে লেখা, ৫৭ রকম; আর যে পাতায় কেউ লেখেনি সেখানে কাজটা হয়ে গেলেও পর্দা চুপ থাকত — মানুষ আবার চাপতেন।

    ⓘ [[ui.errors]]-এর একই দুই নিয়ম: ① অনুরোধে একবারই; ② [[layouts.app]] পাতার আঁকা লেখা দেয় (`shown`) আর পাতা নিজে
       বলে থাকলে চুপ, নইলে নিজে বলে। কাউন্টারে layout বসায় না — ওখানে বার্তার নিজের জায়গা আছে।
    ⓘ `from="status"` কেবল পাতা নিজে চাইলে: ওই চাবিতে কোথাও কোথাও লেখা নয়, সংকেত থাকে। `flush` — নিচে ফাঁক ছাড়া,
       যে পাতায় ফাঁকটা বাইরের বাক্স দেয়।
--}}
@props(['from' => 'saved', 'flush' => false, 'shown' => null])
@php
    $savedText = request()->hasSession() ? session($from) : null;
    $savedText = is_string($savedText) ? trim($savedText) : '';
    $savedMark = 'ui.saved.drawn.'.$from;

    if ($savedText !== '' && (request()->attributes->get($savedMark, false) || ($shown !== null && preg_match(
        '/>\s?'.preg_quote(trim((string) preg_replace('/\s+/u', ' ', e($savedText))), '/').'\s?</u',
        (string) preg_replace('/\s+/u', ' ', (string) $shown)) === 1))) {
        $savedText = '';
    }
@endphp
@if ($savedText !== '')
    @php(request()->attributes->set($savedMark, true))
    <div role="status" {{ $attributes->class(['rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)', 'mb-4' => ! $flush]) }}>
        {{ $savedText }}
    </div>
@endif
