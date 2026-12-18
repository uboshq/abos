{{-- ⭐ মেনু লুকান/খুলুন — রেলের ডান-উপরের কোণে, প্রথম মডিউলের (গ্রাহক) পাশে ভেসে — কোনো মডিউলের জায়গা নেয় না; কেবল ছোট সাদা তীর (মালিক, ১৮ ডিসেম্বর ২০২৬: "গ্রাহকের উপরে … ছোট্ট একটা তীর চিহ্ন");
     খোলা থাকলে ‹ (লুকাও), বন্ধ থাকলে › (খোলো); অবস্থা মনে থাকে ($store.sidebar) --}}
<button type="button" x-data data-sidebar-toggle data-rail-menu-toggle
        @click="$store.sidebar.toggle()"
        class="absolute end-0.5 top-0.5 z-[3] grid size-[20px] place-items-center rounded-[4px]
               focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-gold)"
        style="color: var(--rail-label-ink)"
        aria-label="{{ __('core.a11y.menu') }}" title="{{ __('core.a11y.menu') }}"
        :aria-expanded="$store.sidebar.collapsed ? 'false' : 'true'">
    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path x-show="! $store.sidebar.collapsed" d="M15 6l-6 6 6 6"/>
        <path x-show="$store.sidebar.collapsed" d="M9 6l6 6-6 6"/>
    </svg>
</button>
