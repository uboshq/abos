{{-- ⓘ ডাক্তারের সারির অবস্থা — তালিকার কলাম থেকে view() দিয়ে ডাকা (আগে Blade::render-এর স্ট্রিংয়ে ট্যাগ, যেটা পাতার কম্পাইলে কাঁচা লেখা হিসেবে ধরা পড়ত) --}}
<x-ui.badge :tone="$doctor->is_active ? 'success' : 'draft'">{{ $doctor->is_active ? __('sales::doctor.active') : __('sales::doctor.inactive') }}</x-ui.badge>
