{{-- ⭐ বিউটি একাডেমি — কোর্স ([[AcademyController::courses()]]) --}}
@php
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $columns = [
        ['key' => 'code', 'label' => __('beauty::academy.f.code'), 'width' => '8rem', 'render' => fn ($c) => $c->code],
        ['key' => 'name', 'label' => __('beauty::academy.f.name'), 'width' => '16rem', 'render' => fn ($c) => $c->name],
        ['key' => 'hours', 'label' => __('beauty::academy.f.hours'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($c) => $c->hours ?? '—'],
        ['key' => 'fee', 'label' => __('beauty::academy.f.fee'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($c) => \App\Core\Support\Money::format((string) $c->fee)],
        ['key' => 'installments', 'label' => __('beauty::academy.f.installments'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($c) => $c->installments],
        ['key' => 'min_attendance', 'label' => __('beauty::academy.f.min_attendance'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($c) => $c->min_attendance.'%'],
        ['key' => 'active', 'label' => __('beauty::shopfloor.f.active'), 'width' => '6rem', 'render' => fn ($c) => __($c->active ? 'beauty::shopfloor.yes' : 'beauty::shopfloor.no')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::academy.courses') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::academy.courses')" />
    <x-ui.errors />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-academy-courses class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::academy.courses')" :count="(string) $courses->total()" :columns="$columns" search
                :search-placeholder="__('beauty::academy.f.name')"
                :sort="['name' => __('beauty::lists.sort.name'), 'recent' => __('beauty::lists.sort.recent')]" :facets="$filters" view>
                <x-slot:actions>
                    <x-ui.button tone="secondary" icon="list" :href="route('beauty.academy.index')">{{ __('beauty::academy.batches') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::academy.no_courses')" :rows="$courses" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($c) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::course($c)])" />
        <x-ui.list-totals :rows="$courses" />
        <x-ui.pager :rows="$courses" />
    </div>
    </x-ui.filter-layout>

    <section data-boxed data-academy-new-course class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::academy.new_course') }}</h2>
        <form method="POST" action="{{ route('beauty.academy.courses.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.code') }}</span><input name="code" required maxlength="30" value="{{ old('code') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.name') }}</span><input name="name" required maxlength="150" value="{{ old('name') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.hours') }}</span><input type="number" name="hours" min="1" value="{{ old('hours') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.fee') }}</span><input name="fee" required inputmode="decimal" value="{{ old('fee') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.installments') }}</span><input type="number" name="installments" min="1" max="24" required value="{{ old('installments', 1) }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.min_attendance') }}</span><input type="number" name="min_attendance" min="0" max="100" step="0.01" required value="{{ old('min_attendance', 80) }}" class="{{ $field }}"></label>
            <x-ui.select name="vat_rate_id" :label="__('beauty::academy.f.vat')" :options="$taxes" :selected="old('vat_rate_id')" placeholder="—" />
            <div class="sm:col-span-3"><x-ui.button type="submit" tone="primary">{{ __('beauty::academy.save') }}</x-ui.button></div>
        </form>
    </section>
</x-layouts.app>
