{{--
    ⭐ পাঠানোর খাতা — নমুনা v5 পর্দা ২৫ (৫ ডিসেম্বর ২০২৬)।
    ⓘ প্রতিটা পাঠানো এক সারি; কোথা থেকে — বিল/পরিশোধ/ভাউচারের নম্বর তার নিজের পাতায় লিংক; ফেরানো সারিতে কারণ আর "আবার পাঠান"।
--}}
@php
    use App\Core\Support\Money;
    use App\Modules\Purchase\Http\Controllers\CompanyLinkController;

    $qty = fn ($q) => Money::quantity($q, 3);
    $source = function ($s) {
        return match ($s->source_type) {
            'bill' => \Illuminate\Support\Facades\Route::has('purchase.bill.show') ? route('purchase.bill.show', $s->source_id) : null,
            'payment' => \Illuminate\Support\Facades\Route::has('purchase.payment.show') ? route('purchase.payment.show', $s->source_id) : null,
            'voucher' => \Illuminate\Support\Facades\Route::has('accounts.voucher.show') ? route('accounts.voucher.show', $s->source_id) : null,
            default => null,
        };
    };
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('purchase::company_link.log_title') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="flex items-center gap-2 text-xl font-bold text-(--color-page-title,var(--color-ink))">
                {{ __('purchase::company_link.log_title') }}
                <x-ui.page-info :text="__('purchase::company_link.log_info')" />
            </h1>
            @include('purchase::company_link._tabs', ['tabs' => CompanyLinkController::LOG_TABS, 'route' => 'purchase.company_link.log',
                'label' => __('purchase::company_link.log_title'), 'names' => __('purchase::company_link.log_tab')])
            @if ($link->is_active)
                <form method="POST" action="{{ route('purchase.company_link.send_today', $link) }}" class="ms-auto"
                      data-confirm="{{ __('purchase::company_link.send_today_confirm') }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('purchase::company_link.send_today') }}</x-ui.button>
                </form>
            @endif
        </div>

        @include('purchase::company_link._flash')

        <div data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <table class="w-full text-sm">
                <thead class="bg-(--color-surface-muted) text-xs text-(--color-ink-muted)">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.day') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.col.what') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.col.from') }}</th>
                        <th scope="col" class="px-3 py-2 text-end">{{ __('purchase::company_link.col.amount') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.col.sent_at') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.col.answer') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.col.action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sends as $s)
                        @php $href = $s->source_id ? $source($s) : null; @endphp
                        <tr class="border-t border-(--color-border) hover:bg-(--color-surface-hover)">
                            <td class="px-3 py-2 tabular-nums">{{ $s->for_date->format('d-m-Y') }}</td>
                            <td class="px-3 py-2">{{ __('purchase::company_link.kind.'.$s->kind) }}</td>
                            <td class="px-3 py-2">
                                @if ($href)
                                    <a href="{{ $href }}" class="text-(--color-link) hover:underline">{{ $s->source_label }}</a>
                                @else
                                    {{ $s->source_label ?? '—' }}
                                @endif
                                @if ($s->kind === 'collection' && isset($s->payload['method']))
                                    · {{ __('purchase::company_link.method.'.$s->payload['method']) }}
                                @endif
                            </td>
                            <td class="px-3 py-2 text-end tabular-nums">
                                {{ $s->kind === 'collection' ? '৳'.Money::format((string) $s->amount) : __('purchase::company_link.pieces', ['p' => $s->lines, 'q' => $qty($s->qty)]) }}
                            </td>
                            <td class="px-3 py-2 tabular-nums">{{ $s->sent_at->format('d-m H:i') }}</td>
                            <td class="px-3 py-2">
                                <x-ui.badge :tone="match ($s->status) { 'sent' => 'success', 'failed' => 'pending', default => 'danger' }">{{ __('purchase::company_link.answer.'.$s->status) }}</x-ui.badge>
                                @if ($s->status === 'sent' && $s->kind !== 'collection')
                                    <span class="text-(--color-ink-muted)">{{ __('purchase::company_link.waiting_check') }}</span>
                                @elseif ($s->message)
                                    <span class="break-words text-(--color-badge-danger-ink)">{{ $s->message }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                @if ($s->status !== 'sent')
                                    <form method="POST" action="{{ route('purchase.company_link.resend', $s) }}">
                                        @csrf
                                        <x-ui.button type="submit" tone="secondary">{{ __('purchase::company_link.resend') }}</x-ui.button>
                                    </form>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-(--color-ink-muted)">{{ __('purchase::company_link.no_sends') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-ui.pager :rows="$sends" />
        <x-ui.list-totals :rows="$sends" />
    </div>
</x-layouts.app>
