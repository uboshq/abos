{{-- ⭐ প্ল্যাটফর্মের ভিতরের ট্যাব — মালিক, ১৩ ডিসেম্বর ২০২৬; প্রতিটা লাইন নিজের পাতা --}}
@php
    $platformTabs = [
        ['platform.dashboard', __('platform.dashboard')],
        ['platform.index', __('platform.companies')],
        ['platform.company.create', __('platform.new_company')],
        ['platform.subscriptions.index', __('platform.subs.title')],
        ['platform.billing.index', __('platform.bill.title')],
        ['platform.tickets.index', __('platform.ticket.title')],
        ['platform.announcements.index', __('platform.ann.title')],
        ['platform.plan.index', __('platform.plans')],
        ['platform.coupons.index', __('platform.coupon.title')],
        ['platform.features.index', __('platform.feat.title')],
        ['platform.approvals.index', __('platform.two.title')],
        ['platform.catalog.index', __('platform.catalog')],
        ['platform.staff.index', __('platform.staff')],
        ['platform.activity.index', __('platform.activity.title')],
        ['platform.reports', __('platform.rep.title')],
        ['platform.health', __('platform.health.title')],
        ['platform.legal.index', __('platform.legal.title')],
        ['platform.settings.edit', __('platform.settings.title')],
    ];
@endphp
<nav data-platform-nav class="mb-4 flex flex-wrap gap-1 border-b border-(--color-border)" aria-label="{{ __('platform.title') }}">
    @foreach ($platformTabs as [$routeName, $label])
        <a href="{{ route($routeName) }}"
           @class(['-mb-px border-b-2 px-3 py-2 text-sm',
                   'border-(--color-brand-500) font-semibold text-(--color-brand-700)' => request()->routeIs($routeName),
                   'border-transparent text-(--color-ink-muted) hover:text-(--color-ink)' => ! request()->routeIs($routeName)])>{{ $label }}</a>
    @endforeach
</nav>
@if (session('saved'))
    <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
@endif
@if (session('invite'))
    <div role="status" data-platform-invite class="mb-4 rounded-(--radius-field) border border-(--color-border) bg-(--color-badge-info-bg) px-3 py-2 text-sm text-(--color-badge-info-ink)">
        <p class="font-medium">{{ __('platform.invite_title') }}</p>
        <input type="text" readonly value="{{ session('invite') }}" aria-label="{{ __('platform.invite_title') }}"
               class="mt-2 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 font-mono text-xs">
    </div>
@endif
@if ($errors->any())
    <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">
        <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
