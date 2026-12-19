{{-- ⭐ CRM চতুর্থ ফাঁক ২১ — পাইপলাইন পরিদর্শন ([[PipelineInspectionController]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::pipeline.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::pipeline.title')" :subtitle="__('crm::pipeline.title_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="GET" action="{{ route('crm.pipeline.inspect') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <x-ui.field name="from" id="pipe-from" type="date" :label="__('crm::pipeline.from')" :value="$from->toDateString()" />
        <x-ui.field name="to" id="pipe-to" type="date" :label="__('crm::pipeline.to')" :value="$to->toDateString()" />
        <x-ui.select name="owner" id="pipe-owner" :label="__('crm::pipeline.owner')" :options="['' => __('crm::pipeline.everyone')] + $people" :selected="$owner" />
        <x-ui.button type="submit" tone="primary">{{ __('crm::pipeline.show') }}</x-ui.button>
    </form>

    <p data-pipeline-totals class="mb-4 text-sm">
        {{ __('crm::pipeline.totals', [
            'open' => $totals['open'],
            'open_value' => $fieldGuard->money($totals['open_value']),
            'changed' => $totals['changed'],
            'net' => $fieldGuard->money($totals['net']),
            'pushed' => $totals['pushed'],
            'down' => $totals['down'],
            'moves' => $totals['moves'],
            'overdue' => $totals['overdue'],
        ]) }}
    </p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::pipeline.changes') }}</h2>
        {{-- ⓘ সময়ের ভেতরে বদলানো ডিল — মুহূর্তে গোনা রিপোর্ট (PipelineInspection), ⋮ থেকে সুযোগ খোলা --}}
        {{-- ⓘ শেষ সারি: সময়ের সব বদলানো ডিলের (সব পাতার) মূল্যের নিট বদল — PipelineInspection-এর গোনা, মূল্য-দেখার পাহারা মেনে --}}
        <x-ui.table :rows="$rows" :empty="__('crm::pipeline.no_changes')" :row-attributes="fn ($d) => ['data-deal' => $d['document_no']]"
                    :totals="['value' => $fieldGuard->money($totals['net'])]" :totals-label="__('crm::pipeline.net_total')"
                    :view-url="fn ($d) => route('sales.opportunity.show', $d['id'])" :columns="[
            ['key' => 'deal', 'label' => __('crm::pipeline.deal'),
             'render' => fn ($d) => new \Illuminate\Support\HtmlString(e((string) $d['document_no']).'<span class=\'block text-xs text-(--color-ink-muted)\'>'.e((string) $d['title']).'</span>')],
            ['key' => 'value', 'label' => __('crm::pipeline.value'), 'numeric' => true, 'width' => '14rem', 'render' => fn ($d) => view('crm::pipeline.inspect-cell', ['d' => $d, 'part' => 'value', 'fieldGuard' => $fieldGuard])],
            ['key' => 'close', 'label' => __('crm::pipeline.close'), 'width' => '14rem', 'render' => fn ($d) => view('crm::pipeline.inspect-cell', ['d' => $d, 'part' => 'close', 'fieldGuard' => $fieldGuard])],
            ['key' => 'stages', 'label' => __('crm::pipeline.stages'), 'wrap' => true, 'render' => fn ($d) => view('crm::pipeline.inspect-cell', ['d' => $d, 'part' => 'path', 'fieldGuard' => $fieldGuard])],
        ]" />
        <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
        <x-ui.list-totals :rows="$rows" />
    </section>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::pipeline.velocity') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::pipeline.velocity_note') }}</p>
        {{-- ⓘ ধাপের গতি — হিসাবের রিপোর্ট, সারি ধাপ, রেকর্ড নয় --}}
        {{-- ⓘ শেষ সারি: সব ধাপের ঢোকা, বেরোনো, এগোনো আর হারানো; গড় দিন আর হার যোগ হয় না --}}
        <x-ui.table :rows="$velocity" :empty="__('crm::pipeline.no_stages')" :totals-label="__('crm::pipeline.velocity_total')"
                    :totals="collect(['entered', 'left', 'forward', 'lost'])->mapWithKeys(fn ($k) => [$k => (string) collect($velocity)->sum($k)])->all()" :columns="[
            ['key' => 'stage', 'label' => __('crm::pipeline.stage'), 'render' => fn ($v) => $v['stage']],
            ['key' => 'entered', 'label' => __('crm::pipeline.entered'), 'numeric' => true, 'render' => fn ($v) => (string) $v['entered']],
            ['key' => 'left', 'label' => __('crm::pipeline.left'), 'numeric' => true, 'render' => fn ($v) => (string) $v['left']],
            ['key' => 'avg_days', 'label' => __('crm::pipeline.avg_days'), 'numeric' => true, 'render' => fn ($v) => (string) ($v['avg_days'] ?? '—')],
            ['key' => 'forward', 'label' => __('crm::pipeline.forward'), 'numeric' => true, 'render' => fn ($v) => (string) $v['forward']],
            ['key' => 'lost', 'label' => __('crm::pipeline.lost'), 'numeric' => true, 'render' => fn ($v) => (string) $v['lost']],
            ['key' => 'rate', 'label' => __('crm::pipeline.rate'), 'numeric' => true, 'render' => fn ($v) => $v['rate'] !== null ? $v['rate'].'%' : '—'],
        ]" />
    </section>

    {{-- ⭐ সপ্তম তালিকা ৬ — ধাপের বয়স: এখন কোন ধাপে কতগুলো, কত দিন ধরে --}}
    <section data-boxed data-stage-age class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::pipeline.age') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::pipeline.age_note') }}</p>
        @if ($age['rows'] === [])
            <x-ui.empty-state :message="__('crm::pipeline.no_stages')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::pipeline.stage') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.age_count') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.value') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.avg_days') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.age_oldest') }}</th>
                        @foreach (\App\Modules\Crm\Services\PipelineInspection::AGE_BANDS as $band => $upTo)
                            <th scope="col" class="text-right">{{ __('crm::pipeline.age_band.' . $band) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($age['rows'] as $a)
                        <tr data-stage-age-row>
                            <td>{{ $a['stage'] }}</td>
                            <td class="text-right tabular-nums">{{ $a['count'] }}</td>
                            <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($a['value']) }}</td>
                            <td class="text-right tabular-nums">{{ $a['avg_days'] ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $a['oldest'] ?? '—' }}</td>
                            @foreach ($a['bands'] as $band => $n)
                                <td class="text-right tabular-nums" data-age-band="{{ $band }}">{{ $n }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td>{{ __('crm::pipeline.age_total') }}</td>
                        <td class="text-right tabular-nums" data-stage-age-count>{{ $age['count'] }}</td>
                        <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($age['value']) }}</td>
                        <td colspan="{{ 2 + count(\App\Modules\Crm\Services\PipelineInspection::AGE_BANDS) }}"></td>
                    </tr>
                </tfoot>
            </table>
        @endif
    </section>

    <section data-boxed class="grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
        <div data-pipeline-overdue>
            <h2 class="mb-2 font-semibold">{{ __('crm::pipeline.overdue', ['count' => $totals['overdue']]) }}</h2>
            @forelse ($overdue as $o)
                <p class="text-sm">{{ $o['document_no'] }} · {{ $o['title'] }} <span class="text-xs text-(--color-ink-muted)">{{ $o['close_on'] }} · {{ $o['owner'] }}</span></p>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('crm::pipeline.none') }}</p>
            @endforelse
        </div>
        <div data-pipeline-pushed>
            <h2 class="mb-2 font-semibold">{{ __('crm::pipeline.pushed_often', ['days' => \App\Modules\Crm\Services\PipelineInspection::RISK_DAYS]) }}</h2>
            @forelse ($pushed as $p)
                <p class="text-sm">{{ $p['document_no'] }} · {{ $p['title'] }} <x-ui.badge tone="pending">{{ __('crm::pipeline.times', ['n' => $p['times']]) }}</x-ui.badge></p>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('crm::pipeline.none') }}</p>
            @endforelse
        </div>
    </section>
</x-layouts.app>
