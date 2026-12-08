{{-- পথে পাঠানো — শূন্য হলে ম্লান, কারণ শূন্যটা কোনো খবর নয়; খবরটা
     হলো "করিমের পাঠানো ১২,০০০ এখনো কেউ নেয়নি"। --}}
<span @class([
    // ⓘ ink-muted, not ink-disabled: still quieter than a real amount, but readable (axe colour-contrast ×5, ERP audit 7 Dec 2026)
    'text-(--color-ink-muted)' => ! preg_match('/[1-9১-৯]/u', $row['sent']),
])>{{ $row['sent'] }}</span>
