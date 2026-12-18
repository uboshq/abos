{{-- ⭐ মেনু লুকান/খুলুন — রেলের একদম নিচে, ছোট (Jira · VS Code · Azure-এর মতো); অবস্থা মনে থাকে ($store.sidebar) --}}
<button type="button" x-data data-sidebar-toggle data-rail-menu-toggle
        @click="$store.sidebar.toggle()"
        class="mt-auto grid size-8 shrink-0 place-items-center rounded-(--radius-field)
               focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-gold)"
        style="color: var(--rail-label-ink)"
        aria-label="{{ __('core.a11y.menu') }}" title="{{ __('core.a11y.menu') }}"
        :aria-expanded="$store.sidebar.collapsed ? 'false' : 'true'">
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M3 6h12M3 12h9M3 18h12"/>
        <path x-show="! $store.sidebar.collapsed" d="M21 9l-3 3 3 3"/>
        <path x-show="$store.sidebar.collapsed" d="M18 9l3 3-3 3"/>
    </svg>
</button>
