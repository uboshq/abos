{{--
    অভিযোগের বিল আর পণ্য-ফেরত (RMA) — ফেরত হয় Sales-এর ফেরতের কাগজে ([[TicketReturns]], [[TicketReturnController]])।
    ⛔ ফেরতের নম্বর কেবল sales.return.view চাবিতে; "ফেরত শুরু" কেবল sales.return.create চাবিতে।
--}}
@php
    $user = auth()->user();
    $rma = app(\App\Modules\Crm\Services\TicketReturns::class);
    $seeReturns = (bool) $user?->can('sales.return.view');
    $linkedReturns = $seeReturns ? $rma->linked($ticket) : collect();
    $maybeReturns = $seeReturns && $canManage ? $rma->maybe($ticket) : collect();
    $bills = $canManage ? $rma->bills($ticket)->mapWithKeys(fn ($b) => [$b->id => $b->document_no . ' · ' . $b->trx_date?->format('d M Y')])->all() : [];
    $billNo = $ticket->invoice_id ? \App\Modules\Sales\Models\SalesInvoice::query()->whereKey($ticket->invoice_id)->value('document_no') : null;
@endphp
<section data-boxed data-rma class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-3 font-semibold">{{ __('crm::rma.title') }}</h2>
    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
        <dt class="text-(--color-ink-muted)">{{ __('crm::rma.bill') }}</dt>
        <dd>
            @if ($billNo && \Illuminate\Support\Facades\Route::has('sales.invoice.show') && $user?->can('sales.invoice.view'))
                <a class="text-(--color-link) hover:underline" href="{{ route('sales.invoice.show', $ticket->invoice_id) }}">{{ $billNo }}</a>
            @else
                {{ $billNo ?? '-' }}
            @endif
        </dd>
    </dl>

    @if ($canManage && $ticket->customer_id)
        <form method="POST" action="{{ route('crm.ticket.bill', $ticket->id) }}" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            <x-ui.select name="invoice_id" id="rma-bill" :label="__('crm::rma.which_bill')" :options="$bills" :placeholder="__('crm::rma.no_bill')" :selected="$ticket->invoice_id" />
            <x-ui.button type="submit" tone="secondary">{{ __('core.action.save') }}</x-ui.button>
        </form>
    @endif

    @if ($ticket->invoice_id && $user?->can('sales.return.create') && \Illuminate\Support\Facades\Route::has('sales.return.create'))
        <p class="mt-3">
            <x-ui.button tone="primary" :href="route('sales.return.create', ['sales_invoice_id' => $ticket->invoice_id])">{{ __('crm::rma.start') }}</x-ui.button>
        </p>
        <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('crm::rma.start_note') }}</p>
    @endif

    @if ($seeReturns)
        <h3 class="mt-4 mb-1 text-sm font-semibold">{{ __('crm::rma.returns') }}</h3>
        <ul class="space-y-1 text-sm" data-rma-linked>
            @forelse ($linkedReturns as $r)
                <li><a class="text-(--color-link) hover:underline" href="{{ route('sales.return.show', $r->id) }}">{{ $r->document_no }}</a>
                    · {{ $r->trx_date?->format('d M Y') }} · {{ $r->status }}</li>
            @empty
                <li class="text-(--color-ink-muted)">{{ __('crm::rma.none') }}</li>
            @endforelse
        </ul>
        @if ($maybeReturns->isNotEmpty())
            <form method="POST" action="{{ route('crm.ticket.return.attach', $ticket->id) }}" class="mt-3 flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.select name="sales_return_id" id="rma-attach" :label="__('crm::rma.maybe')"
                             :options="$maybeReturns->mapWithKeys(fn ($r) => [$r->id => $r->document_no . ' · ' . $r->trx_date?->format('d M Y')])->all()" required />
                <x-ui.button type="submit" tone="secondary">{{ __('crm::rma.attach') }}</x-ui.button>
            </form>
        @endif
    @endif
</section>
