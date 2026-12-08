{{-- ⛔ সার্ভার যা দেয় না, তা ফাঁকা বা শূন্য নয় — "এই সার্ভার এটা দেয় না" আর কারণ (মালিক, ৭ ডিসেম্বর ২০২৬) --}}
<span class="sv-none" data-unavailable="{{ $item['reason'] ?? 'not_collected' }}">
    <b>{{ ($item['reason'] ?? null) === 'not_collected' ? __('system_admin::server.ui.not_collected_yet') : __('system_admin::server.ui.not_given') }}</b>
    @if (! empty($item['reason_text']) && ($item['reason'] ?? null) !== 'not_collected') — {{ $item['reason_text'] }}@endif
</span>
