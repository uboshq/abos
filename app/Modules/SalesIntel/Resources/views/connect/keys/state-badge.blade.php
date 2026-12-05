{{-- চাবির অবস্থা — তালিকার কলামের জন্য আলাদা ছোট ভিউ (ব্লেডের ট্যাগ PHP লেখার ভিতরে কম্পাইল হয় না) --}}
<x-ui.badge :tone="$key->revoked_at ? 'danger' : 'success'">{{ $key->revoked_at ? __('sales_intel::connect.revoked') : __('sales_intel::message.active') }}</x-ui.badge>
