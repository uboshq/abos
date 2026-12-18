{{--
    আটকে থাকা ডিল — ধাপে পড়ে আছে বা পরের কাজ নেই ([[DealAlerts]]); দেখার দেয়ালের ভিতরে, সবচেয়ে পুরনো আগে।
--}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::alert.stuck') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::alert.stuck')" :subtitle="__('crm::alert.stuck_note')" />
    </x-slot:header>

    <section data-boxed data-stuck-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::alert.total') }}</p>
            <p class="font-semibold tabular-nums" data-count>{{ $totals['count'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::alert.stale') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['stale'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::alert.no_next_step') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['no_next_step'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::alert.value') }}</p>
            <p class="font-semibold tabular-nums">{{ $fieldGuard->money($totals['value']) }}</p>
        </div>
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::alert.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::alert.deal') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::stage.stage') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::alert.salesperson') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::alert.days') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::alert.why') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::alert.value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr data-stuck-deal="{{ $row['deal']->document_no }}">
                            <td>
                                <a class="text-(--color-link) hover:underline" href="{{ route('sales.opportunity.show', $row['deal']->id) }}">
                                    {{ $row['deal']->document_no }} · {{ $row['deal']->title }}
                                </a>
                            </td>
                            <td>{{ $row['deal']->stage ? ($row['deal']->stage->name_bn ?: $row['deal']->stage->name_en) : '—' }}</td>
                            <td>{{ $row['deal']->salesperson?->name ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $row['days'] }}</td>
                            <td>
                                @if ($row['stale'])
                                    <x-ui.badge tone="danger">{{ __('crm::alert.stale') }}</x-ui.badge>
                                @endif
                                @if ($row['no_next_step'])
                                    <x-ui.badge tone="pending">{{ __('crm::alert.no_next_step') }}</x-ui.badge>
                                @endif
                            </td>
                            <td class="text-right tabular-nums">{{ $fieldGuard->money($row['deal']->estimated_value) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="mt-3">{{ $rows->links() }}</div>
        @endif
    </section>
</x-layouts.app>
