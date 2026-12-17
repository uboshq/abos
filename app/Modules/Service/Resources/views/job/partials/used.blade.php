{{-- ⭐ সার্ভিসের ফাঁক ১৪ — কোটেশনের যন্ত্রাংশ বনাম সত্যিই লাগা ([[JobBilling::recordUse()]]); বিল আর ওয়ারেন্টির মাল-খরচ সেই অনুযায়ী --}}
@php($partLines = $job->lines->where('kind', \App\Modules\Service\Models\QuoteLine::PART)->values())
@if ($partLines->isNotEmpty() && in_array($job->status, [\App\Modules\Service\Models\JobCard::IN_REPAIR, \App\Modules\Service\Models\JobCard::QC, \App\Modules\Service\Models\JobCard::READY, \App\Modules\Service\Models\JobCard::DELIVERED], true))
<section data-parts-used class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 font-semibold">{{ __('service::field.parts_used') }}</h2>
    <form method="POST" action="{{ route('service.job.used', ['job' => $job->id]) }}" class="grid gap-2">
        @csrf
        <ul class="ui-list text-sm">
            @foreach ($partLines as $line)
                <li class="flex flex-wrap items-center gap-2">
                    <span class="grow">{{ $line->description }} · {{ __('service::field.quoted_qty') }} {{ rtrim(rtrim((string) $line->qty, '0'), '.') }}</span>
                    @if ($line->used_qty !== null && bccomp((string) $line->used_qty, (string) $line->qty, 4) !== 0)
                        <x-ui.badge tone="pending">{{ __('service::field.used_differs') }}</x-ui.badge>
                    @endif
                    <label class="flex items-center gap-1">{{ __('service::field.used_qty') }}
                        <input type="number" step="any" min="0" max="{{ (string) $line->qty }}" name="used[{{ $line->id }}]" value="{{ $line->used_qty === null ? '' : rtrim(rtrim((string) $line->used_qty, '0'), '.') }}"
                            placeholder="{{ rtrim(rtrim((string) $line->qty, '0'), '.') }}" class="w-20 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1"
                            @disabled($job->sales_invoice_id !== null || $job->parts_issued_at !== null || $job->status === \App\Modules\Service\Models\JobCard::DELIVERED)>
                    </label>
                    {{-- ⭐ ফাঁক ৪২ — পুরনো যন্ত্রাংশ --}}
                    <label class="flex items-center gap-1" data-old-part="{{ $line->id }}">{{ __('service::field.old_part') }}
                        <select name="old_part[{{ $line->id }}]" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1"
                            @disabled($job->status === \App\Modules\Service\Models\JobCard::DELIVERED)>
                            <option value="">—</option>
                            @foreach (\App\Modules\Service\Models\QuoteLine::OLD_PART as $choice)
                                <option value="{{ $choice }}" @selected($line->old_part === $choice)>{{ __('service::field.old_part_is.'.$choice) }}</option>
                            @endforeach
                        </select>
                    </label>
                </li>
            @endforeach
        </ul>
        @if ($job->status !== \App\Modules\Service\Models\JobCard::DELIVERED)
            @can('update', $job)
                <div><x-ui.button type="submit" tone="secondary">{{ __('service::field.save_used') }}</x-ui.button></div>
            @endcan
        @endif
    </form>
</section>
@endif
