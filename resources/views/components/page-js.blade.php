{{-- ⭐ এই পাতা নিজের JS চায় — `<x-page-js name="counter" />` (D-01, ৩০ ডিসেম্বর ২০২৬; [[x-page-css]]-এর জোড়া)।
     ⓘ খোলস `page-js`-এর স্ট্যাকটা app.js-এর আগে বসায়, তাই Alpine চালু হওয়ার সময় পাতার কম্পোনেন্টগুলো চেনা। একাধিকবার চাইলেও একবারই আসে। --}}
@props(['name'])
@php($script = \App\Core\Support\PageJs::page($name))
@pushOnce('page-js', 'page-js-'.$name)
    @vite([$script])
@endPushOnce
