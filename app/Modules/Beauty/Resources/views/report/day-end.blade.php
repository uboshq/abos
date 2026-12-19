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
    // ⓘ যে সারি কোনো রেকর্ড দেখায় (ভাউচার, কর্মী, বুকিং), তার ⋮ মেনু আছে; কেবল যোগফলের ছক (টাকা, ড্রয়ার, কাল) মেনু ছাড়া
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

    <form method="GET" class="print-hide mb-3 flex flex-wrap items-end gap-2" data-day-end-filter>
        <x-ui.select name="branch" :label="__('beauty::dayend.branch')" :options="$branches" :selected="$branch" />
        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('beauty::dayend.day') }}</span>
            <input type="date" name="day" value="{{ $day->toDateString() }}" max="{{ $today->toDateString() }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm"></label>
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::dayend.show') }}</x-ui.button>
    </form>

    {{-- ১) আজকের টাকা --}}
    <section data-boxed data-day-end-money class="{{ $box }}">
        <h2 class="{{ $head }}">{{ __('beauty::dayend.money') }}</h2>
        <table class="ui-list w-full">
            <thead><tr><th>{{ __('beauty::dayend.what') }}</th><th class="num">{{ __('beauty::dayend.count') }}</th><th class="num">{{ __('beauty::dayend.amount') }}</th></tr></thead>
            <tbody>
                <tr><td>{{ __('beauty::dayend.service') }}</td><td class="num tabular-nums">—</td><td class="num tabular-nums">{{ $money($d['service']) }}</td></tr>
                <tr><td>{{ __('beauty::dayend.product') }}</td><td class="num tabular-nums">—</td><td class="num tabular-nums">{{ $money($d['product']) }}</td></tr>
                <tr><td class="font-medium">{{ __('beauty::dayend.billed') }}</td><td class="num tabular-nums">{{ $d['bills'] }}</td><td class="num tabular-nums font-medium">{{ $money($d['billed']) }}</td></tr>
                <tr><td>{{ __('beauty::dayend.prepaid_used') }}</td><td class="num tabular-nums">—</td><td class="num tabular-nums">{{ $money($d['prepaid_used']) }}</td></tr>
                <tr><td>{{ __('beauty::dayend.tips', ['pooled' => $money($d['tips']['pooled'])]) }}</td><td class="num tabular-nums">{{ $d['tips']['n'] }}</td><td class="num tabular-nums">{{ $money($d['tips']['total']) }}</td></tr>
            </tbody>
        </table>
        <x-ui.list-totals :rows="5" :totals="[['label' => __('beauty::dayend.billed'), 'value' => $money($d['billed']), 'tone' => 'ok'], ['label' => __('beauty::dayend.average_bill'), 'value' => $money($d['average_bill'])]]" />
    </section>

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- ২) আগাম বিক্রি --}}
        <section data-boxed data-day-end-prepaid class="{{ $box }}">
            <h2 class="{{ $head }}">{{ __('beauty::dayend.prepaid_sold') }}</h2>
            <table class="ui-list w-full">
                <thead><tr><th>{{ __('beauty::dayend.kind') }}</th><th class="num">{{ __('beauty::dayend.count') }}</th><th class="num">{{ __('beauty::dayend.net') }}</th><th class="num">{{ __('beauty::dayend.vat') }}</th><th class="num">{{ __('beauty::dayend.amount') }}</th></tr></thead>
                <tbody>
                    @forelse ($d['prepaid_sold'] as $r)
                        <tr><td>{{ __('beauty::dayend.kinds.'.$r['kind']) }}</td><td class="num tabular-nums">{{ $r['n'] }}</td><td class="num tabular-nums">{{ $money($r['net']) }}</td><td class="num tabular-nums">{{ $money($r['vat']) }}</td><td class="num tabular-nums">{{ $money($r['total']) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('beauty::dayend.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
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
            <table class="ui-list w-full">
                <thead><tr><th>{{ __('beauty::dayend.till') }}</th><th class="num">{{ __('beauty::dayend.opening') }}</th><th class="num">{{ __('beauty::dayend.in') }}</th><th class="num">{{ __('beauty::dayend.out') }}</th><th class="num">{{ __('beauty::dayend.closing') }}</th></tr></thead>
                <tbody>
                    @forelse ($d['tills'] as $r)
                        <tr><td>{{ $r['till'] }}</td><td class="num tabular-nums">{{ $money($r['opening']) }}</td><td class="num tabular-nums">{{ $money($r['in']) }}</td><td class="num tabular-nums">{{ $money($r['out']) }}</td><td class="num tabular-nums font-medium">{{ $money($r['closing']) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('beauty::dayend.no_tills') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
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
        <table class="ui-list w-full">
            <thead><tr><th class="num">{{ __('beauty::dayend.bookings') }}</th><th class="num">{{ __('beauty::dayend.guests') }}</th><th>{{ __('beauty::dayend.first') }}</th><th>{{ __('beauty::dayend.last') }}</th></tr></thead>
            <tbody>
                <tr><td class="num tabular-nums">{{ $d['tomorrow']['bookings'] }}</td><td class="num tabular-nums">{{ $d['tomorrow']['guests'] }}</td>
                    <td class="tabular-nums">{{ $d['tomorrow']['first'] ?? '—' }}</td><td class="tabular-nums">{{ $d['tomorrow']['last'] ?? '—' }}</td></tr>
            </tbody>
        </table>
        <x-ui.list-totals :rows="$d['tomorrow']['bookings']" />
    </section>
</x-layouts.app>
