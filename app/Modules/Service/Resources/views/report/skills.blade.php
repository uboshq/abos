{{-- ⭐ সার্ভিসের ফাঁক ২৫৬ — দক্ষতার ছক ([[OpsReportController::skills()]]) --}}
@php($tone = ['ok' => 'success', 'soon' => 'pending', 'expired' => 'danger'])
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.skills_matrix') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.skills_matrix')" :subtitle="__('service::field.skills_matrix_hint')" />

    <section data-boxed data-skills-matrix class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-grid w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.technician') }}</th>
                @foreach (\App\Modules\Service\Models\Technician::SKILLS as $s)<th class="text-center">{{ __('service::field.skill_is.'.$s) }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($grid as $row)
                    <tr class="border-t border-(--color-border)" data-skills-tech="{{ $row['technician']->id }}"><td>{{ $row['technician']->name() }}</td>
                        @foreach ($row['cells'] as $s => $state)
                            <td class="text-center" data-skill-cell="{{ $s }}:{{ $state }}">
                                @if ($state === 'none') — @else <x-ui.badge :tone="$tone[$state]">{{ __('service::field.skills_state.'.$state) }}</x-ui.badge> @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count(\App\Modules\Service\Models\Technician::SKILLS) + 1 }}" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td>{{ __('service::field.skills_able') }}</td>
                @foreach ($able as $s => $n)<td class="text-center tabular-nums" data-skill-able="{{ $s }}">{{ $n }}</td>@endforeach</tr></tfoot>
        </table>
        <x-ui.list-totals :rows="$grid" />
    </section>
</x-layouts.app>
