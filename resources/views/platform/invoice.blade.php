{{-- ⭐ প্ল্যাটফর্ম › একটা বিল — সারি, টাকা পাওয়া, খবর (ইমেইল/ভয়েস) কবে কোথায় গেল, বাতিল (১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
    $open = in_array($invoice->status, ['open', 'partly'], true);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $invoice->number }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <h1 data-page-title class="text-xl font-semibold">{{ $invoice->number }}</h1>
        <span class="text-sm">@if ($invoice->company)<a class="text-(--color-link) hover:underline" href="{{ route('platform.company.show', $invoice->company) }}">{{ $invoice->company->name() }}</a>@endif · {{ $invoice->period }}</span>
        <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold',
            'bg-(--color-danger) text-white' => $invoice->overdue(),
            'bg-(--color-success) text-white' => $invoice->status === 'paid',
            'border border-(--color-border)' => ! $invoice->overdue() && $invoice->status !== 'paid'])>{{ $invoice->overdue() ? __('platform.bill.status_overdue') : __('platform.bill.status_'.$invoice->status) }}</span>
        <x-ui.button tone="secondary" class="ms-auto" :href="route('platform.billing.print', $invoice)" target="_blank" data-platform-bill-print>{{ __('platform.print.bill_button') }}</x-ui.button>
        @if ($open)
            <form method="POST" action="{{ route('platform.billing.notify', $invoice) }}">@csrf<x-ui.button tone="secondary" type="submit" data-platform-bill-notify>{{ __('platform.bill.notify') }}</x-ui.button></form>
        @endif
    </div>
    @if ($errors->any())<div class="mb-4 rounded-(--radius-card) border border-(--color-danger) p-3 text-sm text-(--color-danger)" role="alert">@foreach ($errors->all() as $err)<p>{{ $err }}</p>@endforeach</div>@endif

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="{{ $card }} lg:col-span-2" data-platform-bill-lines>
            <h2 class="mb-2 font-semibold">{{ __('platform.bill.lines') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.bill.issued_on') }}: {{ $invoice->issued_on?->translatedFormat('j M Y') }} · {{ __('platform.bill.due_on') }}: {{ $invoice->due_on?->translatedFormat('j M Y') }}</p>
            <table class="ui-grid w-full">
                <thead><tr><th class="{{ $th }}">{{ __('platform.bill.item') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.qty') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.rate') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.amount') }}</th></tr></thead>
                <tbody>
                @foreach ((array) $invoice->lines as $line)
                    <tr><td class="{{ $td }}">{{ $line['label'] ?? '' }}</td><td class="{{ $td }} text-right tabular-nums">{{ $line['qty'] ?? '' }}</td><td class="{{ $td }} text-right"><x-ui.amount :value="(string) ($line['rate'] ?? '0')" /></td><td class="{{ $td }} text-right"><x-ui.amount :value="(string) ($line['amount'] ?? '0')" /></td></tr>
                @endforeach
                </tbody>
                <tfoot class="text-sm">
                    <tr><td colspan="3" class="px-3 py-1 text-right text-(--color-ink-muted)">{{ __('platform.bill.subtotal') }}</td><td class="px-3 py-1 text-right"><x-ui.amount :value="$invoice->subtotal" /></td></tr>
                    @if (bccomp((string) $invoice->discount, '0', 2) === 1)<tr><td colspan="3" class="px-3 py-1 text-right text-(--color-ink-muted)">{{ __('platform.bill.discount') }}</td><td class="px-3 py-1 text-right">−<x-ui.amount :value="$invoice->discount" /></td></tr>@endif
                    <tr><td colspan="3" class="px-3 py-1 text-right text-(--color-ink-muted)">{{ __('platform.bill.vat') }}@if ($invoice->plan) ({{ $invoice->plan->vat_percent }}%)@endif</td><td class="px-3 py-1 text-right"><x-ui.amount :value="$invoice->vat" /></td></tr>
                    <tr class="font-semibold"><td colspan="3" class="px-3 py-1 text-right">{{ __('platform.bill.total') }}</td><td class="px-3 py-1 text-right"><x-ui.amount :value="$invoice->total" /></td></tr>
                    <tr><td colspan="3" class="px-3 py-1 text-right text-(--color-ink-muted)">{{ __('platform.bill.paid') }}</td><td class="px-3 py-1 text-right"><x-ui.amount :value="$invoice->paid" /></td></tr>
                    <tr class="font-semibold"><td colspan="3" class="px-3 py-1 text-right">{{ __('platform.bill.due') }}</td><td class="px-3 py-1 text-right"><x-ui.amount :value="$invoice->status === 'void' ? '0' : $invoice->due()" /></td></tr>
                </tfoot>
            </table>
            @if ($invoice->void_reason)<p class="mt-3 text-sm text-(--color-danger)">{{ __('platform.bill.void_reason') }}: {{ $invoice->void_reason }}</p>@endif
        </section>

        <div class="space-y-4">
            @if ($open)
                @can('platform.plans')
                    <section class="{{ $card }}" data-platform-bill-pay>
                        <h2 class="mb-2 font-semibold">{{ __('platform.bill.record_payment') }}</h2>
                        <form method="POST" action="{{ route('platform.billing.pay', $invoice) }}" class="space-y-2">
                            @csrf
                            <label class="block text-sm">{{ __('platform.bill.amount') }}<input name="amount" required inputmode="decimal" value="{{ old('amount', $invoice->due()) }}" class="{{ $field }} text-right"></label>
                            <label class="block text-sm">{{ __('platform.bill.vds') }}<input name="vds" inputmode="decimal" value="{{ old('vds', '0') }}" class="{{ $field }} text-right"><span class="text-xs text-(--color-ink-muted)">{{ __('platform.bill.vds_hint') }}</span></label>
                            <label class="block text-sm">{{ __('platform.bill.method') }}<select name="method" class="{{ $field }}">@foreach (__('platform.bill.methods') as $k => $label)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $label }}</option>@endforeach</select></label>
                            <label class="block text-sm">{{ __('platform.bill.reference') }}<input name="reference" maxlength="120" value="{{ old('reference') }}" class="{{ $field }}"></label>
                            <label class="block text-sm">{{ __('platform.bill.received_on') }}<input type="date" name="received_on" required value="{{ old('received_on', today()->toDateString()) }}" class="{{ $field }}"></label>
                            <x-ui.button tone="success" type="submit">{{ __('platform.bill.save_payment') }}</x-ui.button>
                        </form>
                    </section>
                @endcan
            @endif
            @if ($invoice->status === 'open')
                @can('platform.plans')
                    <section class="{{ $card }}" data-platform-bill-void>
                        <h2 class="mb-2 font-semibold">{{ __('platform.bill.void') }}</h2>
                        <form method="POST" action="{{ route('platform.billing.void', $invoice) }}" class="space-y-2">
                            @csrf
                            <input name="reason" required minlength="5" maxlength="500" placeholder="{{ __('platform.bill.void_reason') }}" aria-label="{{ __('platform.bill.void_reason') }}" class="{{ $field }}">
                            <x-ui.button tone="danger" type="submit">{{ __('platform.bill.void') }}</x-ui.button>
                        </form>
                    </section>
                @endcan
            @endif
        </div>

        <section class="{{ $card }} lg:col-span-3" data-platform-bill-payments>
            <h2 class="mb-2 font-semibold">{{ __('platform.bill.payments') }}</h2>
            @if ($invoice->payments->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">—</p>
            @else
                <table class="ui-grid w-full">
                    <thead><tr><th class="{{ $th }}">{{ __('platform.bill.received_on') }}</th><th class="{{ $th }}">{{ __('platform.bill.method') }}</th><th class="{{ $th }}">{{ __('platform.bill.reference') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.amount') }}</th><th class="{{ $th }}">{{ __('platform.activity.who') }}</th><th class="{{ $th }}">{{ __('platform.print.receipt_no') }}</th></tr></thead>
                    <tbody>
                    @foreach ($invoice->payments as $pay)
                        <tr><td class="{{ $td }}">{{ $pay->received_on?->translatedFormat('j M Y') }}</td><td class="{{ $td }}">{{ __('platform.bill.methods.'.$pay->method) }}</td><td class="{{ $td }}">{{ $pay->reference }}</td><td class="{{ $td }} text-right"><x-ui.amount :value="$pay->amount" /></td><td class="{{ $td }}">{{ $pay->recorder?->name }}</td><td class="{{ $td }}"><a class="text-(--color-link) hover:underline" target="_blank" href="{{ route('platform.billing.receipt', $pay) }}">{{ $pay->receipt_no ?: '#'.$pay->id }}</a>@if (bccomp((string) $pay->vds, '0', 2) > 0)<span class="block text-xs text-(--color-ink-muted)">{{ __('platform.bill.vds') }} <x-ui.amount :value="$pay->vds" /></span>@endif</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="{{ $card }} lg:col-span-3" data-platform-bill-notices>
            <h2 class="mb-2 font-semibold">{{ __('platform.bill.notices') }}</h2>
            @if ($invoice->notices->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">—</p>
            @else
                <table class="ui-grid w-full">
                    <thead><tr><th class="{{ $th }}">{{ __('platform.activity.when') }}</th><th class="{{ $th }}">{{ __('platform.bill.channel') }}</th><th class="{{ $th }}">{{ __('platform.bill.kind') }}</th><th class="{{ $th }}">{{ __('platform.bill.to') }}</th><th class="{{ $th }}">{{ __('platform.bill.status') }}</th></tr></thead>
                    <tbody>
                    @foreach ($invoice->notices as $n)
                        <tr><td class="{{ $td }} tabular-nums">{{ $n->created_at?->translatedFormat('j M Y, g:i A') }}</td><td class="{{ $td }}">{{ __('platform.bill.channels.'.$n->channel) }}</td><td class="{{ $td }}">{{ __('platform.bill.kinds.'.$n->kind) }}</td><td class="{{ $td }}">{{ $n->to ?: '—' }}</td>
                            <td @class([$td, 'text-(--color-success)' => $n->status === 'sent', 'text-(--color-danger)' => $n->status === 'failed'])>{{ __('platform.bill.notice_status.'.$n->status) }}@if ($n->detail)<span class="block text-xs text-(--color-ink-muted)">{{ \Illuminate\Support\Str::limit($n->detail, 140) }}</span>@endif</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
    @include('platform._audit', ['actions' => ['invoice', 'payment', 'invoice_void', 'dunning', 'notice']])
</x-layouts.app>
