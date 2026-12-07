{{--
    ⭐ আঙুল আর মুখের আইকন — মালিকের লগইনের নমুনার একই রেখা (৭ ডিসেম্বর ২০২৬, পর্দা ৩, ১৪, ১৭)। ⓘ রং `currentColor` — বোতামের রং ধরে।

    @param string $kind   'mark' (আইকন সারির বড় ছাপ) · 'finger' · 'face'
    @param int    $size
--}}
@php
    $size = $size ?? 18;
@endphp
@switch($kind ?? 'finger')
    @case('mark')
        <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" aria-hidden="true">
            <path d="M12 2.5c-4.4 0-8 3.4-8 7.8"/><path d="M20 10.3c0-2.5-1.1-4.7-3-6.2"/><path d="M6.5 10.5c0-3 2.5-5.4 5.5-5.4s5.5 2.4 5.5 5.4c0 2.4-.4 4.6-1.3 6.6"/>
            <path d="M9 10.6c0-1.7 1.3-3 3-3s3 1.3 3 3c0 3-.8 5.9-2.3 8.4"/><path d="M12 10.6c0 3.8-1.2 7.3-3.4 10"/><path d="M6.6 14c-.3 1.7-1 3.3-2 4.6"/>
            <path d="M17.8 14.8c-.3 1.6-.8 3.1-1.5 4.5"/><path d="M9.3 14.2c-.4 1.9-1.2 3.6-2.4 5.1"/>
        </svg>
        @break
    @case('face')
        <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/><path d="M9 9.5v.5M15 9.5v.5M12 10v3h-1M9.5 15.5a3.5 3.5 0 0 0 5 0"/>
        </svg>
        @break
    @default
        <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $size > 30 ? '1.6' : '1.8' }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 11v3a8 8 0 0 1-1.5 4.7"/><path d="M8.5 9.5A4 4 0 0 1 16 11v2a12 12 0 0 1-.8 4.3"/><path d="M5.5 15a12 12 0 0 0 .5-4 6 6 0 0 1 10.5-4"/><path d="M19 15.5a17 17 0 0 0 .6-4.5A7.5 7.5 0 0 0 7 5.4"/>
        </svg>
@endswitch
