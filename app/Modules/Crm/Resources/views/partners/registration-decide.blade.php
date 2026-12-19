{{-- ⓘ অপেক্ষার রেজিস্ট্রেশনে অনুমোদন বা ফেরত — নোট লিখে সারিতেই ([[PartnerController::approve()]]) --}}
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
