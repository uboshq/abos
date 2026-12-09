{{--
    ⭐ Google · Microsoft · অফিসের SSO-র চিহ্ন — নমুনার সারির আইকন (পর্দা ১); ⓘ Google আর Microsoft-এর নিজের রঙ, নিজের গড়ন
    (দুই কোম্পানির ব্র্যান্ড নির্দেশিকা মেনে — বদলানো যায় না); রংগুলো signin-glass.css-এর `.sig-brand-*`-এ।

    @param string $way google | microsoft | oidc
--}}
@switch($way)
    @case('google')
        <svg width="22" height="22" viewBox="0 0 48 48" aria-hidden="true">
            <path class="sig-brand-g1" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
            <path class="sig-brand-g2" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
            <path class="sig-brand-g3" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
            <path class="sig-brand-g4" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
        </svg>
        @break
    @case('microsoft')
        <svg width="20" height="20" viewBox="0 0 23 23" aria-hidden="true">
            <path class="sig-brand-m1" d="M1 1h10v10H1z"/><path class="sig-brand-m2" d="M12 1h10v10H12z"/>
            <path class="sig-brand-m3" d="M1 12h10v10H1z"/><path class="sig-brand-m4" d="M12 12h10v10H12z"/>
        </svg>
        @break
    @default
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 21V9l9-6 9 6v12"/><path d="M9 21v-6h6v6"/><path d="M3 21h18"/>
        </svg>
@endswitch
