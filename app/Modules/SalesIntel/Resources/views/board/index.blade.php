{{--
    ⭐ ডিপো ও SR-এর মাসের চিত্র — নমুনা v6-এর পর্দা ২৮ (১০ ডিসেম্বর ২০২৬)।
    ⓘ মাথায় ট্যাব (এ মাস · গত মাস); তারপর সংখ্যার ঘর: সেকেন্ডারি (লক্ষ্যের %), সক্রিয় SR, দোকানে গেছেন, অপেক্ষার সারি।
    ⓘ ডিপো ধরে সেকেন্ডারি: প্রতিটা সারির উৎস (কোন পথে এসেছে) আর মোটের ভাগ %; নিচে মোট = সব ডিপোর যোগ।
    ⓘ শীর্ষ SR: দোকান, সেকেন্ডারি, লক্ষ্য, লক্ষ্যের %। প্রতিটা টাকার অঙ্ক তার এন্ট্রির তালিকায় খোলে।
    ⓘ নিচে "হিসাব মেলানো" — নমুনার মতো যোগ আর ভাগ লেখা, যাতে হাতে মিলিয়ে দেখা যায়।
--}}
@php
    use App\Core\Support\Money;
    $money = fn ($v) => '৳'.Money::format($v);
    $pct = fn (?string $p) => $p === null ? '—' : Money::round($p, 1).'%';
    $f = $from->toDateString();
    $t = $to->toDateString();
    $entries = fn (array $extra) => route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => 'secondary', 'from' => $f, 'to' => $t] + $extra);
    $tabs = [
        ['key' => 'month', 'label' => now()->locale(app()->getLocale())->translatedFormat('F Y'), 'url' => route('sales_intel.board.index'), 'active' => $tab === 'month'],
        ['key' => 'last', 'label' => now()->subMonthNoOverflow()->locale(app()->getLocale())->translatedFormat('F Y'), 'url' => route('sales_intel.board.index', ['tab' => 'last']), 'active' => $tab === 'last'],
    ];
    $kpis = [
        ['label' => __('sales_intel::board.k_secondary'), 'value' => $money($total), 'tone' => 'chart-1', 'href' => $entries([]),
         'note' => $target === null ? __('sales_intel::board.no_target') : __('sales_intel::board.of_target', ['target' => $money($target), 'pct' => $pct($achieved)])],
        ['label' => __('sales_intel::board.k_srs'), 'value' => count($srs) === 10 ? '10+' : (string) count($srs), 'tone' => 'chart-2', 'note' => __('sales_intel::board.k_srs_note')],
        ['label' => __('sales_intel::board.k_outlets'), 'value' => number_format(array_sum(array_column($srs, 'outlets'))), 'tone' => 'chart-3', 'note' => __('sales_intel::board.k_outlets_note')],
        ['label' => __('sales_intel::board.k_waiting'), 'value' => (string) $waiting, 'tone' => $waiting > 0 ? 'warning' : 'success',
         'href' => route('sales_intel.connect.codes', ['tab' => 'waiting']), 'note' => __('sales_intel::board.k_waiting_note')],
    ];
    $sum = implode(' + ', array_map(fn ($d) => $money($d['total']), $depots));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.board') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('sales_intel::menu.board')" :info="__('sales_intel::board.info')" />
    </x-slot:header>

    <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::menu.board')" />
    <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('sales_intel::board.period', ['from' => $from->format('d-m-Y'), 'to' => $to->format('d-m-Y')]) }}</p>

    @include('sales_intel::partials.kpis', ['items' => $kpis])

    <div class="mt-4 grid gap-4 xl:grid-cols-2">
        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <h2 class="border-b border-(--color-border) px-4 py-3 text-base font-semibold">{{ __('sales_intel::board.by_depot') }}</h2>
            <table class="ui-grid w-full text-sm">
                <thead class="border-b border-(--color-border) text-2xs text-(--color-ink-muted)">
                    <tr>
                        <th scope="col" class="text-start">{{ __('sales_intel::field.distributor') }}</th>
                        <th scope="col" class="text-start">{{ __('sales_intel::board.source') }}</th>
                        <th scope="col" class="text-end">{{ __('sales_intel::board.secondary') }}</th>
                        <th scope="col" class="text-end">{{ __('sales_intel::board.share') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($depots as $d)
                        <tr class="border-b border-(--color-border)">
                            <td><a class="text-(--color-link) underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('sales_intel.distributors.show', $d['id']) }}">{{ $d['name'] }}</a></td>
                            <td>
                                @foreach ($d['sources'] as $s)
                                    <span class="me-1 inline-flex rounded-full bg-(--color-badge-info-bg) px-2 py-0.5 text-2xs text-(--color-badge-info-ink)">{{ __('sales_intel::connect.source.'.$s) }}</span>
                                @endforeach
                            </td>
                            <td class="num text-end"><a class="text-(--color-link) underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ $entries(['si_distributor_id' => $d['id']]) }}">{{ $money($d['total']) }}</a></td>
                            <td class="num text-end">{{ $pct($d['share']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-(--color-ink-muted)">{{ __('sales_intel::board.none') }}</td></tr>
                    @endforelse
                </tbody>
                @if ($depots !== [])
                    <tfoot>
                        <tr class="font-semibold">
                            <th scope="row" colspan="2" class="text-start">{{ __('sales_intel::board.total') }}</th>
                            <td class="num text-end">{{ $money($total) }}</td>
                            <td class="num text-end">100.0%</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </section>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <h2 class="border-b border-(--color-border) px-4 py-3 text-base font-semibold">{{ __('sales_intel::board.top_srs') }}</h2>
            <table class="ui-grid w-full text-sm">
                <thead class="border-b border-(--color-border) text-2xs text-(--color-ink-muted)">
                    <tr>
                        <th scope="col" class="text-start">SR</th>
                        <th scope="col" class="text-end">{{ __('sales_intel::board.outlets') }}</th>
                        <th scope="col" class="text-end">{{ __('sales_intel::board.secondary') }}</th>
                        <th scope="col" class="text-end">{{ __('sales_intel::board.target') }}</th>
                        <th scope="col" class="text-end">{{ __('sales_intel::board.of_target_col') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($srs as $s)
                        <tr class="border-b border-(--color-border)">
                            <td><span class="font-mono text-2xs text-(--color-ink-muted)" translate="no">{{ $s['code'] }}</span> {{ $s['name'] }}</td>
                            <td class="num text-end">{{ number_format($s['outlets']) }}</td>
                            <td class="num text-end"><a class="text-(--color-link) underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ $entries(['si_sr_id' => $s['id']]) }}">{{ $money($s['total']) }}</a></td>
                            <td class="num text-end">{{ $s['target'] === null ? '—' : $money($s['target']) }}</td>
                            <td class="num text-end">{{ $pct($s['achieved']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-(--color-ink-muted)">{{ __('sales_intel::board.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>

    @if ($depots !== [])
        <p class="mt-4 text-xs text-(--color-ink-muted)" data-board-check>
            <b>{{ __('sales_intel::board.check') }}</b>
            <span class="num">{{ $sum }} = {{ $money($total) }}</span>
            @if ($target !== null)
                · <span class="num">{{ $money($total) }} ÷ {{ $money($target) }} = {{ $pct($achieved) }}</span>
            @endif
        </p>
    @endif
</x-layouts.app>
