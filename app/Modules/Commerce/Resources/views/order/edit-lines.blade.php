{{-- ⭐ গ্যাপ ১২ — পাঠানোর আগে অর্ডার বদল: লাইনের পরিমাণ কমানো বা বাদ ([[OrderEditController]], [[OrderEdits]]) --}}
@php
    $so = $order->salesOrder;
    $title = ($so?->document_no ?? '#'.$order->id).' · '.__('commerce::order_edit.title');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$title" :subtitle="$order->customer ? $order->customer->code.' · '.$order->customer->nameWithPoint() : null" />
    </x-slot:header>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <section data-boxed aria-labelledby="edit-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="edit-h" class="font-semibold">{{ __('commerce::order_edit.title') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::order_edit.note') }}</p>
            @if ($whyNot !== null)
                <p role="status" class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ $whyNot }}</p>
            @endif

            <table class="ui-grid">
                <thead>
                    <tr>
                        <th scope="col">{{ __('commerce::order.field.product') }}</th>
                        <th scope="col" class="text-end">{{ __('commerce::order_edit.col.ordered') }}</th>
                        <th scope="col" class="text-end">{{ __('commerce::order_edit.col.cut') }}</th>
                        <th scope="col" class="text-end">{{ __('commerce::order_edit.col.open') }}</th>
                        <th scope="col" class="text-end">{{ __('commerce::order.field.amount') }}</th>
                        <th scope="col">{{ __('commerce::order_edit.col.action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        @php($open = $line->pendingQty())
                        <tr>
                            <td>{{ $line->product?->code }} · {{ $line->product?->name_en }}
                                @if (filled($line->reject_reason))
                                    <span class="block text-xs text-(--color-ink-muted)">{{ $line->reject_reason }}</span>
                                @endif
                            </td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $line->ordered_qty) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) ($line->rejected_qty ?? '0')) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($open) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $line->amount) }}</td>
                            <td>
                                @if ($whyNot === null && bccomp($open, '0', 4) > 0)
                                    <form method="POST" action="{{ route('commerce.order.lines.cut', [$order, $line->id]) }}" class="flex flex-wrap items-end gap-2">
                                        @csrf
                                        <label class="block text-xs">
                                            <span class="block">{{ __('commerce::order_edit.field.qty') }}</span>
                                            <input type="number" name="reject_qty" step="any" min="0" max="{{ $open }}" required class="w-24 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
                                        </label>
                                        <label class="block text-xs">
                                            <span class="block">{{ __('commerce::order_edit.field.reason') }}</span>
                                            <input type="text" name="reject_reason" maxlength="200" required class="w-48 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
                                        </label>
                                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::order_edit.cut') }}</x-ui.button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" colspan="4" class="text-end">{{ __('commerce::order_edit.due') }}</th>
                        <td class="text-end font-semibold tabular-nums">{{ \App\Core\Support\Money::format($due) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>

            <p><a href="{{ route('commerce.order.show', $order) }}" class="text-sm underline">{{ __('commerce::order_edit.back') }}</a></p>
        </section>
    </div>
</x-layouts.app>
