{{-- ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনারদের ডিল রেজিস্ট্রেশন: অনুমোদন বা ফেরত ([[PartnerController::registrations()]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::partners.registrations') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::partners.registrations')" :subtitle="__('crm::partners.registrations_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif

    <nav class="mb-3 flex flex-wrap gap-3 text-sm" aria-label="{{ __('crm::partners.state') }}">
        <a href="{{ route('crm.partners.registrations') }}" @class(['underline', 'font-semibold' => $status === null])>{{ __('crm::partners.all') }}</a>
        @foreach (\App\Modules\Crm\Models\DealRegistration::STATUSES as $s)
            <a href="{{ route('crm.partners.registrations', ['status' => $s]) }}" @class(['underline', 'font-semibold' => $status === $s])>{{ __('crm::partners.status.' . $s) }}</a>
        @endforeach
        <a href="{{ route('crm.partners.index') }}" class="ms-auto underline">{{ __('crm::partners.title') }}</a>
    </nav>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p data-registrations-totals class="mb-2 text-sm">{{ __('crm::partners.reg_totals', $totals) }}</p>
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::partners.no_registrations')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::partners.prospect') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::partners.partner') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::partners.expected_value') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::partners.clash') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::partners.state') }}</th>
                        <th scope="col" class="text-left"><span class="sr-only">{{ __('crm::partners.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr data-registration="{{ $r->public_id }}">
                            <td>
                                {{ $r->prospect }}
                                <span class="block text-xs text-(--color-ink-muted)">{{ collect([$r->contact_person, $fieldGuard->phone($r->phone), $fieldGuard->email($r->email)])->filter()->implode(' · ') }}</span>
                                @if ($r->notes)<span class="block text-xs">{{ $r->notes }}</span>@endif
                            </td>
                            <td>{{ $r->partner?->name }}<span class="block text-xs text-(--color-ink-muted)">{{ $r->branch?->name() }} · {{ $r->created_at?->format('d M Y') }}</span></td>
                            <td class="text-right tabular-nums">{{ $fieldGuard->money($r->expected_value) }}@if ($r->expected_close)<span class="block text-xs text-(--color-ink-muted)">{{ $r->expected_close->format('d M Y') }}</span>@endif</td>
                            <td>@if ($r->clash)<x-ui.badge tone="danger">{{ __('crm::partners.clashes.' . $r->clash) }}</x-ui.badge>@endif</td>
                            <td>
                                <x-ui.badge :tone="$r->tone()">{{ __('crm::partners.status.' . $r->status) }}</x-ui.badge>
                                @if ($r->protected_until)<span class="block text-xs">{{ __('crm::partners.protected_until', ['date' => $r->protected_until->format('d M Y')]) }}</span>@endif
                                @if ($r->decided_at)<span class="block text-xs text-(--color-ink-muted)">{{ __('crm::partners.decided', ['who' => $r->decider?->name, 'when' => $r->decided_at->format('d M Y')]) }}</span>@endif
                                @if ($r->decision_note)<span class="block text-xs">{{ $r->decision_note }}</span>@endif
                            </td>
                            <td>
                                @if ($r->status === \App\Modules\Crm\Models\DealRegistration::PENDING)
                                    <form method="POST" action="{{ route('crm.partners.approve', $r->id) }}" class="mb-2 flex flex-wrap items-end gap-2">
                                        @csrf
                                        <x-ui.field name="note" :id="'approve-note-' . $r->id" :label="__('crm::partners.note')" />
                                        <x-ui.button type="submit" tone="primary">{{ __('crm::partners.approve') }}</x-ui.button>
                                    </form>
                                    <form method="POST" action="{{ route('crm.partners.reject', $r->id) }}" class="flex flex-wrap items-end gap-2">
                                        @csrf
                                        <x-ui.field name="note" :id="'reject-note-' . $r->id" :label="__('crm::partners.note')" :hint="__('crm::partners.note_reject_hint')" required />
                                        <x-ui.button type="submit">{{ __('crm::partners.reject') }}</x-ui.button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>
