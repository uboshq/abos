{{--
    ⭐ বিউটি — ডেস্কের "এখন কোথায়" ([[JourneyController::desk()]], [[SpaJourney::today()]]): আজকের প্রতিটা স্পা-যাত্রা, চলতি ধাপ আর পরেরটা (§13-94)।
    ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — শাখা আর অবস্থা প্যানেলে ([[JourneyListFilters]]), খোঁজা, কলাম, সারির ⋮।
--}}
@php
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use Illuminate\Support\Facades\Route;

    $user = auth()->user();
    $step = fn (?array $s) => $s === null ? '—' : $s['service'].' · '.($s['rooms'] === [] ? '—' : implode(', ', $s['rooms'])).' · '.$s['starts']->format('H:i').'–'.$s['ends']->format('H:i');
    $columns = [
        ['key' => 'guest', 'label' => __('beauty::journey.f.guest'), 'width' => '12rem',
         'render' => fn ($j) => view('beauty::journey._link', ['appointment' => $j->appointment, 'text' => $guests->get($j->appointment->customer_id)?->name() ?? __('beauty::journey.walk_in')])],
        ['key' => 'steps', 'label' => __('beauty::journey.f.steps'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($j) => count($j->steps)],
        ['key' => 'current', 'label' => __('beauty::journey.f.now'), 'width' => '18rem', 'wrap' => true, 'render' => fn ($j) => $step($j->current)],
        ['key' => 'next', 'label' => __('beauty::journey.f.next'), 'width' => '18rem', 'wrap' => true, 'render' => fn ($j) => $step($j->next)],
    ];
    // ⭐ সারির ⋮ — পথ দেখুন · অতিথির পাতা, ক্যালেন্ডারে রুম ধরে, বিল (সেবা চলছে বা শেষ হলে)
    $rowMenu = function ($j) use ($guests, $user) {
        $a = $j->appointment;
        $state = $j->current !== null ? 'now' : ($j->next !== null ? 'waiting' : 'done');
        $billable = in_array($a->state, ['in_service', 'completed'], true) && ! $a->sales_invoice_id;

        return view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
            (string) ($guests->get($a->customer_id)?->name() ?? __('beauty::journey.walk_in')),
            __($state === 'waiting' ? 'beauty::journey.waiting' : 'beauty::journey.states.'.$state),
            route('beauty.journey.show', $a->public_id), null, [
                $a->customer_id && $guests->get($a->customer_id) ? ['label' => __('beauty::list.action.guest_page'), 'icon' => 'customer', 'url' => route('beauty.customer.show', $guests->get($a->customer_id))] : null,
                Route::has('beauty.calendar') ? ['label' => __('beauty::list.action.room_calendar'), 'icon' => 'calendar',
                    'url' => route('beauty.calendar', ['date' => $j->steps[0]['starts']->toDateString(), 'by' => 'room'])] : null,
                ['label' => __('beauty::foh.today.bill'), 'icon' => 'receipt', 'url' => route('beauty.checkout.booking', $a->public_id),
                 'off' => ! $user?->can('beauty.checkout') ? __('core.row_menu.why_no_key') : ($billable ? null : __($a->sales_invoice_id ? 'beauty::list.why.billed' : 'beauty::list.why.not_in_service'))],
            ])]);
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::journey.desk_title') }}</x-slot:title>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::journey.desk_title')">
    <div data-boxed data-journey-desk class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-journey-filter>
            <x-ui.toolbar :title="__('beauty::journey.desk_title').' · '.($branches[$branch] ?? '')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::guest.search')" :facets="$filters" view />
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::journey.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" :totals="[['label' => __('beauty::journey.states.now'), 'value' => (string) $counts['now'], 'tone' => 'ok'], ['label' => __('beauty::journey.waiting'), 'value' => (string) $counts['waiting']]]" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
