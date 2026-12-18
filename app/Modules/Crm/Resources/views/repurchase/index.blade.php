{{-- ⭐ CRM পঞ্চম ফাঁক ৩২ — আবার কেনার মনে করানো ([[RepurchaseController]], [[Repurchase]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::repurchase.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::repurchase.title')" :subtitle="__('crm::repurchase.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p data-repurchase-totals class="mb-4 text-sm">{{ __('crm::repurchase.totals', $totals) }}</p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rules->isEmpty())
            <x-ui.empty-state :message="__('crm::repurchase.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::repurchase.category') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::repurchase.days') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::repurchase.owner') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::repurchase.state') }}</th>
                        <th scope="col" class="text-right"><span class="sr-only">{{ __('crm::repurchase.toggle') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rules as $rule)
                        <tr data-repurchase-rule="{{ $rule->public_id }}">
                            <td>{{ $rule->category ? ($rule->category->name_bn ?: $rule->category->name_en) : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $rule->days }}</td>
                            <td>{{ $rule->owner?->name ?? '—' }}</td>
                            <td><x-ui.badge :tone="$rule->is_active ? 'success' : 'draft'">{{ $rule->is_active ? __('crm::repurchase.on') : __('crm::repurchase.off') }}</x-ui.badge></td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('crm.repurchase.toggle', $rule->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ $rule->is_active ? __('crm::repurchase.turn_off') : __('crm::repurchase.turn_on') }}</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rules" />
        @endif
    </section>

    <form method="POST" action="{{ route('crm.repurchase.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-4">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-4">{{ __('crm::repurchase.new_rule') }}</h2>
        @if ($branches !== [])
            <x-ui.select name="branch_id" :label="__('crm::repurchase.branch')" :options="$branches" :selected="old('branch_id')" required />
        @endif
        <x-ui.select name="category_id" :label="__('crm::repurchase.category')" :options="$categories" :selected="old('category_id')" required />
        <x-ui.field name="days" type="number" min="1" max="{{ \App\Modules\Crm\Services\Repurchase::MOST_DAYS }}" :label="__('crm::repurchase.days')" :value="old('days', 30)" required />
        <x-ui.select name="owner_user_id" :label="__('crm::repurchase.owner')" :options="$people" :selected="old('owner_user_id')" required />
        <p class="text-xs text-(--color-ink-muted) sm:col-span-2 xl:col-span-4">{{ __('crm::repurchase.no_sms') }}</p>
        <div class="sm:col-span-2 xl:col-span-4">
            <x-ui.button type="submit" tone="primary">{{ __('crm::repurchase.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
