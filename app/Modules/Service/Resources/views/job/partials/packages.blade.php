{{-- ⭐ সার্ভিসের ফাঁক ১০৯ — এই কাজে গ্রাহকের আগে কেনা প্যাকেজ: কয়বার বাকি, একটা সারিতে ব্যবহার, বিলের আগে ফেরানো ([[PackageDesk]]) --}}
@php
    $packageDesk = app(\App\Modules\Service\Services\PackageDesk::class);
    $packageUses = \App\Modules\Service\Models\PackageUse::query()->with('sale.package')->where('job_card_id', $job->id)->whereNull('reversed_at')->orderBy('id')->get();
    $packagesLive = $packageDesk->usableFor($job);
    $packageCanWrite = $job->isOpen() && $job->sales_invoice_id === null && (auth()->user()?->can('update', $job) ?? false);
    $packageLines = $job->lines->where('customer_supplied', false)->filter(fn ($l) => bccomp((string) $l->qty, '1', 4) === 0)
        ->reject(fn ($l) => $packageUses->contains('quote_line_id', $l->id))->values();
@endphp
@if ($packageUses->isNotEmpty() || $packagesLive->isNotEmpty())
<section data-job-packages class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 font-semibold">{{ __('service::field.packages') }}</h2>
    @if ($packagesLive->isNotEmpty())
        <p class="mb-2 text-sm" data-packages-left>
            @foreach ($packagesLive as $s)
                <span class="mr-3">{{ $s->package?->name() }} · {{ __('service::field.package_left_n', ['left' => $s->uses_left, 'total' => $s->uses_total]) }}</span>
            @endforeach
        </p>
    @endif
    @if ($packageUses->isNotEmpty())
        <ul class="mb-3 space-y-1 text-sm">
            @foreach ($packageUses as $u)
                <li class="flex flex-wrap items-center gap-2" data-package-use="{{ $u->id }}">
                    <span class="grow">{{ $u->sale?->drillDocumentNo() }} · {{ $u->sale?->package?->name() }} · {{ optional($job->lines->firstWhere('id', $u->quote_line_id))->description }}</span>
                    @if ($packageCanWrite)
                        <form method="POST" action="{{ route('service.job.package.reverse', ['job' => $job->id, 'use' => $u->id]) }}">
                            @csrf
                            <x-ui.button type="submit" tone="secondary">{{ __('service::field.package_reverse') }}</x-ui.button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($packageCanWrite && $packagesLive->isNotEmpty() && $packageLines->isNotEmpty())
        <form method="POST" action="{{ route('service.job.package.use', ['job' => $job->id]) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <div class="w-64"><x-ui.select name="package_sale_id" :label="__('service::field.package')" required
                :options="$packagesLive->mapWithKeys(fn ($s) => [$s->id => $s->drillDocumentNo() . ' · ' . $s->package?->name()])->all()" /></div>
            <div class="w-64"><x-ui.select name="quote_line_id" :label="__('service::field.package_line')" required
                :options="$packageLines->mapWithKeys(fn ($l) => [$l->id => $l->description])->all()" /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.package_use') }}</x-ui.button>
        </form>
    @endif
</section>
@endif
