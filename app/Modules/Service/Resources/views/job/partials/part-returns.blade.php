{{-- ⭐ সার্ভিসের ফাঁক ৭১ — নষ্ট/DOA যন্ত্রাংশ সরবরাহকারীর কাছে ফেরত ([[PartReturnController]], [[PartReturns]]) --}}
@php
    $returned = \App\Modules\Service\Models\PartReturn::query()->with(['product', 'purchaseReturn'])->where('job_card_id', $job->id)->orderBy('id')->get();
    $stockLines = $job->lines->where('kind', \App\Modules\Service\Models\QuoteLine::PART)->filter(fn ($l) => $l->product_id !== null)->values();
    $canOpen = $job->isOpen() && $job->sales_invoice_id === null && $job->parts_issued_at === null && $stockLines->isNotEmpty()
        && auth()->user()?->can('service.part_return') && auth()->user()?->can('update', $job);
@endphp
@if ($returned->isNotEmpty() || $canOpen)
<section data-part-returns class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 font-semibold">{{ __('service::field.part_returns') }}</h2>
    @if ($returned->isNotEmpty())
        <ul class="ui-list mb-3 text-sm">
            @foreach ($returned as $r)
                <li class="flex flex-wrap items-center gap-2" data-part-return="{{ $r->id }}">
                    <span class="grow">{{ $r->product?->name() }} × {{ rtrim(rtrim((string) $r->qty, '0'), '.') }}
                        · {{ __('service::field.part_return_reason_is.'.$r->reason) }} · {{ __('service::field.part_return_outcome_is.'.$r->outcome) }}</span>
                    @if ($r->purchaseReturn)
                        @can('purchase.return.view')
                            <a class="font-medium text-(--color-link) hover:underline" href="{{ route('purchase.return.show', $r->purchaseReturn) }}">{{ $r->purchaseReturn->document_no }}</a>
                        @else
                            <span>{{ $r->purchaseReturn->document_no }}</span>
                        @endcan
                    @endif
                    <x-ui.badge :tone="$r->state() === 'confirmed' ? 'success' : ($r->state() === 'cancelled' ? 'draft' : 'pending')">{{ __('service::field.part_return_state_is.'.$r->state()) }}</x-ui.badge>
                    @if ($r->cameBackToStock())
                        <span class="basis-full text-xs text-(--color-danger)" data-part-back-in-stock>{{ __('service::field.part_return_back_in_stock') }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($canOpen)
        <form method="POST" action="{{ route('service.job.part_return', ['job' => $job->id]) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <div class="w-60"><x-ui.select name="quote_line_id" :label="__('service::field.part_return_line')" required
                :options="$stockLines->mapWithKeys(fn ($l) => [$l->id => $l->description])->all()" /></div>
            <div class="w-24"><x-ui.field name="qty" type="number" :label="__('service::field.part_return_qty')" value="1" required /></div>
            <div class="w-36"><x-ui.select name="reason" :label="__('service::field.part_return_reason')" required
                :options="collect(\App\Modules\Service\Models\PartReturn::REASONS)->mapWithKeys(fn ($r) => [$r => __('service::field.part_return_reason_is.'.$r)])->all()" /></div>
            <div class="w-40"><x-ui.select name="outcome" :label="__('service::field.part_return_outcome')" required
                :options="collect(\App\Modules\Service\Models\PartReturn::OUTCOMES)->mapWithKeys(fn ($o) => [$o => __('service::field.part_return_outcome_is.'.$o)])->all()" /></div>
            <div class="w-56"><x-ui.field name="note" :label="__('service::field.part_return_note')" /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.part_return_open') }}</x-ui.button>
        </form>
        <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('service::field.part_return_hint') }}</p>
    @endif
</section>
@endif
