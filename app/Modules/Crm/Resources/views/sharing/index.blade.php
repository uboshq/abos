{{-- ⭐ CRM পঞ্চম ফাঁক ৩৮ — শেয়ারিং নিয়ম ([[SharingController]], [[SharingRules]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::sharing.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::sharing.title')" :subtitle="__('crm::sharing.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p data-sharing-totals class="mb-4 text-sm">{{ __('crm::sharing.totals', $totals) }}</p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rules->isEmpty())
            <x-ui.empty-state :message="__('crm::sharing.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::sharing.from') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::sharing.to') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::sharing.branch') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::sharing.access') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::sharing.state') }}</th>
                        <th scope="col" class="text-right"><span class="sr-only">{{ __('crm::sharing.toggle') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rules as $rule)
                        <tr data-sharing-rule="{{ $rule->public_id }}">
                            <td>{{ $rule->fromTeam?->name ?? '—' }}</td>
                            <td>{{ $rule->toTeam?->name ?? '—' }}</td>
                            <td>{{ $branchNames[$rule->branch_id] ?? '—' }}</td>
                            <td><x-ui.badge :tone="$rule->access === 'edit' ? 'pending' : 'info'">{{ __('crm::sharing.access_' . $rule->access) }}</x-ui.badge></td>
                            <td><x-ui.badge :tone="$rule->is_active ? 'success' : 'draft'">{{ $rule->is_active ? __('crm::sharing.on') : __('crm::sharing.off') }}</x-ui.badge></td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('crm.sharing.toggle', $rule->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ $rule->is_active ? __('crm::sharing.turn_off') : __('crm::sharing.turn_on') }}</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rules" />
        @endif
    </section>

    <form method="POST" action="{{ route('crm.sharing.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-4">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-4">{{ __('crm::sharing.new_rule') }}</h2>
        @if ($branches !== [])
            <x-ui.select name="branch_id" :label="__('crm::sharing.branch')" :options="$branches" :selected="old('branch_id')" required />
        @endif
        <x-ui.select name="from_territory_id" :label="__('crm::sharing.from')" :options="$teams" :selected="old('from_territory_id')" required />
        <x-ui.select name="to_territory_id" :label="__('crm::sharing.to')" :options="$teams" :selected="old('to_territory_id')" required />
        <x-ui.select name="access" :label="__('crm::sharing.access')" :options="['view' => __('crm::sharing.access_view'), 'edit' => __('crm::sharing.access_edit')]" :selected="old('access', 'view')" required />
        <p class="text-xs text-(--color-ink-muted) sm:col-span-2 xl:col-span-4">{{ __('crm::sharing.walls') }}</p>
        <div class="sm:col-span-2 xl:col-span-4">
            <x-ui.button type="submit" tone="primary">{{ __('crm::sharing.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
