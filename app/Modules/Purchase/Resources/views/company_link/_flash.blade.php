{{-- ⓘ পর্দা ২৪–২৫-এর বার্তা --}}
@if (session('saved'))
    <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
@endif
@if (session('warning'))
    <div role="status" class="rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">{{ session('warning') }}</div>
@endif
<x-ui.errors />
