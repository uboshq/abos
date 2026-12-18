{{-- অভিযোগ-ডেস্কের নিয়ম — সদস্য, দক্ষতা, ভার, দেরির ঘণ্টা ([[DeskSetupController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::deskset.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::deskset.title')" :subtitle="__('crm::deskset.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('crm::deskset.members') }}</h2>
        <table class="ui-list w-full text-sm" data-members>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::deskset.person') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::deskset.skills') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::deskset.open_now') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::deskset.capacity') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::deskset.lead') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::deskset.state') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($members as $m)
                    <tr>
                        <td>{{ $names[$m->user_id] ?? '#' . $m->user_id }}</td>
                        <td>
                            @forelse ((array) $m->skills as $skill)
                                <x-ui.badge tone="info">{{ $skill }}</x-ui.badge>
                            @empty
                                <span class="text-(--color-ink-muted)">{{ __('crm::deskset.any_kind') }}</span>
                            @endforelse
                        </td>
                        <td class="text-right tabular-nums">{{ $load[$m->user_id] ?? 0 }}</td>
                        <td class="text-right tabular-nums">{{ $m->capacity }}</td>
                        <td>{{ $m->lead_user_id ? ($names[$m->lead_user_id] ?? '#' . $m->lead_user_id) : '-' }}</td>
                        <td>
                            @if ($m->is_active)
                                <x-ui.badge tone="success">{{ __('crm::deskset.on') }}</x-ui.badge>
                            @else
                                <x-ui.badge tone="draft">{{ __('crm::deskset.off') }}</x-ui.badge>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-(--color-ink-muted)">{{ __('crm::deskset.no_members') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <form method="POST" action="{{ route('crm.desk.member') }}" data-boxed
          class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::deskset.member_form') }}</h2>
        <x-ui.select name="user_id" :label="__('crm::deskset.person')" :options="$workers" :selected="old('user_id')" required />
        <x-ui.select name="lead_user_id" :label="__('crm::deskset.lead')" :options="$workers" :placeholder="__('crm::deskset.no_lead')" :selected="old('lead_user_id')" />
        <x-ui.field name="capacity" type="number" min="1" max="500" :label="__('crm::deskset.capacity')" :value="old('capacity', 10)" />
        <div class="sm:col-span-2">
            <x-ui.field name="skills" :label="__('crm::deskset.skills')" :value="old('skills')" />
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('crm::deskset.skills_help') }}
                @if ($categories !== [])
                    {{ __('crm::deskset.kinds_seen') }} {{ implode(', ', $categories) }}
                @endif
            </p>
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))>
            {{ __('crm::deskset.takes_tickets') }}
        </label>
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
        </div>
    </form>

    <form method="POST" action="{{ route('crm.desk.settings') }}" data-boxed
          class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-3">{{ __('crm::deskset.rules') }}</h2>
        <x-ui.field name="skill_wait_minutes" type="number" min="0" max="1440" :label="__('crm::deskset.skill_wait_minutes')" :value="old('skill_wait_minutes', $settings?->skill_wait_minutes ?? 30)" />
        <x-ui.field name="warn_percent" type="number" min="0" max="99" :label="__('crm::deskset.warn_percent')" :value="old('warn_percent', $settings?->warn_percent ?? 75)" />
        <x-ui.select name="supervisor_user_id" :label="__('crm::deskset.supervisor')" :options="$workers" :placeholder="__('crm::deskset.no_lead')" :selected="old('supervisor_user_id', $settings?->supervisor_user_id)" />
        {{-- ⭐ পঞ্চম ফাঁক ৩৬ — রাগ বাড়লে সতর্কতা ([[AngerWatch]]) --}}
        <x-ui.field name="anger_repeat_count" type="number" min="0" max="50" :label="__('crm::deskset.anger_repeat_count')" :value="old('anger_repeat_count', $settings?->anger_repeat_count ?? 0)" />
        <x-ui.field name="anger_repeat_days" type="number" min="1" max="30" :label="__('crm::deskset.anger_repeat_days')" :value="old('anger_repeat_days', $settings?->anger_repeat_days ?? 2)" />
        <x-ui.field name="anger_words" :label="__('crm::deskset.anger_words')" :value="old('anger_words', $settings?->anger_words)" />
        <div class="sm:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
        </div>
    </form>

    <form method="POST" action="{{ route('crm.desk.hours') }}" data-boxed
          class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @csrf
        <h2 class="mb-2 text-sm font-semibold">{{ __('crm::deskset.hours') }}</h2>
        <table class="ui-list w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::desk.priority_label') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::deskset.first_hours') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::deskset.resolve_hours') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($priorities as $p)
                    <tr>
                        <td>{{ __('crm::desk.priority.' . $p) }}</td>
                        <td><input type="number" min="1" max="8760" name="first[{{ $p }}]" value="{{ old('first.' . $p, $hours[$p][0]) }}"
                                   aria-label="{{ __('crm::deskset.first_hours') }}" class="w-24 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 tabular-nums"></td>
                        <td><input type="number" min="1" max="8760" name="resolve[{{ $p }}]" value="{{ old('resolve.' . $p, $hours[$p][1]) }}"
                                   aria-label="{{ __('crm::deskset.resolve_hours') }}" class="w-24 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 tabular-nums"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="mt-3">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
