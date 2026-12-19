{{-- ⭐ D7 (29 Dec 2026) — কুইক ডেলিভারি: তোলার সারি (কথা দেওয়া সময় আগে) আর রাস্তায় থাকা রাইডার ([[QuickController::index()]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $canAct = auth()->user()?->can('commerce.order.manage') ?? false;

    $stateOf = fn ($o) => $o->status->value === 'ready' ? __('commerce::quick.state_ready') : ($o->pick_started_at ? __('commerce::quick.state_picking') : __('commerce::quick.state_new'));
    $columns = [
        ['key' => 'promised_at', 'label' => __('commerce::quick.promised'), 'width' => '8rem', 'render' => function ($o) {
            $mins = $o->promised_at ? (int) now()->diffInMinutes($o->promised_at, false) : null;

            return new HtmlString(e($o->promised_at?->format('H:i') ?? '—').($mins === null ? ''
                : '<span class="block text-xs '.($mins < 0 ? 'font-semibold text-(--color-badge-danger-ink)' : 'text-(--color-ink-muted)').'">'
                    .e($mins < 0 ? __('commerce::quick.late', ['m' => -$mins]) : __('commerce::quick.left', ['m' => $mins])).'</span>'));
        }],
        ['key' => 'order', 'label' => __('commerce::quick.order'), 'width' => '10rem',
         'render' => fn ($o) => new HtmlString('<a href="'.e(route('commerce.order.show', $o)).'" class="underline">'.e($o->salesOrder?->document_no).'</a><br><span class="text-xs text-(--color-ink-muted)">'.e($o->hub?->name).'</span>')],
        ['key' => 'items', 'label' => __('commerce::quick.items'), 'width' => '16rem', 'wrap' => true,
         'render' => fn ($o) => collect($o->salesOrder?->lines ?? [])->map(fn ($l) => rtrim(rtrim(Money::round($l->ordered_qty, 4), '0'), '.').' × '.$l->product?->name_en)->implode(' · ')],
        ['key' => 'ship_area', 'label' => __('commerce::quick.area'), 'width' => '9rem'],
        // ⭐ অর্ডারের মূল্য — তোলার সারিতে কত টাকার মাল, নিচে সারির যোগ (ba1 লাল, CO 20 Dec 2026)
        ['key' => 'value', 'label' => __('commerce::quick.order_value'), 'width' => '8rem', 'numeric' => true, 'render' => fn ($o) => Money::format(($o->salesOrder?->total ?? 0), 2),
         'total' => 'money', 'raw' => fn ($o) => $o->salesOrder?->total ?? '0'],
        ['key' => 'state', 'label' => __('commerce::quick.state'), 'width' => '8rem', 'render' => $stateOf],
    ];
    if ($canAct) {
        $columns[] = ['key' => 'act', 'label' => __('commerce::quick.send'), 'width' => '18rem', 'render' => fn ($o) => view('commerce::quick.partials.queue-act', ['o' => $o, 'riders' => $riders])];
    }
    $roadColumns = [
        ['key' => 'rider', 'label' => __('commerce::quick.rider'), 'width' => '11rem',
         'render' => fn ($run) => new HtmlString(e($run->rider?->name).'<br><span class="text-xs text-(--color-ink-muted)">'.e($run->rider?->phone).'</span>')],
        ['key' => 'order', 'label' => __('commerce::quick.order'), 'width' => '10rem',
         'render' => fn ($run) => new HtmlString('<a href="'.e(route('commerce.order.show', $run->online_order_id)).'" class="underline">'.e($run->order?->salesOrder?->document_no).'</a><br><span class="text-xs text-(--color-ink-muted)">'.e($run->order?->ship_area).'</span>')],
        ['key' => 'promised', 'label' => __('commerce::quick.promised'), 'width' => '7rem', 'render' => fn ($run) => $run->order?->promised_at?->format('H:i') ?? '—'],
        ['key' => 'cash', 'label' => __('commerce::quick.cash'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($run) => Money::format(($run->shipment?->cod_amount ?? 0), 2),
         'total' => 'money', 'raw' => fn ($run) => $run->shipment?->cod_amount ?? '0'],
        ['key' => 'status', 'label' => __('commerce::quick.state'), 'width' => '8rem', 'render' => fn ($run) => __('commerce::quick.run_status.'.$run->status)],
    ];
    if ($canAct) {
        $roadColumns[] = ['key' => 'act', 'label' => __('commerce::quick.why'), 'width' => '24rem', 'render' => fn ($run) => view('commerce::quick.partials.road-act', ['run' => $run])];
    }
    $sumOf = fn ($items, \Closure $of) => collect($items)->reduce(fn (string $c, $r) => bcadd($c, Money::of($of($r)), 4), '0');
    // ⓘ দুই সারিই পুরোটা দেখায় (পাতা নেই) — যোগটাই সর্বমোট, টেবিলের নিজের সর্বমোটের সারিতে (ba3)
    $queueGrand = ['value' => $sumOf($queue, fn ($o) => $o->salesOrder?->total ?? '0')];
    $roadGrand = ['cash' => $sumOf($road, fn ($run) => $run->shipment?->cod_amount ?? '0')];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('hub', __('commerce::quick.hub'), $hubs->mapWithKeys(fn ($h) => [(string) $h->id => $h->name])->all(), __('commerce::quick.all_hubs')),
    ]);
    $rowMenu = fn ($o) => CommerceRowMenu::menu((string) $o->salesOrder?->document_no, $stateOf($o), route('commerce.order.show', $o), $o->salesOrder?->document_no);
    $roadMenu = fn ($run) => CommerceRowMenu::menu((string) $run->order?->salesOrder?->document_no, __('commerce::quick.run_status.'.$run->status),
        route('commerce.order.show', $run->online_order_id), $run->order?->salesOrder?->document_no);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::quick.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <ul class="flex flex-wrap gap-3 text-sm text-(--color-ink-muted)" data-hub-load>
            @foreach ($hubs as $h)
                <li>{{ $h->name }}: {{ $h->max_open > 0 ? __('commerce::quick.load_max', ['n' => $load[$h->id] ?? 0, 'max' => $h->max_open]) : __('commerce::quick.load', ['n' => $load[$h->id] ?? 0]) }}</li>
            @endforeach
        </ul>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::quick.queue')" :count="(string) $queue->count()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::quick.queue_empty')" :rows="$queue" :grand="$queueGrand" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$queue" />
        </div>

        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::quick.road')" :count="(string) $road->count()" :columns="$roadColumns" />
            <x-ui.table :row-menu="$roadMenu" :empty="__('commerce::quick.road_empty')" :rows="$road" :grand="$roadGrand" :compact="\App\Core\Support\Ui::compact()" :columns="$roadColumns" />
            <x-ui.list-totals :rows="$road" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
