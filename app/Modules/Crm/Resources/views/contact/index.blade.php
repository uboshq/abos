{{-- ⭐ CRM তৃতীয় ফাঁক ১১ — সব মানুষ, দেখার দেয়ালের ভিতরে ([[ContactController]], [[Contacts]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::contact.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::contact.title')" :subtitle="__('crm::contact.title_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <section data-boxed data-contact-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::contact.total') }}</p><p class="font-semibold tabular-nums">{{ $totals['all'] }}</p></div>
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::contact.total_primary') }}</p><p class="font-semibold tabular-nums">{{ $totals['primary'] }}</p></div>
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::contact.total_email') }}</p><p class="font-semibold tabular-nums">{{ $totals['with_email'] }}</p></div>
    </section>

    {{-- ⓘ খোঁজা শেয়ার্ড টুলবারের ঘরে (ToolbarTest; look19, ১৯ ডিসেম্বর ২০২৬) — `q` একই, টুলবার পাতার GET ফর্মের ভেতরে (টাইপ করলে ফর্মটাই জমা) --}}
    <div class="mb-4"><form method="GET" action="{{ route('crm.contact.index') }}"><x-ui.toolbar :search-placeholder="__('crm::contact.search')" :filter="false" :export="false" :share="false" :print="false" :refresh="false" :density="false" /></form></div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($contacts->isEmpty())
            <x-ui.empty-state :message="__('crm::contact.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::contact.name') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::contact.job_title') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::contact.phone') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::contact.email') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::contact.of') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($contacts as $contact)
                        <tr data-contact="{{ $contact->public_id }}">
                            <td>{{ $contact->name }}@if ($contact->is_primary) <x-ui.badge>{{ __('crm::contact.primary') }}</x-ui.badge>@endif</td>
                            <td>{{ $contact->job_title }}</td>
                            <td class="tabular-nums">{{ $fieldGuard->phone($contact->phone) }}</td>
                            <td>{{ $fieldGuard->email($contact->email) }}</td>
                            <td>
                                @if ($contact->customer_id !== null)
                                    <a class="text-(--color-link) underline" href="{{ route('customer.show', $contact->customer_id) }}">{{ $contact->customer?->name() }}</a>
                                @else
                                    <a class="text-(--color-link) underline" href="{{ route('sales.lead.show', $contact->lead_id) }}">{{ $contact->lead?->document_no }} · {{ $contact->lead?->name }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$contacts" />
        @endif
    </section>
</x-layouts.app>
