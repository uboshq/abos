{{-- ⭐ সার্ভিসের ফাঁক ৩৫৪ — টেকনিশিয়ানের পরামর্শের তালিকা ([[RecommendationController::index()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'created_at', 'label' => __('service::field.rec_on'), 'width' => '8rem', 'render' => fn ($r) => $r->created_at?->format('d/m/Y')],
        ['key' => 'job', 'label' => __('service::field.job_no'), 'width' => '9rem',
         'render' => fn ($r) => $r->job ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.field.show', ['visit' => $r->field_visit_id])).'">'.e($r->job->document_no).'</a>') : '—'],
        ['key' => 'customer', 'label' => __('service::field.customer'), 'width' => '12rem', 'render' => fn ($r) => trim(($r->job?->customer_name ?? '').' · '.($r->job?->customer_phone ?? ''), ' ·')],
        ['key' => 'work', 'label' => __('service::field.rec_work'), 'width' => '16rem', 'render' => fn ($r) => trim($r->work.($r->equipment ? ' ('.$r->equipment->name.')' : ''))],
        ['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '9rem', 'render' => fn ($r) => $r->technician?->name() ?? '—'],
        ['key' => 'urgency', 'label' => __('service::field.rec_urgency'), 'width' => '6rem', 'render' => fn ($r) => __('service::field.rec_urgency_is.'.$r->urgency)],
        ['key' => 'est_amount', 'label' => __('service::field.rec_amount'), 'width' => '8rem', 'render' => fn ($r) => $r->est_amount === null ? '—' : \App\Core\Support\Money::format((string) $r->est_amount)],
        ['key' => 'state', 'label' => __('service::field.status'), 'width' => '7rem', 'render' => fn ($r) => __('service::field.rec_state_is.'.$r->state).($r->decided_note ? ' — '.$r->decided_note : '')],
    ];
    // ⭐ ফাঁক ৩৫৫ — খোলা পরামর্শে বিক্রি / না (কারণ)
    if (auth()->user()?->can('service.field.manage')) {
        $columns[] = ['key' => 'decide', 'label' => '', 'width' => '16rem',
            'render' => fn ($r) => $r->state !== 'open' ? '' : new HtmlString('<form method="POST" class="flex flex-wrap items-center gap-1" data-rec-decide="'.$r->id.'" action="'.e(route('service.recommendation.decide', ['recommendation' => $r->id])).'">'
                .'<input type="hidden" name="_token" value="'.e(csrf_token()).'">'
                .'<input type="text" name="decided_note" maxlength="200" class="w-28 rounded border border-(--color-border) text-xs" aria-label="'.e(__('service::field.rec_note')).'" placeholder="'.e(__('service::field.rec_note')).'">'
                .'<button type="submit" name="decision" value="won" class="text-xs text-(--color-link) hover:underline">'.e(__('service::field.rec_won')).'</button>'
                .'<button type="submit" name="decision" value="declined" class="text-xs text-(--color-link) hover:underline">'.e(__('service::field.rec_declined')).'</button></form>')];
    }
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.recommendations') }}</x-slot:title>

    <form method="GET" class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <x-ui.select name="state" :label="__('service::field.status')" :selected="$state" :options="['open' => __('service::field.rec_state_is.open'), 'won' => __('service::field.rec_state_is.won'), 'declined' => __('service::field.rec_state_is.declined'), 'all' => __('service::field.rec_all')]" />
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        <x-ui.button tone="secondary" icon="download" :href="route('service.recommendation.csv')" data-rec-csv>{{ __('service::field.rec_csv_link') }}</x-ui.button>{{-- ⭐ ফাঁক ৩৫৬ --}}
    </form>

    <div data-boxed data-recommendation-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <input type="hidden" name="state" value="{{ $state }}">
            <x-ui.toolbar :title="__('service::menu.recommendations')" :count="(string) $rows->total()" :columns="$columns" :search-placeholder="__('service::field.search')" />
        </form>

        <x-ui.table :empty="$q ? __('core.empty.no_results') : __('service::message.no_rows')"
                    :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />

        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
