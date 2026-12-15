{{-- ⭐ প্ল্যাটফর্ম › সাপোর্ট টিকিট (১৫ ডিসেম্বর ২০২৬, ধাপ D) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $fl = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.ticket.title') }}</x-slot:title>
    @include('platform._nav')
    {{-- ⭐ এক-লাইনের বার — খোঁজা · ছাঁকনি · সাজানো · প্রিন্ট · Excel (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
    @php
        $missed = function ($t) use ($slaHours): array {
            $h = (int) ($slaHours[$t->company_id] ?? 24);
            $late = $t->first_reply_at ? $t->first_reply_at->gt($t->created_at->copy()->addHours($h)) : ($t->status !== 'closed' && now()->gt($t->created_at->copy()->addHours($h)));

            return [$late, $h];
        };
        $ticketColumns = [
            ['key' => 'number', 'label' => __('platform.ticket.no'), 'width' => '9rem',
                'render' => fn ($t) => new \Illuminate\Support\HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('platform.tickets.show', $t)).'">'.e($t->number).'</a>')],
            ['key' => 'company', 'label' => __('platform.col_company'), 'render' => fn ($t) => $t->company?->name() ?? '—'],
            ['key' => 'subject', 'label' => __('platform.ticket.subject'), 'wrap' => true, 'render' => fn ($t) => new \Illuminate\Support\HtmlString(e($t->subject)
                .'<span class="block text-xs text-(--color-ink-muted)">'.e(__('platform.ticket.categories.'.$t->category)).' · '.e($t->created_at->diffForHumans()).'</span>')],
            ['key' => 'priority', 'label' => __('platform.ticket.priority'), 'width' => '7rem', 'render' => fn ($t) => new \Illuminate\Support\HtmlString(
                '<span class="'.(in_array($t->priority, ['urgent', 'high'], true) ? 'font-semibold text-(--color-danger)' : '').'">'.e(__('platform.ticket.priorities.'.$t->priority)).'</span>')],
            ['key' => 'status', 'label' => __('platform.bill.status'), 'width' => '7rem', 'render' => fn ($t) => __('platform.ticket.statuses.'.$t->status)],
            ['key' => 'assignee', 'label' => __('platform.ticket.assignee'), 'render' => fn ($t) => $t->assignee?->name ?? '—'],
            ['key' => 'first_reply', 'label' => __('platform.ticket.first_reply'), 'render' => function ($t) use ($missed) {
                [$late, $h] = $missed($t);

                return new \Illuminate\Support\HtmlString('<span class="text-xs '.($late ? 'font-semibold text-(--color-danger)' : '').'">'
                    .e($t->first_reply_at ? $t->created_at->diffForHumans($t->first_reply_at, true) : '—')
                    .($late ? '<span class="block">'.e(__('platform.sla.breach')).' ('.$h.'h)</span>' : '').'</span>');
            }],
        ];
    @endphp
    @include('platform._ticket-new')
    <section data-platform-tickets>
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :facets="$filters" :columns="$ticketColumns">
                    <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.ticket.title') }}</h1><span class="rounded-full bg-(--color-danger) px-2 text-xs text-white" title="{{ __('platform.ticket.open_count') }}">{{ $openCount }}</span></x-slot:start>
                    <x-slot:end><x-ui.button tone="primary" icon="plus" href="#new-ticket">{{ __('platform.ticket.new') }}</x-ui.button></x-slot:end>
                </x-ui.toolbar>
            </form>
            <x-ui.table :rows="$tickets" :columns="$ticketColumns" :empty="__('platform.dash.none')"
                        :row-menu="fn ($t) => view('platform._row-post', ['items' => [
                            [__('platform.row.open_reply'), route('platform.tickets.show', $t), 'chat', 'get'],
                            $t->company_id ? [__('platform.row.company'), route('platform.company.show', $t->company_id), 'building', 'get'] : null,
                        ]])" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$tickets" /></div>
        <x-ui.list-totals :rows="$tickets" :columns="$ticketColumns" />
    </section>
</x-layouts.app>
