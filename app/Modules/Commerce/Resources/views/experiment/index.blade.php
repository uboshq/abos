{{-- ⭐ D6 A/B (30 Dec 2026) — পরীক্ষা: ফল (রূপ ধরে ভিজিটর, অর্ডার, কনভার্শন, টাকা, p) আর নতুন পরীক্ষা ([[ExperimentController]]) --}}
@php($canManage = auth()->user()?->can('commerce.shop.manage') ?? false)
@php($sortOptions = collect(\App\Modules\Commerce\Models\Experiment::SORTS)->mapWithKeys(fn ($s) => [$s => __('commerce::experiment.sort.'.$s)])->all())
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::experiment.title') }}</x-slot:title>

    <x-ui.page-header :title="__('commerce::experiment.title')" />

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::experiment.note', ['n' => \App\Modules\Commerce\Services\Experiments::MIN_VISITORS]) }}</p>

        @forelse ($rows as $e)
            @php($r = $results[$e->id])
            <section data-boxed aria-labelledby="exp-{{ $e->id }}" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="exp-{{ $e->id }}" class="text-base font-semibold">
                        {{ $e->name }}
                        <span class="text-sm font-normal text-(--color-ink-muted)">· {{ $e->storefront?->code }} · {{ __('commerce::experiment.kind.'.$e->kind) }} · {{ __('commerce::experiment.status.'.$e->status) }}</span>
                    </h2>
                    @if ($canManage && $e->status !== 'stopped')
                        <form method="POST" action="{{ route('commerce.experiment.act', [$e, $e->status === 'draft' ? 'start' : 'stop']) }}">
                            @csrf
                            <x-ui.button type="submit" :tone="$e->status === 'draft' ? 'primary' : 'danger'">{{ __('commerce::experiment.act.'.($e->status === 'draft' ? 'start' : 'stop')) }}</x-ui.button>
                        </form>
                    @endif
                </div>
                <table class="ui-grid mt-2">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::experiment.variant') }}</th>
                            <th scope="col">{{ __('commerce::experiment.shows') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::experiment.visitors') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::experiment.orders') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::experiment.rate') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::experiment.revenue') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (['a', 'b'] as $v)
                            @php($val = $e->variant($v))
                            <tr>
                                <th scope="row" class="text-left">{{ strtoupper($v) }} @if ($r['winner'] === $v)<span class="ms-1 rounded-(--radius-field) bg-(--color-badge-success-bg) px-1.5 text-xs font-normal text-(--color-badge-success-ink)">{{ __('commerce::experiment.winner') }}</span>@endif</th>
                                <td class="text-sm">{{ $e->kind === 'banner' ? (($val['text'] ?? '') !== '' ? $val['text'] : __('commerce::experiment.no_banner')) : __('commerce::experiment.sort.'.($val['sort'] ?? 'picks')) }}</td>
                                <td class="text-right tabular-nums">{{ $r[$v]['visitors'] }}</td>
                                <td class="text-right tabular-nums">{{ $r[$v]['orders'] }}</td>
                                <td class="text-right tabular-nums">{{ $r[$v]['rate'] }}%</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($r[$v]['revenue'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="mt-2 text-sm text-(--color-ink-muted)">
                    {{ $r['winner'] !== null ? __('commerce::experiment.verdict.won', ['v' => strtoupper($r['winner']), 'p' => $r['p']]) : __('commerce::experiment.verdict.not_yet', ['p' => $r['p'] ?? '—']) }}
                    · {{ __('commerce::experiment.split', ['b' => $e->split_b]) }}
                    · {{ __('commerce::experiment.sample', ['n' => $r['sample']]) }}
                </p>
            </section>
        @empty
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::experiment.none') }}</p>
        @endforelse
        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" />

        @if ($canManage && $shops !== [])
            <form method="POST" action="{{ route('commerce.experiment.store') }}" data-boxed aria-labelledby="new-h"
                  class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <h2 id="new-h" class="text-base font-semibold">{{ __('commerce::experiment.add') }}</h2>
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::experiment.add_note') }}</p>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                    <x-ui.select name="storefront_id" :label="__('commerce::experiment.shop')" :options="$shops" :selected="old('storefront_id')" required />
                    <x-ui.field name="name" :label="__('commerce::experiment.name')" :value="old('name')" required />
                    <x-ui.select name="kind" :label="__('commerce::experiment.kind_label')" :selected="old('kind', 'banner')" required
                                 :options="collect(\App\Modules\Commerce\Models\Experiment::KINDS)->mapWithKeys(fn ($k) => [$k => __('commerce::experiment.kind.'.$k)])->all()" />
                    <x-ui.field name="a_text" :label="__('commerce::experiment.a_text')" :value="old('a_text')" />
                    <x-ui.field name="b_text" :label="__('commerce::experiment.b_text')" :value="old('b_text')" />
                    <x-ui.field name="split_b" type="number" :label="__('commerce::experiment.split_label')" :value="old('split_b', 50)" required />
                    <x-ui.field name="sample_size" type="number" :label="__('commerce::experiment.sample_label')" :hint="__('commerce::experiment.sample_hint')"
                                :value="old('sample_size', \App\Modules\Commerce\Services\Experiments::SAMPLE_DEFAULT)" min="100" required />
                    <x-ui.select name="a_sort" :label="__('commerce::experiment.a_sort')" :options="$sortOptions" :selected="old('a_sort', 'picks')" />
                    <x-ui.select name="b_sort" :label="__('commerce::experiment.b_sort')" :options="$sortOptions" :selected="old('b_sort', 'price_low')" />
                </div>
                <x-ui.button type="submit" tone="primary">{{ __('commerce::experiment.save') }}</x-ui.button>
            </form>
        @endif
    </div>
</x-layouts.app>
