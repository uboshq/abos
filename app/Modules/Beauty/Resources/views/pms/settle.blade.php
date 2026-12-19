{{-- ⭐ একটা রুমের চার্জ — বিস্তারিত আর হাতে মেলানো ([[PmsController::settle()]], পরিকল্পনার সারি 95) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $charge->nameWithPoint() }}</x-slot:title>
    <x-ui.page-header :title="$charge->nameWithPoint()" :subtitle="__('beauty::pms.states.'.$charge->state)"
                      :more="$bill !== null && \Illuminate\Support\Facades\Route::has('sales.invoice.show') ? [['label' => __('beauty::pms.open_bill', ['no' => $bill->document_no]), 'url' => route('sales.invoice.show', $bill->id), 'icon' => 'receipt']] : []" />
    <x-ui.errors />

    <section data-boxed data-room-charge-detail class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
            <dt class="text-(--color-ink-muted)">{{ __('beauty::pms.bill') }}</dt><dd>{{ $bill?->document_no ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('beauty::pms.amount') }}</dt><dd class="tabular-nums">{{ $charge->amount === null ? '—' : \App\Core\Support\Money::format((string) $charge->amount, 2) }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('beauty::pms.attempts') }}</dt><dd class="tabular-nums">{{ $charge->attempts }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('beauty::pms.pms_ref') }}</dt><dd>{{ $charge->pms_ref ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('beauty::pms.sent_at') }}</dt><dd>{{ $charge->sent_at?->format('d/m/Y H:i') ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('beauty::pms.error') }}</dt><dd>{{ $charge->last_error ?? '—' }}</dd>
        </dl>
    </section>

    @can('beauty.pms.manage')
        <div class="grid gap-4 md:grid-cols-2">
            @if ($charge->state !== 'accepted')
                <form method="POST" action="{{ route('beauty.pms.accept', ['charge' => $charge->public_id]) }}" data-boxed data-room-accept
                      class="grid gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                    @csrf
                    <p class="text-(--color-ink-muted)">{{ __('beauty::pms.accept_hint') }}</p>
                    <x-ui.field name="pms_ref" :label="__('beauty::pms.pms_ref')" maxlength="80" :value="old('pms_ref', $charge->pms_ref)" />
                    <div><x-ui.button type="submit" tone="primary">{{ __('beauty::pms.accept') }}</x-ui.button></div>
                </form>
            @endif
            @if (in_array($charge->state, ['sent', 'retrying'], true))
                <form method="POST" action="{{ route('beauty.pms.fail', ['charge' => $charge->public_id]) }}" data-boxed data-room-fail
                      class="grid gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                    @csrf
                    <p class="text-(--color-ink-muted)">{{ __('beauty::pms.fail_hint') }}</p>
                    <x-ui.field name="reason" :label="__('beauty::pms.reason')" maxlength="255" required />
                    <div><x-ui.button type="submit" tone="danger">{{ __('beauty::pms.fail') }}</x-ui.button></div>
                </form>
            @endif
            @if (in_array($charge->state, ['failed', 'retrying'], true))
                <form method="POST" action="{{ route('beauty.pms.retry', ['charge' => $charge->public_id]) }}" data-room-retry>
                    @csrf
                    <x-ui.button type="submit" tone="secondary" icon="refresh">{{ __('beauty::pms.retry') }}</x-ui.button>
                </form>
            @endif
        </div>
    @endcan
</x-layouts.app>
