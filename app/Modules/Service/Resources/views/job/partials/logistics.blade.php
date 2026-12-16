{{-- ⭐ S6 — লোনার আর আনা-নেওয়া, জব কার্ডের পাতায় ([[JobLogistics]]) --}}
@php
    use App\Modules\Service\Models\JobCard;
    use App\Modules\Service\Models\Trip;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $out = $job->openLoaner();
@endphp

@if ($job->isOpen() || $job->contract_id || $job->loanerIssues->isNotEmpty() || $job->trips->isNotEmpty())
<section data-boxed class="{{ $box }} mt-4">
    <h2 class="mb-2 font-semibold">{{ __('service::field.logistics') }}</h2>

    {{-- ⭐ S6 — চুক্তিতে ঢাকা যন্ত্র --}}
    @if ($job->contract)
        <p class="mb-2 text-sm">{{ __('service::field.covered_by') }}:
            <a class="text-(--color-link) underline" href="{{ route('service.contract.show', ['contract' => $job->contract->id]) }}">{{ $job->contract->document_no }}</a>
            · {{ __('service::field.covers_is.'.$job->contract->covers) }} · {{ $job->contract->ends_on->format('d/m/Y') }}</p>
    @endif

    {{-- লোনার --}}
    @if ($out)
        <p class="text-sm">{{ __('service::field.loaner_out') }}: <b>{{ $out->loaner?->name }}</b>@if ($out->loaner?->imei) · {{ $out->loaner->imei }}@endif
            · {{ $out->issued_at->format('d/m/Y') }} · {{ __('service::field.deposit') }} ৳{{ \App\Core\Support\Money::format((string) $out->deposit_amount) }}</p>
        @can('logistics', $job)
            <form method="POST" action="{{ route('service.job.loaner.back', ['job' => $job->id]) }}" class="mt-2 grid gap-2 sm:grid-cols-3">
                @csrf
                <x-ui.field name="return_note" :label="__('service::field.note')" />
                <label class="flex min-h-(--spacing-touch) items-center gap-2 self-end text-sm"><input type="checkbox" name="damaged" value="1" class="size-4"> {{ __('service::field.loaner_damaged') }}</label>
                <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.loaner_take_back') }}</x-ui.button></div>
            </form>
        @endcan
    @elseif ($job->isOpen() && $job->status !== JobCard::READY)
        @can('logistics', $job)
            @if ($availableLoaners !== [])
                <form method="POST" action="{{ route('service.job.loaner.lend', ['job' => $job->id]) }}" class="grid gap-2 sm:grid-cols-3">
                    @csrf
                    <x-ui.select name="loaner_id" :label="__('service::field.loaner')" :options="$availableLoaners" placeholder="—" required />
                    <x-ui.field name="deposit_amount" type="number" numeric :label="__('service::field.deposit')" :hint="__('service::field.deposit_hint')" />
                    <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.loaner_lend') }}</x-ui.button></div>
                </form>
            @else
                <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.no_loaner_free') }}</p>
            @endif
        @endcan
    @endif

    {{-- আনা-নেওয়া --}}
    @if ($job->trips->isNotEmpty())
        <ul class="mt-3 grid gap-1 text-sm">
            @foreach ($job->trips as $t)
                <li>{{ __('service::field.trip_kind_is.'.$t->kind) }} · {{ $t->scheduled_on->format('d/m/Y') }}@if ($t->slot) {{ $t->slot }}@endif
                    · {{ $t->address }}@if ($t->rider) · {{ $t->rider }}@endif
                    @if (bccomp((string) $t->fee, '0', 4) > 0) · ৳{{ \App\Core\Support\Money::format((string) $t->fee) }}@endif
                    · <x-ui.badge :tone="$t->state === Trip::DONE ? 'success' : ($t->state === Trip::PLANNED ? 'pending' : 'danger')">{{ __('service::field.trip_state_is.'.$t->state) }}</x-ui.badge></li>
            @endforeach
        </ul>
    @endif

    @can('logistics', $job)
        @php($kind = $job->status === JobCard::RECEIVED ? Trip::PICKUP : ($job->status === JobCard::READY ? Trip::DROP : null))
        @if ($kind)
            <form method="POST" action="{{ route('service.job.trip', ['job' => $job->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-4">
                @csrf
                <input type="hidden" name="kind" value="{{ $kind }}">
                <div class="sm:col-span-2"><x-ui.field name="address" :label="__('service::field.trip_kind_is.'.$kind).' — '.__('service::field.address')" required /></div>
                <x-ui.field name="contact_phone" type="tel" :label="__('service::field.customer_phone')" :value="$job->customer_phone" />
                <x-ui.field name="scheduled_on" type="date" :label="__('service::field.trip_on')" :value="today()->toDateString()" required />
                <x-ui.field name="slot" :label="__('service::field.slot')" />
                <x-ui.field name="rider" :label="__('service::field.rider')" />
                <x-ui.field name="fee" type="number" numeric :label="__('service::field.trip_fee')" />
                <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.plan_trip') }}</x-ui.button></div>
            </form>
        @endif
    @endcan
</section>
@endif
