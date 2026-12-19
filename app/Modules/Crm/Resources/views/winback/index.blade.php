{{-- ⭐ CRM পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানো ([[WinBackController]], [[WinBack]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::winback.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::winback.title')" :subtitle="__('crm::winback.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p data-winback-totals class="mb-4 text-sm">{{ __('crm::winback.totals', $totals) }}</p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rules->isEmpty())
            <x-ui.empty-state :message="__('crm::winback.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::winback.branch') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::winback.reason') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::winback.days') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::winback.state') }}</th>
                        <th scope="col" class="text-right"><span class="sr-only">{{ __('crm::winback.toggle') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rules as $rule)
                        <tr data-winback-rule="{{ $rule->public_id }}">
                            <td>{{ $branchNames[$rule->branch_id] ?? '—' }}</td>
                            <td>{{ $rule->reason ?? __('crm::winback.any_reason') }}</td>
                            <td class="text-right tabular-nums">{{ $rule->days }}</td>
                            <td><x-ui.badge :tone="$rule->is_active ? 'success' : 'draft'">{{ $rule->is_active ? __('crm::winback.on') : __('crm::winback.off') }}</x-ui.badge></td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('crm.winback.toggle', $rule->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ $rule->is_active ? __('crm::winback.turn_off') : __('crm::winback.turn_on') }}</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rules" />
        @endif
    </section>

    <form method="POST" action="{{ route('crm.winback.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::winback.new_rule') }}</h2>
        @if ($branches !== [])
            <x-ui.select name="branch_id" :label="__('crm::winback.branch')" :options="$branches" :selected="old('branch_id')" required />
        @endif
        <x-ui.field name="reason" :label="__('crm::winback.reason_word')" :value="old('reason')" />
        <x-ui.field name="days" type="number" min="1" max="{{ \App\Modules\Crm\Services\WinBack::MOST_DAYS }}" :label="__('crm::winback.days')" :value="old('days', 90)" required />
        <p class="text-xs text-(--color-ink-muted) sm:col-span-2 xl:col-span-3">{{ __('crm::winback.no_message') }}</p>
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('crm::winback.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
