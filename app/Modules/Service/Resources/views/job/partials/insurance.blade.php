{{-- ⭐ সার্ভিসের ফাঁক ১৫৮ — বিমা কোম্পানির দাবি (শুধু খাতা, বিলে হাত দেয় না) --}}
@php($claim = \App\Modules\Service\Models\InsuranceClaim::query()->where('job_card_id', $job->id)->first())
@if ($claim !== null || auth()->user()?->can('service.job.bill'))
    <details data-boxed data-insurance class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" {{ $claim ? 'open' : '' }}>
        <summary class="cursor-pointer font-semibold">{{ __('service::field.insurance_title') }}
            @if ($claim) · <x-ui.badge :tone="$claim->tone()">{{ __('service::field.insurance_state_is.'.$claim->state) }}</x-ui.badge> @endif
        </summary>
        @if ($claim)
            <p class="mt-2 text-sm" data-insurance-claim="{{ $claim->state }}">
                {{ $claim->insurer }} · {{ $claim->policy_no }}{{ $claim->claim_no ? ' · '.$claim->claim_no : '' }}
                · {{ __('service::field.insurance_claimed') }} {{ \App\Core\Support\Money::format((string) $claim->claimed_amount) }}
                {{ $claim->approved_amount !== null ? ' · '.__('service::field.insurance_approved').' '.\App\Core\Support\Money::format((string) $claim->approved_amount) : '' }}
                {{ $claim->excess !== null ? ' · '.__('service::field.insurance_excess').' '.\App\Core\Support\Money::format((string) $claim->excess) : '' }}
            </p>
        @endif
        @if (($claim === null || ! $claim->isFinal()) && auth()->user()?->can('service.job.bill'))
            <form method="POST" action="{{ route('service.job.insurance', ['job' => $job->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-4">
                @csrf
                <x-ui.field name="insurer" :label="__('service::field.insurance_insurer')" :value="old('insurer', $claim?->insurer)" required />
                <x-ui.field name="policy_no" :label="__('service::field.insurance_policy')" :value="old('policy_no', $claim?->policy_no)" required />
                <x-ui.field name="claim_no" :label="__('service::field.insurance_claim_no')" :value="old('claim_no', $claim?->claim_no)" />
                <x-ui.select name="state" :label="__('service::field.insurance_state')" required :selected="old('state', $claim?->state ?? 'filed')"
                    :options="collect(\App\Modules\Service\Models\InsuranceClaim::NEXT[$claim?->state ?? 'filed'] ?: ['filed'])->mapWithKeys(fn ($s) => [$s => __('service::field.insurance_state_is.'.$s)])->all()" />
                <x-ui.field name="claimed_amount" inputmode="decimal" :label="__('service::field.insurance_claimed')" :value="old('claimed_amount', $claim?->claimed_amount)" required />
                <x-ui.field name="approved_amount" inputmode="decimal" :label="__('service::field.insurance_approved')" :value="old('approved_amount', $claim?->approved_amount)" />
                <x-ui.field name="excess" inputmode="decimal" :label="__('service::field.insurance_excess')" :value="old('excess', $claim?->excess)" />
                <x-ui.field name="filed_on" type="date" :label="__('service::field.insurance_filed_on')" :value="old('filed_on', $claim?->filed_on?->toDateString() ?? now()->toDateString())" required />
                <div class="sm:col-span-3"><x-ui.field name="note" id="insurance_note" :label="__('service::field.note')" :value="old('note', $claim?->note)" /></div>
                <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.insurance_save') }}</x-ui.button></div>
            </form>
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.insurance_book_only') }}</p>
        @endif
    </details>
@endif
