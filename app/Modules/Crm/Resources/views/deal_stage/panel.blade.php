{{-- সুযোগের পাতায় ধাপের ইতিহাস ([[CrmPanels]], [[StageGates]]) — নতুন আগে --}}
<section data-stage-history class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 font-semibold">{{ __('crm::stage.history') }}</h2>
    @if ($stuck ?? null)
        <p data-deal-stuck class="mb-2 flex flex-wrap gap-2 text-sm">
            @if ($stuck['stale'])
                <x-ui.badge tone="danger">{{ __('crm::alert.stale_for', ['days' => $stuck['days']]) }}</x-ui.badge>
            @endif
            @if ($stuck['no_next_step'])
                <x-ui.badge tone="pending">{{ __('crm::alert.no_next_step') }}</x-ui.badge>
            @endif
        </p>
    @endif
    @if ($moves->isEmpty())
        <x-ui.empty-state :message="__('crm::stage.history_none')" />
    @else
        <table class="ui-list w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::stage.when') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::stage.from') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::stage.to') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::stage.days_in_from') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($moves as $move)
                    <tr>
                        <td class="tabular-nums">{{ $move->moved_at->format('d M Y, H:i') }}</td>
                        <td>{{ $move->fromStage ? ($move->fromStage->name_bn ?: $move->fromStage->name_en) : __('crm::stage.new') }}</td>
                        <td>{{ $move->toStage ? ($move->toStage->name_bn ?: $move->toStage->name_en) : '—' }}</td>
                        <td class="text-right tabular-nums">{{ $move->days_in_from ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
