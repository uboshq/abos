{{-- ⭐ একটা টাকা ফেরত — মালিকের কাছে আসা অনুরোধ এখানে খোলে, ছাড়া বা না-ছাড়া (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; [[CounterRefunds]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::refund.show_title') }}</x-slot:title>

    <div data-boxed class="grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <div>
            <h1 data-page-title class="text-lg font-semibold">{{ __('sales::refund.show_title') }} · ৳{{ \App\Core\Support\Money::format((string) $refund->amount) }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ $refund->customer?->nameWithPoint() }}</p>
        </div>

        <x-ui.errors />

        <dl class="grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-(--color-ink-muted)">{{ __('sales::refund.kind') }}</dt><dd>{{ __('sales::refund.kind_'.$refund->kind) }}@if ($refund->salesReturn) · {{ $refund->salesReturn->document_no }}@endif @if ($refund->invoice) · {{ $refund->invoice->document_no }}@endif</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('sales::refund.asked_by') }}</dt><dd>{{ $refund->asker?->name }} · {{ $refund->created_at?->format('d-m-Y H:i') }}</dd></div>
            <div data-refund-state><dt class="text-(--color-ink-muted)">{{ __('sales::refund.state') }}</dt><dd>{{ __('sales::refund.status_'.$refund->status) }}@if ($refund->approval) · {{ __('sales::refund.approval_'.$refund->approval) }}@endif @if ($refund->approver) · {{ $refund->approver->name }}@endif</dd></div>
            @if (filled($refund->reason))
                <div><dt class="text-(--color-ink-muted)">{{ __('sales::refund.reason') }}</dt><dd>{{ $refund->reason }}</dd></div>
            @endif
        </dl>

        @include('sales::refund.partials.parts', ['refund' => $refund])

        @if ($mayDecide)
            <div class="flex flex-wrap items-end gap-3">
                <form method="POST" action="{{ route('sales.refund.approve', $refund) }}">
                    @csrf
                    <x-ui.button type="submit" tone="primary" data-refund-approve>{{ __('sales::refund.approve') }}</x-ui.button>
                </form>
                <form method="POST" action="{{ route('sales.refund.reject', $refund) }}" class="flex items-end gap-2">
                    @csrf
                    <x-ui.field name="why" id="rf-why" :label="__('sales::refund.reject_why')" required />
                    <x-ui.button type="submit" tone="secondary">{{ __('sales::refund.reject') }}</x-ui.button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.app>
