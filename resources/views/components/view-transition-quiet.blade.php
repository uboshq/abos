{{-- ⭐ পাতা-বদলের ফেড বাদ পড়লে ব্রাউজারের না-ধরা "Transition was skipped" ভুলটা ধরে (abos-82, ৬ ডিসেম্বর ২০২৬) — কেন, public/view-transition-quiet.js-এ।
     ⓘ app.css (তার `@view-transition`) যে পাতা নামায়, তার সবার <head>-এ, স্টাইলশিটের আগে; ব্লক করা, কারণ `pagereveal` প্রথম আঁকার আগেই ঘটে। আঁকা কিছুই বদলায় না। --}}
<script @nonce src="{{ asset('view-transition-quiet.js') }}?v={{ @filemtime(public_path('view-transition-quiet.js')) }}"></script>
