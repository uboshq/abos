{{-- ⭐ S4 — ব্র্যান্ডে পাঠানো আর দাবি, জব কার্ডের পাতায় ([[RmaDesk]]) --}}
@php
    use App\Modules\Inventory\Models\RmaCase;
    use App\Modules\Service\Models\JobCard;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $warrantyJob = in_array($job->intake_kind, [JobCard::OWN_REPAIR, JobCard::OWN_RMA], true);
@endphp

@if ($warrantyJob)
<section data-boxed class="{{ $box }} mt-4">
    <h2 class="mb-2 font-semibold">{{ __('service::menu.rma') }} · {{ __('service::menu.warranty_claims') }}</h2>

    @if ($job->rma)
        <p class="text-sm">{{ __('service::field.rma_case') }}: <b>{{ $job->rma->case_no }}</b> · {{ $job->rma->sent_to_name }}
            · {{ __('service::field.sent_on') }} {{ $job->rma->sent_on?->format('d/m/Y') ?? '—' }}
            @if ($job->courier || $job->tracking_no) · {{ $job->courier }} {{ $job->tracking_no }} @endif
            @if ($job->expected_back_on) · {{ __('service::field.expected_back_on') }} {{ $job->expected_back_on->format('d/m/Y') }} @endif</p>
    @endif

    @can('rma', $job)
        @if ($job->rma_case_id === null && $job->under_warranty && ! $job->warranty_void && in_array($job->status, [JobCard::RECEIVED, JobCard::DIAGNOSING], true))
            <form method="POST" action="{{ route('service.job.rma.send', ['job' => $job->id]) }}" class="mt-2 grid gap-2 sm:grid-cols-3">
                @csrf
                <x-ui.select name="warehouse_id" :label="__('service::field.warehouse')" :options="$warehouses" placeholder="—" required />
                <x-ui.select name="sent_to_kind" :label="__('service::field.sent_to_kind')"
                             :options="collect(RmaCase::SENT_TO)->mapWithKeys(fn ($k) => [$k => __('service::field.sent_to_kind_is.'.$k)])->all()" required />
                <x-ui.field name="sent_to_name" :label="__('service::field.sent_to')" required />
                <x-ui.field name="courier" :label="__('service::field.courier')" />
                <x-ui.field name="tracking_no" :label="__('service::field.tracking_no')" />
                <x-ui.field name="expected_back_on" type="date" :label="__('service::field.expected_back_on')" />
                <div><x-ui.button type="submit" tone="primary">{{ __('service::field.send_rma') }}</x-ui.button></div>
            </form>
        @elseif ($job->status === JobCard::SENT_TO_BRAND)
            <form method="POST" action="{{ route('service.job.rma.back', ['job' => $job->id]) }}" class="mt-2 grid gap-2 sm:grid-cols-3">
                @csrf
                <x-ui.field name="note" id="rma_note" :label="__('service::field.note')" />
                <x-ui.field name="replacement" :label="__('service::field.replacement')" :hint="__('service::field.replacement_hint')" />
                <div class="self-end"><x-ui.button type="submit" tone="primary">{{ __('service::field.rma_back') }}</x-ui.button></div>
            </form>
        @endif

        <form method="POST" action="{{ route('service.job.claim', ['job' => $job->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-5">
            @csrf
            <x-ui.field name="claim_amount" type="number" numeric :label="__('service::field.claim_amount')" :value="$job->claim_amount" />
            <x-ui.select name="claim_state" :label="__('service::field.claim_state')" :selected="$job->claim_state ?? 'open'"
                         :options="collect(JobCard::CLAIM_STATES)->mapWithKeys(fn ($s) => [$s => __('service::field.claim_state_is.'.$s)])->all()" />
            <x-ui.field name="claim_received" type="number" numeric :label="__('service::field.claim_received')" :value="$job->claim_received" />
            <x-ui.field name="claim_note" :label="__('service::field.note')" :value="$job->claim_note" />
            <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.save_claim') }}</x-ui.button></div>
        </form>
    @endcan
</section>
@endif
