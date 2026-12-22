{{--
    ⭐ বিউটি — অতিথির "আজকের পথ" ([[JourneyController::show()]], [[SpaJourney]]): কখন, কোন রুমে, কে করবেন — ছাপা বা পর্দায় (§13-94)।
    ⭐ মালিকের আদেশ (19 ডিসেম্বর 2026) — খালি HTML টেবিল থেকে মানের তালিকা ([[x-ui.table]]), কলাম বাছা যায়, প্রতি ধাপে ⋮ মেনু।
--}}
@php
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\HtmlString;

    $tones = ['done' => 'draft', 'now' => 'success', 'next' => 'info'];
    // ⓘ ধাপের নম্বর পুরো দিনের ক্রমে — ছাঁকলেও "৩. ম্যাসাজ" তিনই থাকে
    $order = array_flip(array_map(fn (array $s) => $s['starts']->toIso8601String().'|'.$s['service'], $steps));
    $rows = array_map(fn (array $s) => (object) ($s + ['n' => ($order[$s['starts']->toIso8601String().'|'.$s['service']] ?? 0) + 1]), $shown);
    $columns = [
        ['key' => 'time', 'label' => __('beauty::journey.f.time'), 'width' => '8rem', 'render' => fn ($s) => $s->starts->format('H:i').'–'.$s->ends->format('H:i')],
        ['key' => 'service', 'label' => __('beauty::journey.f.service'), 'width' => '14rem', 'render' => fn ($s) => new HtmlString('<span class="font-medium">'.e($s->n.'. '.$s->service).'</span>')],
        ['key' => 'room', 'label' => __('beauty::journey.f.room'), 'width' => '10rem', 'render' => fn ($s) => $s->rooms === [] ? '—' : implode(', ', $s->rooms)],
        ['key' => 'who', 'label' => __('beauty::journey.f.who'), 'width' => '10rem', 'render' => fn ($s) => $s->people === [] ? __('beauty::journey.anyone') : implode(', ', $s->people)],
        ['key' => 'state', 'label' => __('beauty::journey.f.state'), 'width' => '7rem', 'render' => fn ($s) => new HtmlString('<span data-journey-step="'.e($s->state).'">'
            .view('beauty::shop-floor._badge', ['tone' => $tones[$s->state], 'text' => __('beauty::journey.states.'.$s->state)])->render().'</span>')],
    ];
    // ⭐ প্রতি ধাপের ⋮ — সেই দিনের ক্যালেন্ডার রুম ধরে, ডেস্কের "এখন কোথায়"
    $rowMenu = fn ($s) => view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
        $s->n.'. '.$s->service, __('beauty::journey.states.'.$s->state), null, null, [
            Route::has('beauty.calendar') ? ['label' => __('beauty::list.action.room_calendar'), 'icon' => 'calendar',
                'url' => route('beauty.calendar', ['date' => $s->starts->toDateString(), 'by' => 'room'])] : null,
            ['label' => __('beauty::journey.desk_title'), 'icon' => 'list', 'url' => route('beauty.journey.desk', ['branch' => $appointment->branch_id])],
        ])]);
@endphp
<x-layouts.app :menu="$menu">
    <x-ui.errors />
    <x-slot:title>{{ __('beauty::journey.title') }}</x-slot:title>
    {{-- ⭐ মাথার "⋯" — ডেস্কের তালিকা, সেদিনের রুমের ক্যালেন্ডার, ইতিহাস (Tab2-এর ফর্ম-পাহারা, 19 Dec 2026) --}}
    <x-ui.page-header :more="array_values(array_filter([
        ['label' => __('beauty::journey.desk_title'), 'icon' => 'list', 'url' => route('beauty.journey.desk', ['branch' => $appointment->branch_id])],
        Route::has('beauty.calendar') ? ['label' => __('beauty::list.action.room_calendar'), 'icon' => 'calendar', 'url' => route('beauty.calendar', ['date' => $steps[0]['starts']->toDateString(), 'by' => 'room'])] : null,
        ...\App\Core\Support\RowMenu::look(null, (string) $appointment->public_id, 'beauty'),
    ]))" :title="__('beauty::journey.title')" :subtitle="trim(($guest ?? '').' · '.($branch ?? '').' · '.($steps[0]['starts']->format('d/m/Y')), ' ·')" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <section data-boxed data-journey="{{ $appointment->public_id }}" class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
        <form id="list-form" method="GET" class="contents">
        <x-ui.toolbar :title="__('beauty::journey.title')" :count="(string) count($rows)" :columns="$columns" :search="false" :facets="$filters">
            <x-slot:actions>
                <x-ui.button tone="secondary" icon="list" :href="route('beauty.journey.desk', ['branch' => $appointment->branch_id])">{{ __('beauty::journey.desk_title') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.toolbar>
        </form>
        <x-ui.table :empty="__('beauty::journey.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="count($steps)" :columns="$columns" :totals="[['label' => __('beauty::journey.f.time'), 'value' => $steps[0]['starts']->format('H:i').'–'.end($steps)['ends']->format('H:i')]]" />
    </section>
    </x-ui.filter-layout>
</x-layouts.app>
