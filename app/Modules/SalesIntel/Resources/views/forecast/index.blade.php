{{--
    ⭐ পূর্বাভাস — নমুনা v4-এর পর্দা ১৭ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।

    ⓘ মাথায়: শিরোনাম (ⓘ) · ট্যাব সেকেন্ডারি/প্রাইমারি/আদায় · ডানে "ডিসেম্বর 2026 · 5 দিন পেরিয়েছে, 31 দিনের মাস";
      তারপর পাঁচ সংখ্যা; তারপর স্তর আর গাছের ঘর বাছাই; তারপর সারি আর মোট।
    ⓘ "এ পর্যন্ত" চাপলে সেই ঘরের এন্ট্রির তালিকা (রিপোর্ট "entries") — অঙ্ক আর তালিকার মোট এক।
--}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;
    $money = fn ($v) => $v === null ? '—' : '৳'.Money::format($v);
    $pct = fn ($v) => $v === null ? '—' : Money::round($v, 1).'%';
    $from = now()->startOfMonth()->toDateString();
    $to = now()->toDateString();
    $month = now()->locale(app()->getLocale())->translatedFormat('F Y');
    $tabs = array_map(fn (string $k) => ['key' => $k, 'label' => __('sales_intel::forecast.tab.'.$k),
        'url' => route('sales_intel.forecast.index', array_filter(['tab' => $k === 'secondary' ? null : $k, 'level' => $level === 'area' ? null : $level, 'under' => $under])),
        'active' => $kind === $k], \App\Modules\SalesIntel\Services\ForecastBoard::KINDS);
    $behind = $total['short'] !== null && bccomp($total['short'], '0', 4) > 0;
    $kpis = [
        ['label' => __('sales_intel::forecast.so_far'), 'value' => $money($total['so_far']), 'tone' => 'chart-1',
         'href' => route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => $kind, 'from' => $from, 'to' => $to])],
        ['label' => __('sales_intel::forecast.pace'), 'value' => $money($total['pace']), 'tone' => 'chart-2',
         'note' => Money::format($total['so_far'], 0).' ÷ '.$daysPassed.' × '.$daysInMonth],
        ['label' => __('sales_intel::forecast.average'), 'value' => $money($total['average']), 'tone' => 'chart-4'],
        ['label' => __('sales_intel::forecast.target'), 'value' => $total['target'] === null ? __('sales_intel::forecast.no_target') : $money($total['target']), 'tone' => 'chart-3'],
        ['label' => __('sales_intel::forecast.percent'), 'value' => $pct($total['percent']), 'tone' => 'chart-6',
         'note' => $total['short'] === null ? null : ($behind ? __('sales_intel::forecast.short', ['amount' => '৳'.Money::format($total['short'], 0)]) : __('sales_intel::forecast.ahead', ['amount' => '৳'.Money::format(bcmul($total['short'], '-1', 4), 0)])),
         'down' => $behind],
    ];
    $columns = [
        ['key' => 'name', 'label' => __('sales_intel::geo.level_'.$level), 'render' => fn ($r) => $r['geo_id'] === 0 ? $r['name']
            : new HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.forecast.index', array_filter(['tab' => $kind === 'secondary' ? null : $kind, 'level' => \App\Modules\SalesIntel\Services\ForecastBoard::LEVELS[min(array_search($level, \App\Modules\SalesIntel\Services\ForecastBoard::LEVELS, true) + 1, 3)], 'under' => $r['geo_id']]))).'">'.e($r['name']).'</a>')],
        ['key' => 'so_far', 'total' => 'money', 'label' => __('sales_intel::forecast.so_far'), 'numeric' => true,
         'render' => fn ($r) => $r['geo_id'] === 0 ? $money($r['so_far'])
             : new HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e(route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => $kind, 'from' => $from, 'to' => $to, 'si_geo_id' => $r['geo_id']])).'">'.e($money($r['so_far'])).'</a>')],
        ['key' => 'pace', 'total' => 'money', 'label' => __('sales_intel::forecast.pace'), 'numeric' => true, 'render' => fn ($r) => $money($r['pace'])],
        ['key' => 'average', 'total' => 'money', 'label' => __('sales_intel::forecast.average'), 'numeric' => true, 'render' => fn ($r) => $money($r['average'])],
        ['key' => 'target', 'total' => 'money', 'label' => __('sales_intel::forecast.target'), 'numeric' => true, 'render' => fn ($r) => $money($r['target'])],
        ['key' => 'percent', 'label' => __('sales_intel::forecast.percent'), 'numeric' => true, 'width' => '8rem',
         'render' => fn ($r) => new HtmlString('<span class="'.($r['percent'] !== null && bccomp($r['percent'], '100', 4) < 0 ? 'text-(--color-danger)' : '').'">'.e($pct($r['percent'])).'</span>')],
    ];
    $grand = ['so_far' => $total['so_far'], 'pace' => $total['pace'], 'average' => $total['average'], 'target' => $total['target'] ?? '0'];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.forecast') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::menu.forecast')" />
            <span data-asof class="ms-auto rounded-full bg-(--color-surface-sunken) px-3 py-1 text-xs text-(--color-ink-muted)">
                {{ __('sales_intel::forecast.asof', ['month' => $month, 'passed' => $daysPassed, 'days' => $daysInMonth]) }}
            </span>
        </div>

        @include('sales_intel::partials.kpis', ['items' => $kpis])

        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :title="__('sales_intel::menu.forecast')" :info="__('sales_intel::forecast.info')"
                :count="trans_choice('sales_intel::forecast.count', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns" :search="false" :filter="false" :quiet="['tab', 'level', 'under']">
                <x-slot:actions>
                    <form method="GET" class="flex flex-wrap items-end gap-2" data-forecast-pick>
                        @if ($kind !== 'secondary')<input type="hidden" name="tab" value="{{ $kind }}">@endif
                        <x-ui.select name="level" :label="__('sales_intel::forecast.level')" :options="collect(\App\Modules\SalesIntel\Services\ForecastBoard::LEVELS)->mapWithKeys(fn ($l) => [$l => __('sales_intel::geo.level_'.$l)])->all()" :selected="$level" />
                        <x-ui.select name="under" :label="__('sales_intel::forecast.under')" :options="$parents" :selected="$under" :placeholder="__('sales_intel::forecast.everywhere')" />
                        <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::forecast.show') }}</x-ui.button>
                    </form>
                </x-slot:actions>
            </x-ui.toolbar>

            <x-ui.table :rows="$rows" :columns="$columns" :grand="$grand"
                :view-url="fn ($r) => $r['geo_id'] === 0 ? null : route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => $kind, 'from' => $from, 'to' => $to, 'si_geo_id' => $r['geo_id']])"
                :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::forecast.none')" />
            <p class="px-3 py-2 text-2xs text-(--color-ink-muted)"><span aria-hidden="true">ⓘ</span> {{ __('sales_intel::forecast.rule') }}</p>
            <x-ui.pager :rows="$rows" />
            <x-ui.list-totals :rows="$rows" :grand="$grand" :columns="$columns" />
        </div>
    </div>
</x-layouts.app>
