{{-- ⭐ লিড বণ্টনের নিয়ম — তালিকা আর নতুন নিয়ম ([[AssignmentController]], [[LeadAssignment]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::assignment.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::assignment.title')" :subtitle="__('crm::assignment.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p data-assignment-totals class="mb-4 text-sm">{{ __('crm::assignment.totals', $totals) }}</p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rules->isEmpty())
            <x-ui.empty-state :message="__('crm::assignment.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-right">{{ __('crm::assignment.sort_order') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::assignment.name') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::assignment.method') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::assignment.source') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::assignment.members') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::assignment.state') }}</th>
                        <th scope="col" class="text-right"><span class="sr-only">{{ __('crm::assignment.toggle') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rules as $rule)
                        <tr data-assignment-rule="{{ $rule->public_id }}">
                            <td class="text-right tabular-nums">{{ $rule->sort_order }}</td>
                            <td><a class="text-(--color-link) underline" href="{{ route('crm.assignment.edit', $rule->public_id) }}">{{ $rule->name }}</a></td>
                            <td>{{ $methods[$rule->method] ?? $rule->method }}</td>
                            <td>{{ $rule->source ? ($sources[$rule->source] ?? $rule->source) : __('crm::assignment.any_source') }}</td>
                            <td class="text-right tabular-nums">{{ $rule->members_count }}</td>
                            <td><x-ui.badge :tone="$rule->is_active ? 'success' : 'draft'">{{ $rule->is_active ? __('crm::assignment.on') : __('crm::assignment.off') }}</x-ui.badge></td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('crm.assignment.toggle', $rule->public_id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ $rule->is_active ? __('crm::assignment.turn_off') : __('crm::assignment.turn_on') }}</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rules" />
        @endif
    </section>

    <form method="POST" action="{{ route('crm.assignment.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::assignment.new_rule') }}</h2>
        @include('crm::assignment._rule-fields', ['rule' => null])
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('crm::assignment.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
