{{-- ⭐ একটা বণ্টন-নিয়ম — নিয়ম আর সদস্য (পালার ক্রম, সীমা) ([[AssignmentController]], [[AssignmentRules]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $rule->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$rule->name" :subtitle="__('crm::assignment.title')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p class="mb-4 text-sm"><a class="text-(--color-link) underline" href="{{ route('crm.assignment.index') }}">{{ __('crm::assignment.back') }}</a></p>

    <form method="POST" action="{{ route('crm.assignment.update', $rule->public_id) }}" data-boxed
          class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::assignment.rule') }}</h2>
        @include('crm::assignment._rule-fields', ['rule' => $rule])
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('crm::assignment.save') }}</x-ui.button>
        </div>
    </form>

    <form method="POST" action="{{ route('crm.assignment.members', $rule->public_id) }}" data-boxed data-assignment-members
          class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @csrf
        <h2 class="mb-2 text-sm font-semibold">{{ __('crm::assignment.members') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::assignment.members_note') }}</p>
        @if ($rule->members->isEmpty())
            <x-ui.empty-state :message="__('crm::assignment.no_members')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::assignment.person') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::assignment.turn') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::assignment.max_open') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::assignment.open_now') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::assignment.keep') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rule->members as $i => $m)
                        <tr data-assignment-member="{{ $m->user_id }}">
                            <td>
                                <input type="hidden" name="members[{{ $i }}][user_id]" value="{{ $m->user_id }}">
                                {{ $m->user?->name ?? '—' }}
                            </td>
                            <td><input type="number" min="0" max="9999" name="members[{{ $i }}][sort_order]" value="{{ $m->sort_order }}" aria-label="{{ __('crm::assignment.turn') }} — {{ $m->user?->name }}"></td>
                            <td><input type="number" min="1" max="9999" name="members[{{ $i }}][max_open]" value="{{ $m->max_open }}" placeholder="{{ __('crm::assignment.no_limit') }}" aria-label="{{ __('crm::assignment.max_open') }} — {{ $m->user?->name }}"></td>
                            <td class="text-right tabular-nums">{{ $open[$m->user_id] ?? 0 }}</td>
                            <td>
                                <input type="hidden" name="members[{{ $i }}][keep]" value="0">
                                <input type="checkbox" name="members[{{ $i }}][keep]" value="1" checked aria-label="{{ __('crm::assignment.keep') }} — {{ $m->user?->name }}">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <div class="mt-3 flex flex-wrap items-end gap-2">
            <x-ui.select name="add_user_id" :label="__('crm::assignment.add_person')" :options="array_diff_key($people, array_flip($rule->members->pluck('user_id')->all()))" :placeholder="__('crm::assignment.nobody')" />
            <x-ui.button type="submit" tone="primary">{{ __('crm::assignment.save_members') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
