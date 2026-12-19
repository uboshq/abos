{{-- ⭐ বিউটি — মালিকের দিন-শেষ ([[DayEndController]], [[BeautyDayEnd]]): এক শাখার এক দিন — বিল, টিপ, আগাম বিক্রি, খরচ, কমিশনের দায়, নগদ ড্রয়ার, আসেননি/বাতিল, কাল --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $box = 'mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm';
    $head = 'border-b border-(--color-border) px-4 py-2 font-semibold';
    $sum = fn (array $rows, string $key) => array_reduce($rows, fn (string $s, array $r) => bcadd($s, (string) $r[$key], 4), '0');
    $tillTotal = $sum($d['tills'], 'closing');
    $owed = $sum($d['commission'], 'total');
    $spent = $sum($d['expenses'], 'amount');
    $sold = $sum($d['prepaid_sold'], 'total');
    // ⓘ প্রতিটা তালিকার ⋮ মেনু; কেবল যোগফলের হিসাব (আজকের টাকা, কাল) তালিকা নয় — সংজ্ঞার সারি (dl)
    $prepaidColumns = [
        ['key' => 'kind', 'label' => __('beauty::dayend.kind'), 'width' => '10rem', 'render' => fn ($r) => __('beauty::dayend.kinds.'.$r['kind'])],
        ['key' => 'n', 'label' => __('beauty::dayend.count'), 'numeric' => true, 'width' => '5rem'],
        ['key' => 'net', 'label' => __('beauty::dayend.net'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['net'])],
        ['key' => 'vat', 'label' => __('beauty::dayend.vat'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $money($r['vat'])],
        ['key' => 'total', 'label' => __('beauty::dayend.amount'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['total'])],
    ];
    $tillColumns = [
        ['key' => 'till', 'label' => __('beauty::dayend.till'), 'width' => '10rem'],
        ['key' => 'opening', 'label' => __('beauty::dayend.opening'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['opening'])],
        ['key' => 'in', 'label' => __('beauty::dayend.in'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['in'])],
        ['key' => 'out', 'label' => __('beauty::dayend.out'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['out'])],
        ['key' => 'closing', 'label' => __('beauty::dayend.closing'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['closing'])],
    ];
    $expenseColumns = [
        ['key' => 'no', 'label' => __('beauty::dayend.no'), 'width' => '9rem'],
        ['key' => 'narration', 'label' => __('beauty::dayend.narration'), 'width' => '16rem', 'wrap' => true],
        ['key' => 'amount', 'label' => __('beauty::dayend.amount'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['amount'])],
    ];
    $commissionColumns = [
        ['key' => 'professional', 'label' => __('beauty::dayend.professional'), 'width' => '12rem'],
        ['key' => 'open', 'label' => __('beauty::dayend.open'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['open'])],
        ['key' => 'approved', 'label' => __('beauty::dayend.approved'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['approved'])],
        ['key' => 'total', 'label' => __('beauty::dayend.amount'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $money($r['total'])],
    ];
    $missedColumns = [
        ['key' => 'time', 'label' => __('beauty::dayend.time'), 'width' => '5rem'],
        ['key' => 'customer', 'label' => __('beauty::dayend.customer'), 'width' => '12rem'],
        ['key' => 'phone', 'label' => __('beauty::dayend.phone'), 'width' => '9rem'],
        ['key' => 'state', 'label' => __('beauty::dayend.state'), 'width' => '8rem',
         'render' => fn ($r) => view('beauty::shop-floor._badge', ['tone' => $r['state'] === 'no_show' ? 'danger' : 'draft', 'text' => __('beauty::dayend.states.'.$r['state'])])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::dayend.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::dayend.title')" :subtitle="($branches[$branch] ?? '').' · '.$day->format('d/m/Y')" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')" report>
    <div data-boxed class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-day-end-filter>
            <x-ui.toolbar :title="__('beauty::dayend.title')" :search="false" :facets="$filters" :density="false" />
        </form>
    </div>

    {{-- ১) আজকের টাকা --}}
    <section data-boxed data-day-end-money class="{{ $box }}">
        <h2 class="{{ $head }}">{{ __('beauty::dayend.money') }}</h2>
        {{-- ⓘ যোগফলের হিসাব, তালিকা নয় — কী · কয়টা · কত --}}
        <dl class="grid grid-cols-[1fr_auto_auto] gap-x-6 gap-y-1 px-4 py-2" data-day-end-figures>
            @foreach ([
                [__('beauty::dayend.service'), '—', $money($d['service']), false],
                [__('beauty::dayend.product'), '—', $money($d['product']), false],
                [__('beauty::dayend.billed'), (string) $d['bills'], $money($d['billed']), true],
                [__('beauty::dayend.prepaid_used'), '—', $money($d['prepaid_used']), false],
                [__('beauty::dayend.tips', ['pooled' => $money($d['tips']['pooled'])]), (string) $d['tips']['n'], $money($d['tips']['total']), false],
            ] as [$what, $n, $amount, $strong])
                <dt @class(['font-medium' => $strong])>{{ $what }}</dt><dd class="text-end tabular-nums">{{ $n }}</dd><dd @class(['text-end tabular-nums', 'font-medium' => $strong])>{{ $amount }}</dd>
            @endforeach
        </dl>
        <x-ui.list-totals :rows="5" :totals="[['label' => __('beauty::dayend.billed'), 'value' => $money($d['billed']), 'tone' => 'ok'], ['label' => __('beauty::dayend.average_bill'), 'value' => $money($d['average_bill'])]]" />
    </section>

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- ২) আগাম বিক্রি --}}
        <section data-boxed data-day-end-prepaid class="{{ $box }}">
            <h2 class="{{ $head }}">{{ __('beauty::dayend.prepaid_sold') }}</h2>
            <x-ui.table :empty="__('beauty::dayend.none')" :rows="$d['prepaid_sold']" :compact="\App\Core\Support\Ui::compact()" :columns="$prepaidColumns"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::dayEndPrepaid($r)])" />
            <x-ui.list-totals :rows="count($d['prepaid_sold'])" :totals="[['label' => __('beauty::dayend.amount'), 'value' => $money($sold), 'tone' => 'ok']]" />
        </section>

        {{-- ৩) খরচ --}}
        <section data-boxed data-day-end-expenses class="{{ $box }}">
            <h2 class="{{ $head }}">{{ __('beauty::dayend.expenses') }}</h2>
            <x-ui.table :empty="__('beauty::dayend.none')" :rows="$d['expenses']" :compact="\App\Core\Support\Ui::compact()" :columns="$expenseColumns"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::dayEndExpense($r)])" />
            <x-ui.list-totals :rows="count($d['expenses'])" :totals="[['label' => __('beauty::dayend.amount'), 'value' => $money($spent), 'tone' => 'bad']]" />
        </section>

        {{-- ৪) নগদ ড্রয়ার --}}
        <section data-boxed data-day-end-tills class="{{ $box }}">
            <h2 class="{{ $head }}">{{ __('beauty::dayend.tills') }}</h2>
            <x-ui.table :empty="__('beauty::dayend.no_tills')" :rows="$d['tills']" :compact="\App\Core\Support\Ui::compact()" :columns="$tillColumns"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::dayEndTill($r)])" />
            <x-ui.list-totals :rows="count($d['tills'])" :totals="[['label' => __('beauty::dayend.closing'), 'value' => $money($tillTotal)]]" />
        </section>

        {{-- ৫) কমিশনের দায় --}}
        <section data-boxed data-day-end-commission class="{{ $box }}">
            <h2 class="{{ $head }}">{{ __('beauty::dayend.commission') }}</h2>
            <x-ui.table :empty="__('beauty::dayend.none')" :rows="$d['commission']" :compact="\App\Core\Support\Ui::compact()" :columns="$commissionColumns"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::dayEndCommission($r, $day->format('Y-m'))])" />
            <x-ui.list-totals :rows="count($d['commission'])" :totals="[['label' => __('beauty::dayend.amount'), 'value' => $money($owed), 'tone' => 'bad']]" />
        </section>

        {{-- ৬) আসেননি আর বাতিল --}}
        <section data-boxed data-day-end-missed class="{{ $box }}">
            <h2 class="{{ $head }}">{{ __('beauty::dayend.missed') }}</h2>
            <x-ui.table :empty="__('beauty::dayend.none')" :rows="$d['missed']" :compact="\App\Core\Support\Ui::compact()" :columns="$missedColumns"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::dayEndMissed($r)])" />
            <x-ui.list-totals :rows="count($d['missed'])" />
        </section>
    </div>

    {{-- ৭) কাল --}}
    <section data-boxed data-day-end-tomorrow class="{{ $box }}">
        <h2 class="{{ $head }}">{{ __('beauty::dayend.tomorrow') }}</h2>
        <dl class="grid grid-cols-2 gap-x-6 gap-y-1 px-4 py-2 sm:grid-cols-4" data-day-end-tomorrow-figures>
            <div><dt class="text-xs text-(--color-ink-muted)">{{ __('beauty::dayend.bookings') }}</dt><dd class="tabular-nums">{{ $d['tomorrow']['bookings'] }}</dd></div>
            <div><dt class="text-xs text-(--color-ink-muted)">{{ __('beauty::dayend.guests') }}</dt><dd class="tabular-nums">{{ $d['tomorrow']['guests'] }}</dd></div>
            <div><dt class="text-xs text-(--color-ink-muted)">{{ __('beauty::dayend.first') }}</dt><dd class="tabular-nums">{{ $d['tomorrow']['first'] ?? '—' }}</dd></div>
            <div><dt class="text-xs text-(--color-ink-muted)">{{ __('beauty::dayend.last') }}</dt><dd class="tabular-nums">{{ $d['tomorrow']['last'] ?? '—' }}</dd></div>
        </dl>
        <x-ui.list-totals :rows="$d['tomorrow']['bookings']" />
    </section>
    </x-ui.filter-layout>
</x-layouts.app>
