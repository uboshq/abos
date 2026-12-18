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
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::pipeline.no_changes')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::pipeline.deal') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.value') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::pipeline.close') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::pipeline.stages') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $d)
                        <tr data-deal="{{ $d['document_no'] }}">
                            <td>{{ $d['document_no'] }}<span class="block text-xs text-(--color-ink-muted)">{{ $d['title'] }}</span></td>
                            <td class="text-right tabular-nums">
                                @if ($d['value'] !== null && $fieldGuard->seesValue())
                                    {{ \App\Core\Support\Money::format($d['value'][0] ?? '0') }} → {{ \App\Core\Support\Money::format($d['value'][1] ?? '0') }}
                                    <x-ui.badge :tone="bccomp($d['value_change'], '0', 2) < 0 ? 'danger' : 'success'">{{ \App\Core\Support\Money::format($d['value_change']) }}</x-ui.badge>
                                @endif
                            </td>
                            <td>
                                @if ($d['close'] !== null)
                                    {{ $d['close'][0] ?? '—' }} → {{ $d['close'][1] ?? '—' }}
                                    @if ($d['close_way'])
                                        <x-ui.badge :tone="$d['close_way'] === 'pushed' ? 'pending' : 'info'">{{ __('crm::pipeline.' . $d['close_way']) }}</x-ui.badge>
                                    @endif
                                @endif
                            </td>
                            <td>
                                @foreach ($d['path'] as [$fromStage, $toStage, $won, $lost])
                                    <span class="block">{{ $fromStage ?? __('crm::pipeline.new') }} → {{ $toStage ?? '—' }}@if ($won) <x-ui.badge tone="success">{{ __('crm::pipeline.won') }}</x-ui.badge>@elseif ($lost) <x-ui.badge tone="danger">{{ __('crm::pipeline.lost') }}</x-ui.badge>@endif</span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rows" />
        @endif
    </section>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::pipeline.velocity') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::pipeline.velocity_note') }}</p>
        @if ($velocity === [])
            <x-ui.empty-state :message="__('crm::pipeline.no_stages')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::pipeline.stage') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.entered') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.left') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.avg_days') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.forward') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.lost') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::pipeline.rate') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($velocity as $v)
                        <tr>
                            <td>{{ $v['stage'] }}</td>
                            <td class="text-right tabular-nums">{{ $v['entered'] }}</td>
                            <td class="text-right tabular-nums">{{ $v['left'] }}</td>
                            <td class="text-right tabular-nums">{{ $v['avg_days'] ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $v['forward'] }}</td>
                            <td class="text-right tabular-nums">{{ $v['lost'] }}</td>
                            <td class="text-right tabular-nums">{{ $v['rate'] !== null ? $v['rate'] . '%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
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
