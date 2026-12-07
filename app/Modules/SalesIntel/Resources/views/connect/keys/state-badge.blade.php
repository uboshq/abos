{{-- চাবির অবস্থা — তালিকার কলামের জন্য আলাদা ছোট ভিউ (ব্লেডের ট্যাগ PHP লেখার ভিতরে কম্পাইল হয় না)।
     ⭐ ডিস্ট্রিবিউটরের চাবিতে ডিপোর সম্মতিও (নমুনা v6-এর পর্দা ২৪): অপেক্ষায় · দেওয়া · বন্ধ --}}
@if ($key->revoked_at)
    <x-ui.badge tone="danger">{{ __('sales_intel::connect.revoked') }}</x-ui.badge>
@elseif ($key->consent === 'pending')
    <x-ui.badge tone="pending">{{ __('sales_intel::connect.consent.state.pending') }}</x-ui.badge>
@elseif ($key->consent === 'withdrawn')
    <x-ui.badge tone="draft">{{ __('sales_intel::connect.consent.state.withdrawn') }}</x-ui.badge>
@else
    <x-ui.badge tone="success">{{ __('sales_intel::message.active') }}</x-ui.badge>
@endif
