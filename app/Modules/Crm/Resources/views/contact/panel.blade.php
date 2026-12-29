{{-- ⭐ CRM তৃতীয় ফাঁক ১১ — গ্রাহক বা লিডের মানুষেরা ([[CrmPanels]], [[Contacts]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    /* ⭐ চতুর্থ ফাঁক ২৮ — গাছ: বস আগে, অধীনেরা ভিতরে সরানো; কেনায় ভূমিকা সব সুযোগ মিলিয়ে */
    $contactDesk = app(\App\Modules\Crm\Services\Contacts::class);
    $tree = $contactDesk->tree($contacts);
    $buyingRoles = $contactDesk->rolesByContact($contacts);
@endphp
<section data-record-contacts class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 font-semibold">{{ __('crm::contact.panel_title') }}</h2>

    @if ($contacts->isEmpty())
        <x-ui.empty-state :message="__('crm::contact.panel_none')" />
    @else
        <table class="ui-list mb-3 w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::contact.name') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::contact.job_title') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::contact.phone') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::contact.email') }}</th>
                    @if ($canManage)
                        <th scope="col"><span class="sr-only">{{ __('crm::contact.actions') }}</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($tree as [$contact, $depth])
                    <tr data-contact-depth="{{ $depth }}">
                        <td>
                            <span class="block" style="padding-inline-start: {{ $depth * 1.25 }}rem">@if ($depth > 0)<span aria-hidden="true">└ </span>@endif{{ $contact->name }}@if ($contact->is_primary) <x-ui.badge>{{ __('crm::contact.primary') }}</x-ui.badge>@endif</span>
                            <span class="flex flex-wrap gap-1 text-xs" style="padding-inline-start: {{ $depth * 1.25 }}rem">
                                @if ($contact->influence)<x-ui.badge tone="info">{{ __('crm::contact.influence') }}: {{ __('crm::contact.influences.' . $contact->influence) }}</x-ui.badge>@endif
                                @if ($contact->attitude)<x-ui.badge :tone="match ($contact->attitude) { 'supporter' => 'success', 'opponent' => 'danger', default => 'draft' }">{{ __('crm::contact.attitudes.' . $contact->attitude) }}</x-ui.badge>@endif
                                @foreach ($buyingRoles[$contact->id] ?? [] as $role)<x-ui.badge tone="pending">{{ __('crm::contact.roles.' . $role) }}</x-ui.badge>@endforeach
                            </span>
                        </td>
                        <td>{{ $contact->job_title }}</td>
                        <td class="tabular-nums">{{ $fieldGuard->phone($contact->phone) }}</td>
                        <td>{{ $fieldGuard->email($contact->email) }}</td>
                        @if ($canManage)
                            <td class="flex gap-2">
                                <x-ui.button tone="secondary" :href="route('crm.contact.edit', $contact->id)">{{ __('crm::contact.edit') }}</x-ui.button>
                                <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('crm.contact.destroy', $contact->id) }}">
                                    @csrf
                                    @method('DELETE')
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
                    <td colspan="{{ $canManage ? 4 : 3 }}" class="tabular-nums">{{ $contacts->count() }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    @if ($canManage)
        <form method="POST" action="{{ route('crm.contact.store') }}" class="grid gap-2 sm:grid-cols-2">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="id" value="{{ $id }}">
            @include('crm::contact.fields', ['contact' => null, 'prefix' => 'contact-new-' . $type, 'bosses' => $contacts])
            <div class="sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('crm::contact.add') }}</x-ui.button>
            </div>
        </form>
    @endif
</section>
