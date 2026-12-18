{{-- ⭐ S6 — লোনার আর আনা-নেওয়া, জব কার্ডের পাতায় ([[JobLogistics]]) --}}
@php
    use App\Modules\Service\Models\JobCard;
    use App\Modules\Service\Models\FieldVisit;
    use App\Modules\Service\Models\Trip;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $out = $job->openLoaner();
@endphp

@if ($job->isOpen() || $job->contract_id || $job->loanerIssues->isNotEmpty() || $job->trips->isNotEmpty() || $job->fieldVisits->isNotEmpty())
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
            <form method="POST" action="{{ route('service.job.loaner.back', ['job' => $job->id]) }}" class="mt-2 grid gap-2 sm:grid-cols-4">
                @csrf
                <x-ui.field name="return_note" :label="__('service::field.note')" />
                @if ($out->deposit_voucher_id)
                    <x-ui.field name="kept_amount" type="number" numeric :label="__('service::field.deposit_kept')" :hint="__('service::field.deposit_kept_amount_hint')" />
                @endif
                <label class="flex min-h-(--spacing-touch) items-center gap-2 self-end text-sm"><input type="checkbox" name="damaged" value="1" class="size-4"> {{ __('service::field.loaner_damaged') }}@if ($out->deposit_voucher_id) <span class="text-(--color-ink-muted)">({{ __('service::field.deposit_kept_hint') }})</span>@endif</label>
                <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.loaner_take_back') }}</x-ui.button></div>
            </form>
        @endcan
    @elseif ($job->isOpen() && $job->status !== JobCard::READY)
        @can('logistics', $job)
            @if ($availableLoaners !== [])
                <form method="POST" action="{{ route('service.job.loaner.lend', ['job' => $job->id]) }}" class="grid gap-2 sm:grid-cols-4">
                    @csrf
                    <x-ui.select name="loaner_id" :label="__('service::field.loaner')" :options="$availableLoaners" placeholder="—" required />
                    <x-ui.field name="deposit_amount" type="number" numeric :label="__('service::field.deposit')" :hint="__('service::field.deposit_hint')" />
                    {{-- ⭐ ফাঁক ৪৯ — জামানত কোন টাকার খাতে এল (খাতায় ২১৫৬ গ্রাহকের জামানত) --}}
                    <x-ui.select name="money_account_id" :label="__('service::field.deposit_account')" :options="$moneyAccounts ?? []" placeholder="—" />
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

    {{-- ⭐ S6 ধাপ ৩ — মাঠের সেবা: সাইটে যাওয়া --}}
    @if ($job->fieldVisits->isNotEmpty())
        <h3 class="mt-4 text-sm font-semibold">{{ __('service::field.site_visits') }}</h3>
        <ul class="mt-1 grid gap-1 text-sm">
            @foreach ($job->fieldVisits as $v)
                <li><a class="text-(--color-link) hover:underline" href="{{ route('service.field.show', ['visit' => $v->id]) }}">{{ $v->scheduled_at->format('d/m/Y H:i') }}</a>
                    · {{ $v->technician?->name() }} · {{ $v->address }}
                    @if ($v->surcharge_reason) · <span data-visit-surcharge>{{ __('service::field.surcharge_is.'.$v->surcharge_reason) }} ৳{{ \App\Core\Support\Money::format((string) $v->surcharge) }}</span> @endif
                    · <x-ui.badge :tone="$v->state === FieldVisit::DONE ? 'success' : ($v->isOpen() ? 'pending' : 'danger')">{{ __('service::field.field_state_is.'.$v->state) }}</x-ui.badge></li>
            @endforeach
        </ul>
    @endif
    @if ($job->isOpen())
        @can('create', FieldVisit::class)
            <form method="POST" action="{{ route('service.field.schedule', ['job' => $job->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-4">
                @csrf
                {{-- ⭐ ফাঁক ৩১২ — যন্ত্রের কাজ হলে তার ঠিকানা আর এলাকার টেকনিশিয়ান আগে থেকে (কাজের নিজের টেকনিশিয়ান থাকলে সেটাই; ফাঁক ৩৫৯ — নইলে যন্ত্রের পছন্দের জন) --}}
                <div class="sm:col-span-2"><x-ui.field name="address" id="visit_address" :label="__('service::field.visit_book').' — '.__('service::field.address')" :value="old('address', $job->equipment?->location)" required /></div>
                <x-ui.field name="contact_phone" id="visit_phone" type="tel" :label="__('service::field.customer_phone')" :value="$job->customer_phone" />
                <x-ui.select name="technician_id" id="visit_technician" :label="__('service::field.technician')" :options="$technicians" :selected="$job->technician_id ?? $job->equipment?->preferred_technician_id ?? \App\Modules\Service\Models\AreaTechnician::for($job->equipment?->area)" placeholder="—" required />
                <x-ui.select name="helper_technician_id" id="visit_helper" :label="__('service::field.visit_helper')" :options="$technicians" placeholder="—" />{{-- ⭐ ফাঁক ৩২৯ --}}
                <x-ui.field name="scheduled_at" type="datetime-local" :label="__('service::field.visit_at')" required />
                <x-ui.field name="duration_minutes" type="number" :label="__('service::field.visit_minutes')" value="60" />
                <x-ui.field name="purpose" id="visit_purpose" :label="__('service::field.visit_purpose')" />
                <label class="flex min-h-(--spacing-touch) items-center gap-2 self-end text-sm"><input type="checkbox" name="emergency" value="1" class="size-4"> {{ __('service::field.visit_emergency') }}</label>
                <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.visit_book') }}</x-ui.button></div>
            </form>
        @endcan
    @endif
</section>
@endif
