{{-- ⭐ মেনু লুকান/খুলুন — রেলের মাথায়, প্রথম মডিউলের উপরে, কেবল ছোট সাদা তীর (মালিক, ১৮ ডিসেম্বর ২০২৬: "গ্রাহকের উপরে … ছোট্ট একটা তীর চিহ্ন");
     খোলা থাকলে ‹ (লুকাও), বন্ধ থাকলে › (খোলো); অবস্থা মনে থাকে ($store.sidebar) --}}
<button type="button" x-data data-sidebar-toggle data-rail-menu-toggle
        @click="$store.sidebar.toggle()"
        class="grid h-6 w-full shrink-0 place-items-center
               focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-gold)"
        style="color: var(--rail-label-ink)"
        aria-label="{{ __('core.a11y.menu') }}" title="{{ __('core.a11y.menu') }}"
        :aria-expanded="$store.sidebar.collapsed ? 'false' : 'true'">
    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path x-show="! $store.sidebar.collapsed" d="M15 6l-6 6 6 6"/>
        <path x-show="$store.sidebar.collapsed" d="M9 6l6 6-6 6"/>
    </svg>
</button>
