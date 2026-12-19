{{--
    ⭐ প্যাকেজ/সদস্যপদের বদলের ইতিহাস — কে, কখন, কোন ঘর আগে কী ছিল পরে কী ([[AuditTrail]])।
--}}
@php
    $columns = [
        ['key' => 'when', 'label' => __('beauty::plan.history_when'), 'width' => '11rem', 'render' => fn ($t) => $t->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i')],
        ['key' => 'who', 'label' => __('beauty::plan.history_who'), 'width' => '10rem', 'render' => fn ($t) => $t->user?->name ?? '—'],
        ['key' => 'what', 'label' => __('beauty::plan.history_field'), 'wrap' => true,
            'render' => fn ($t) => view('beauty::plans.partials.changes', ['changes' => $t->changes, 'event' => $t->action])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-ui.page-header :title="$title" />
    <div class="mb-3"><x-ui.button icon="undo" :href="$back">{{ __('beauty::plan.back') }}</x-ui.button></div>

    <div data-boxed data-plan-history class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :rows="$trail" :columns="$columns" :empty="__('beauty::plan.history_none')" />
        <x-ui.pager :rows="$trail" />
    </div>
</x-layouts.app>
