{{-- ⭐ CRM তৃতীয় ফাঁক ১১ — গ্রাহক বা লিডের মানুষেরা ([[CrmPanels]], [[Contacts]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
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
                @foreach ($contacts as $contact)
                    <tr>
                        <td>{{ $contact->name }}@if ($contact->is_primary) <x-ui.badge>{{ __('crm::contact.primary') }}</x-ui.badge>@endif</td>
                        <td>{{ $contact->job_title }}</td>
                        <td class="tabular-nums">{{ $fieldGuard->phone($contact->phone) }}</td>
                        <td>{{ $fieldGuard->email($contact->email) }}</td>
                        @if ($canManage)
                            <td class="flex gap-2">
                                <x-ui.button tone="secondary" :href="route('crm.contact.edit', $contact->id)">{{ __('crm::contact.edit') }}</x-ui.button>
                                <form method="POST" action="{{ route('crm.contact.destroy', $contact->id) }}">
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
            @include('crm::contact.fields', ['contact' => null, 'prefix' => 'contact-new-' . $type])
            <div class="sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('crm::contact.add') }}</x-ui.button>
            </div>
        </form>
    @endif
</section>
