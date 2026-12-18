{{--
    ধাপের শর্ত — কোন ধাপে ঢুকতে কোন ঘর ভরা চাই ([[StageGates]])। হারানো ধাপে কারণ সবসময় লাগে (বিক্রয়ের নিজের নিয়ম)।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::stage.rules') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::stage.rules')" :subtitle="__('crm::stage.rules_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.deal_stage.save') }}" class="space-y-4">
        @csrf
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($stages->isEmpty())
                <x-ui.empty-state :message="__('crm::stage.no_stages')" />
            @else
                <table class="ui-grid w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-left">{{ __('crm::stage.stage') }}</th>
                            @foreach ($fields as $field => $label)
                                <th scope="col" class="text-center">{{ __($label) }}</th>
                            @endforeach
                            <th scope="col" class="text-center">{{ __('crm::alert.stale_days') }}</th>
                            <th scope="col" class="text-center">{{ __('crm::alert.needs_next_step') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($stages as $stage)
                            <tr data-stage="{{ $stage->code }}">
                                <th scope="row" class="text-left font-medium">
                                    {{ $stage->name_bn ?: $stage->name_en }}
                                    @if ($stage->is_lost)
                                        <span class="block text-2xs text-(--color-ink-muted)">{{ __('crm::stage.lost_needs_reason') }}</span>
                                    @endif
                                </th>
                                @foreach ($fields as $field => $label)
                                    <td class="text-center">
                                        <input type="checkbox" name="rule[{{ $stage->id }}][]" value="{{ $field }}"
                                               aria-label="{{ ($stage->name_bn ?: $stage->name_en) . ' · ' . __($label) }}"
                                               @checked(in_array($field, old('rule.' . $stage->id, ($rules[$stage->id] ?? collect())->all()), true))>
                                    </td>
                                @endforeach
                                @if ($stage->is_won || $stage->is_lost)
                                    <td class="text-center text-(--color-ink-muted)">—</td>
                                    <td class="text-center text-(--color-ink-muted)">—</td>
                                @else
                                    <td class="text-center">
                                        <input type="number" min="0" max="999" step="1" name="limit[{{ $stage->id }}][days]"
                                               class="w-20 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm"
                                               aria-label="{{ ($stage->name_bn ?: $stage->name_en) . ' · ' . __('crm::alert.stale_days') }}"
                                               value="{{ old('limit.' . $stage->id . '.days', $limits[$stage->id]->stale_days ?? 0) }}">
                                    </td>
                                    <td class="text-center">
                                        <input type="hidden" name="limit[{{ $stage->id }}][next]" value="0">
                                        <input type="checkbox" name="limit[{{ $stage->id }}][next]" value="1"
                                               aria-label="{{ ($stage->name_bn ?: $stage->name_en) . ' · ' . __('crm::alert.needs_next_step') }}"
                                               @checked((bool) old('limit.' . $stage->id . '.next', $limits[$stage->id]->needs_next_step ?? false))>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.deal_stage.win_loss')">{{ __('crm::stage.win_loss') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
