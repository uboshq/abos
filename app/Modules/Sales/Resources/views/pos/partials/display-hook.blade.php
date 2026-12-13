{{--
    ⭐ ক্রেতার ডিসপ্লের সুতো — মালিকের "ওকে", 12 Dec 2026 ([[pos-display.js]])।
    ⓘ ঠিকানাটা ডিসপ্লের নিজের শাখার (fe/retail-shell, `pos.display.push`) — রুট না থাকলে meta-ও নেই, কাউন্টার আগের মতোই।
    ⓘ বিক্রি শেষের তথ্য JSON হিসেবে (কোড নয় — কাউন্টারের "ভেতরে script নেই" পাহারা JSON-কে ছাড় দেয়)।
--}}
@if (\Illuminate\Support\Facades\Route::has('pos.display.push'))
    <meta name="pos-display-push" content="{{ route('pos.display.push') }}">
@endif
@if (is_array(session('display_paid')))
    <script type="application/json" id="pos-display-paid" @nonce>@json(session('display_paid'))</script>
@endif
