{{-- ⭐ CRM তৃতীয় ফাঁক ১১ — সুযোগে কে কোন ভূমিকায় (SF Opportunity Contact Roles; [[Contacts::setRole()]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<section data-deal-contacts class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-1 font-semibold">{{ __('crm::contact.deal_title') }}</h2>
    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::contact.deal_note') }}</p>

    @if ($roles->isEmpty())
        <x-ui.empty-state :message="__('crm::contact.deal_none')" />
    @else
        <table class="ui-list mb-3 w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::contact.name') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::contact.role') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::contact.phone') }}</th>
                    @if ($canEdit)
                        <th scope="col"><span class="sr-only">{{ __('crm::contact.remove') }}</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($roles as $row)
                    <tr>
                        <td>{{ $row->contact?->name }} @if ($row->contact?->job_title)<span class="text-(--color-ink-muted)">· {{ $row->contact->job_title }}</span>@endif
                            @if ($row->is_primary) <x-ui.badge>{{ __('crm::contact.primary') }}</x-ui.badge>@endif</td>
                        <td>{{ __('crm::contact.roles.' . $row->role) }}</td>
                        <td class="tabular-nums">{{ $fieldGuard->phone($row->contact?->phone) }}</td>
                        @if ($canEdit)
                            <td>
                                <form method="POST" action="{{ route('crm.contact.role.drop', [$deal->id, $row->id]) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="danger">{{ __('crm::contact.remove') }}</x-ui.button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" class="text-left">{{ __('crm::contact.total') }}</th>
                    <td colspan="{{ $canEdit ? 3 : 2 }}" class="tabular-nums">{{ $roles->count() }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    @if ($canEdit && $people->isNotEmpty())
        <form method="POST" action="{{ route('crm.contact.role', $deal->id) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <x-ui.select name="contact_id" id="deal-contact" :label="__('crm::contact.name')" :options="$people->mapWithKeys(fn ($c) => [$c->id => $c->name . ($c->job_title ? ' · ' . $c->job_title : '')])->all()" required />
            <x-ui.select name="role" id="deal-contact-role" :label="__('crm::contact.role')"
                         :options="collect(\App\Modules\Crm\Models\DealContact::ROLES)->mapWithKeys(fn ($r) => [$r => __('crm::contact.roles.' . $r)])->all()" required />
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="is_primary" value="0">
                <input type="checkbox" name="is_primary" value="1" class="size-4">
                {{ __('crm::contact.make_primary') }}
            </label>
            <x-ui.button type="submit" tone="primary">{{ __('crm::contact.give_role') }}</x-ui.button>
        </form>
    @elseif ($canEdit)
        <p class="text-sm text-(--color-ink-muted)">{{ __('crm::contact.deal_add_first') }}</p>
    @endif
</section>
