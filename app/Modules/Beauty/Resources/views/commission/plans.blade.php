{{-- ⭐ বিউটি কমিশন — পরিকল্পনা আর প্রত্যেকের হার ([[CommissionController::plans()]]); ধরন (কর্মচারী/চেয়ার-ভাড়া/ফ্রিল্যান্স) কর্মীর পাতায় --}}
@php
    $box = 'mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm';
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm';
    $planOptions = $plans->where('active', true)->mapWithKeys(fn ($p) => [$p->id => $p->name])->all();
    // ⓘ হারের ঘর সারির ভেতরেই — প্রতিটা সারির নিজের ফর্ম (`form="terms-{id}"`), মেনুতে কেবল দেখা/বিবরণী
    $cell = fn (string $which) => fn ($p) => view('beauty::commission._rate', ['p' => $p, 't' => $terms[$p->id] ?? null, 'which' => $which, 'planOptions' => $planOptions, 'field' => $field]);
    $columns = [
        ['key' => 'professional', 'label' => __('beauty::commission.f.professional'), 'width' => '12rem', 'render' => fn ($p) => $p->display_name],
        ['key' => 'engagement', 'label' => __('beauty::commission.f.engagement'), 'width' => '9rem', 'render' => fn ($p) => __('beauty::commission.engagement.'.($p->engagement ?? 'staff'))],
        ['key' => 'plan', 'label' => __('beauty::commission.f.plan'), 'width' => '11rem', 'render' => $cell('plan')],
        ['key' => 'service_percent', 'label' => __('beauty::commission.f.service_percent'), 'width' => '7rem', 'render' => $cell('service_percent')],
        ['key' => 'freelance_percent', 'label' => __('beauty::commission.f.freelance_percent'), 'width' => '7rem', 'render' => $cell('freelance_percent')],
        ['key' => 'rent_amount', 'label' => __('beauty::commission.f.rent_amount'), 'width' => '8rem', 'render' => $cell('rent_amount')],
        ['key' => 'save', 'label' => __('beauty::commission.save'), 'width' => '6rem', 'render' => $cell('save')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::commission.plans_title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::commission.plans_title')" />
    <x-ui.errors />

    @foreach ($plans as $plan)
        <section data-boxed data-commission-plan class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ $plan->name }} @unless ($plan->active)<x-ui.badge tone="draft">{{ __('beauty::commission.active') }} ✗</x-ui.badge>@endunless</h2>
            @include('beauty::commission.plan-form', ['plan' => $plan])
        </section>
    @endforeach

    <section data-boxed data-commission-plan-new class="{{ $box }}">
        <h2 class="mb-2 font-semibold">{{ __('beauty::commission.new_plan') }}</h2>
        @include('beauty::commission.plan-form', ['plan' => null])
    </section>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div id="person-rates" data-boxed data-commission-terms class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::commission.person_rates')" :count="(string) $people->total()" :columns="$columns" search
                :search-placeholder="__('beauty::commission.f.professional')"
                :sort="['name' => __('beauty::lists.sort.name'), 'recent' => __('beauty::lists.sort.recent')]" :facets="$filters" />
        </form>
        @foreach ($people as $p)
            <form method="POST" action="{{ route('beauty.commission.terms') }}" id="terms-{{ $p->id }}">@csrf<input type="hidden" name="professional_id" value="{{ $p->id }}"></form>
        @endforeach
        <x-ui.table :empty="__('beauty::commission.no_people')" :rows="$people" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($p) => ['data-commission-person' => $p->id]"
                    :row-menu="fn ($p) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::commissionRate($p)])" />
        <x-ui.list-totals :rows="$people" />
        <x-ui.pager :rows="$people" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
