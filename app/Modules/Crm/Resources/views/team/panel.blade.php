{{-- ⭐ দ্বিতীয় ফাঁক ১০ — সুযোগের বা গ্রাহকের দল: কে, কোন ভূমিকায়, দেখা না লেখা ([[CrmPanels]], [[Teams]]) --}}
<section data-record-team class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-1 font-semibold">{{ __('crm::team.title') }}</h2>
    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::team.note_' . $type) }}</p>

    @if ($members->isEmpty())
        <x-ui.empty-state :message="__('crm::team.none')" />
    @else
        <table class="ui-list mb-3 w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::team.person') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::team.role') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::team.access_label') }}</th>
                    @if ($canArrange)
                        <th scope="col"><span class="sr-only">{{ __('crm::team.remove') }}</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($members as $member)
                    <tr>
                        <td>{{ $member->user?->name ?? '-' }}</td>
                        <td>{{ __('crm::team.roles.' . $member->role) }}</td>
                        <td>{{ __('crm::team.access.' . $member->access) }}</td>
                        @if ($canArrange)
                            <td>
                                <form method="POST" action="{{ route('crm.team.remove', $member->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="danger">{{ __('crm::team.remove') }}</x-ui.button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" class="text-left">{{ __('crm::team.total') }}</th>
                    <td colspan="{{ $canArrange ? 3 : 2 }}" class="tabular-nums">{{ $members->count() }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    @if ($canArrange)
        <form method="POST" action="{{ route('crm.team.add') }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="id" value="{{ $id }}">
            <x-ui.select name="user_id" :id="'team-user-' . $type" :label="__('crm::team.person')" :options="$people" required />
            <x-ui.select name="role" :id="'team-role-' . $type" :label="__('crm::team.role')"
                         :options="collect(\App\Modules\Crm\Models\TeamMember::ROLES)->mapWithKeys(fn ($r) => [$r => __('crm::team.roles.' . $r)])->all()" required />
            <x-ui.select name="access" :id="'team-access-' . $type" :label="__('crm::team.access_label')"
                         :options="collect(\App\Modules\Crm\Models\TeamMember::ACCESS)->mapWithKeys(fn ($a) => [$a => __('crm::team.access.' . $a)])->all()" selected="read" required />
            <x-ui.button type="submit" tone="primary">{{ __('crm::team.add') }}</x-ui.button>
        </form>
    @endif
</section>
