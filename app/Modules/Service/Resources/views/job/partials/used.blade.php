{{-- ⭐ সার্ভিসের ফাঁক ১৪ — কোটেশনের যন্ত্রাংশ বনাম সত্যিই লাগা ([[JobBilling::recordUse()]]); বিল আর ওয়ারেন্টির মাল-খরচ সেই অনুযায়ী --}}
@php($partLines = $job->lines->where('kind', \App\Modules\Service\Models\QuoteLine::PART)->values())
@if ($partLines->isNotEmpty() && in_array($job->status, [\App\Modules\Service\Models\JobCard::IN_REPAIR, \App\Modules\Service\Models\JobCard::QC, \App\Modules\Service\Models\JobCard::READY, \App\Modules\Service\Models\JobCard::DELIVERED], true))
<section data-parts-used class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 font-semibold">{{ __('service::field.parts_used') }}</h2>
    {{-- ⓘ ঘরগুলো বন্ধ থাকলে কারণটা পাশেই (৩০ ডিসেম্বর ২০২৬) — আগে চুপচাপ ধূসর হত --}}
    @if ($job->sales_invoice_id !== null || $job->parts_issued_at !== null)
        <p data-used-locked class="mb-2 text-sm text-(--color-ink-muted)">{{ __('service::field.used_locked') }}</p>
    @endif
    <form method="POST" action="{{ route('service.job.used', ['job' => $job->id]) }}" class="grid gap-2">
        @csrf
        <ul class="ui-list text-sm">
            @foreach ($partLines as $line)
                <li class="flex flex-wrap items-center gap-2">
                    <span class="grow">{{ $line->description }} · {{ __('service::field.quoted_qty') }} {{ rtrim(rtrim((string) $line->qty, '0'), '.') }}</span>
                    @if ($line->used_qty !== null && bccomp((string) $line->used_qty, (string) $line->qty, 4) !== 0)
                        <x-ui.badge tone="pending">{{ __('service::field.used_differs') }}</x-ui.badge>
                    @endif
                    <x-ui.field type="number" name="used[{{ $line->id }}]" :id="'used-'.$line->id" :label="__('service::field.used_qty')" step="any" min="0" :max="(string) $line->qty"
                                :value="$line->used_qty === null ? '' : rtrim(rtrim((string) $line->used_qty, '0'), '.')" :placeholder="rtrim(rtrim((string) $line->qty, '0'), '.')" class="w-20"
                                :disabled="$job->sales_invoice_id !== null || $job->parts_issued_at !== null || $job->status === \App\Modules\Service\Models\JobCard::DELIVERED" />
                    {{-- ⭐ ফাঁক ৪২ — পুরনো যন্ত্রাংশ --}}
                    <div data-old-part="{{ $line->id }}">
                        <x-ui.select name="old_part[{{ $line->id }}]" :id="'old-part-'.$line->id" :label="__('service::field.old_part')" placeholder="—" :selected="$line->old_part"
                                     :options="collect(\App\Modules\Service\Models\QuoteLine::OLD_PART)->mapWithKeys(fn ($choice) => [$choice => __('service::field.old_part_is.'.$choice)])->all()"
                                     :disabled="$job->status === \App\Modules\Service\Models\JobCard::DELIVERED" />
                    </div>
                    {{-- ⭐ ফাঁক ৮৮ — বসানো যন্ত্রাংশের সিরিয়াল আর সরবরাহকারীর ওয়ারেন্টির শেষ দিন --}}
                    @unless ($line->customer_supplied)
                        <div data-part-serial="{{ $line->id }}">
                            <x-ui.field name="part_serial[{{ $line->id }}]" :id="'part-serial-'.$line->id" :label="__('service::field.part_serial')" maxlength="60" class="w-40"
                                        :value="old('part_serial.'.$line->id, $line->part_serial)" :disabled="$job->status === \App\Modules\Service\Models\JobCard::DELIVERED" />
                        </div>
                        <label class="flex items-center gap-1">{{ __('service::field.part_warranty_to') }}
                            {{-- ⓘ দিন-মাস-বছরের নিজের ঘর ([[x-ui.date]]) — ব্রাউজারের তারিখ-ঘর লোকেল ধরে উল্টো পড়ে; ডেলিভারির পরে কেবল দেখা --}}
                            @if ($job->status === \App\Modules\Service\Models\JobCard::DELIVERED)
                                <span class="tabular-nums">{{ $line->part_warranty_to?->format('d-m-Y') ?? '—' }}</span>
                            @else
                                <x-ui.date name="part_warranty_to[{{ $line->id }}]" :value="old('part_warranty_to.'.$line->id, $line->part_warranty_to?->format('Y-m-d'))" />
                            @endif
                        </label>
                    @endunless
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
