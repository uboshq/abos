{{--
    ছুটির ধরন — তালিকা আর যোগ করার ঘর একই পাতায়।

    আলাদা ফর্ম পাতা নেই, কারণ ঘর মাত্র পাঁচটা আর কাজটা বছরে দুইবার হয়।
    এক পাতায় থাকলে যোগ করেই তালিকায় দেখা যায়।
--}}
@php
    $columns = [
        ['key' => 'code', 'label' => __('hr::field.code'), 'width' => '9rem',
         'render' => fn ($t) => $t->code],
        ['key' => 'name', 'label' => __('hr::field.name'),
         'render' => fn ($t) => $t->name()],
        ['key' => 'days', 'label' => __('hr::field.days_per_year'), 'numeric' => true,
         'width' => '9rem',
         'render' => fn ($t) => $t->isEarned() ? __('hr::message.earned_accrues', ['per' => \App\Modules\Hr\Services\EarnedLeave::WORKED_DAYS_PER_DAY])
             : ($t->hasNoYearlyLimit() ? '—' : rtrim(rtrim((string) $t->days_per_year, '0'), '.'))],
        ['key' => 'paid', 'label' => __('hr::field.is_paid'), 'width' => '7rem',
         'render' => fn ($t) => $t->is_paid ? '✓' : '—'],
        ['key' => 'state', 'label' => __('core.table.status'), 'width' => '7rem',
         'render' => fn ($t) => \App\Core\Support\RowMenu::activeState($t)],
    ];
    $canManage = auth()->user()?->can('hr.leave.manage') ?? false;
    // ⭐ এক সারির মাথা কেবল তিন ABOS রূপে ([[AbosHead]]); বাকি রূপ আগের মতো
    $abosHead = \App\Core\Support\AbosHead::on();
    $facetPanel = ! $abosHead ? null : \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('paid', __('hr::field.is_paid'), ['yes' => '✓', 'no' => '—']),
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('hr::menu.leave_types') }}</x-slot:title>

    @unless ($abosHead)
    <x-slot:header>
        <x-ui.page-header :title="__('hr::menu.leave_types')">
            <x-slot:actions>
                <x-ui.button :href="route('hr.leave.index')">{{ __('hr::menu.leave') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>
    @endunless

    <x-ui.saved />

    <x-ui.errors />

    @unless ($abosHead)
        @include('hr::leave.partials.install')
    @endunless

    {{-- ⭐ অর্জিত ছুটির পাওনা হাজিরা থেকে, বাঁধা দিন নয় — "বছরে দিন" ঘরে হার লেখা (শ্রম আইন ধারা ১১৭; [[EarnedLeave]]; a6, ২১ অক্টোবর ২০২৬) --}}
    <x-ui.filter-layout :filters="$facetPanel ?? \App\Core\ListFilter\Facets::panel([])" form="list-form">
    <div class="grid gap-4 lg:grid-cols-[1fr_20rem]">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border)
                    bg-(--color-surface-card)">
            @if ($abosHead)
                <form id="list-form" method="GET" class="contents">
                    <x-ui.toolbar :title="__('hr::menu.leave_types')" :search-placeholder="__('hr::field.name')" :columns="$columns" :facets="$facetPanel"
                                  :sort="['code' => __('hr::field.code'), 'name' => __('hr::field.name'), 'days' => __('hr::field.days_per_year')]">
                        <x-slot:actions>
                            <x-ui.button :href="route('hr.leave.index')">{{ __('hr::menu.leave') }}</x-ui.button>
                        </x-slot:actions>
                    </x-ui.toolbar>
                </form>
                {{-- ⭐ আগে মাথা, বাক্স তার নিচে (মালিকের নিয়ম; তিন ABOS রূপে) --}}
                @if ($canInstallDefaults)
                    <div class="px-3 pt-3">@include('hr::leave.partials.install')</div>
                @endif
            @endif
            <x-ui.table
                :empty="__('hr::message.no_leave_types')"
                :rows="$types"
                :row-menu="fn ($t) => view('hr::leave.partials.type-actions', ['row' => $t, 'canManage' => $canManage && (int) $t->company_id === \App\Core\Support\CompanyContext::id()])"
                :columns="$columns" />
        </div>

        @can('hr.leave.manage')
            <form method="POST" action="{{ $editing ? route('hr.leave_type.update', $editing->id) : route('hr.leave_type.store') }}" data-leave-type-form
                  class="rounded-(--radius-card) border border-(--color-border)
                         bg-(--color-surface-card) p-4">
                @csrf
                @if ($editing) @method('PUT') @endif

                <h2 class="mb-3 font-semibold">{{ $editing ? __('core.action.edit').': '.$editing->code : __('hr::action.add_type') }}</h2>

                <div class="space-y-3">
                    @unless ($editing)
                        <x-ui.field name="code" :label="__('hr::field.code')" :value="old('code')"
                                    :placeholder="__('core.create.code_auto')" />
                    @endunless
                    <x-ui.field name="name_en" :label="__('hr::field.leave_type_name_en')" :value="old('name_en', $editing?->name_en)" required />
                    <x-ui.field name="name_bn" :label="__('hr::field.leave_type_name_bn')" :value="old('name_bn', $editing?->name_bn)" />
                    <x-ui.field name="days_per_year" type="number" step="0.5" min="0"
                                :label="__('hr::field.days_per_year')"
                                :value="old('days_per_year', $editing ? (string) $editing->days_per_year : 0)" required />

                    {{-- বিনা বেতনের ছুটিতে এই ঘরটা খালি থাকে, আর তখন
                         অনুপস্থিতির মতোই বেতন কাটে। --}}
                    <label class="flex items-center gap-2 text-sm">
                        @if ($paidLocked && $editing->is_paid) <input type="hidden" name="is_paid" value="1"> @endif
                        <input type="checkbox" name="is_paid" value="1" @checked($editing ? $editing->is_paid : old('is_paid', true))
                               @disabled($paidLocked) class="size-4">
                        {{ __('hr::field.is_paid') }}
                    </label>
                    @if ($paidLocked)
                        <p class="text-xs text-(--color-ink-muted)">{{ __('hr::validation.leave_type_paid_locked') }}</p>
                    @endif
                </div>

                <x-ui.button class="mt-3" type="submit" tone="primary">{{ __('hr::action.save') }}</x-ui.button>
                @if ($editing)
                    <x-ui.button class="mt-3" :href="route('hr.leave_type.index')">{{ __('core.action.cancel') }}</x-ui.button>
                @endif
            </form>
        @endcan
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
