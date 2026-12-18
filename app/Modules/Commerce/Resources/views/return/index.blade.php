{{-- ⭐ D5ক (21 Dec 2026) — অনলাইন ফেরত (RMA): অনুরোধ → মানা/ফেরানো → মাল এলে বিক্রয় ফেরতের খসড়া ([[ReturnController::index()]]) --}}
@php($canManage = auth()->user()?->can('commerce.return.manage') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::return.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <form method="GET" action="{{ route('commerce.return.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="status" :label="__('commerce::return.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(['requested', 'approved', 'received', 'rejected'])->mapWithKeys(fn ($s) => [$s => __('commerce::return.status.'.$s)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.show') }}</x-ui.button>
        </form>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::return.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">RMA</th>
                            <th scope="col">{{ __('commerce::payment.order') }}</th>
                            <th scope="col">{{ __('commerce::return.goods') }}</th>
                            <th scope="col">{{ __('commerce::return.reason') }}</th>
                            <th scope="col">{{ __('commerce::return.status_label') }}</th>
                            <th scope="col">{{ __('commerce::return.next') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr>
                                <td class="whitespace-nowrap">RMA-{{ $r->id }}<br><span class="text-xs text-(--color-ink-muted)">{{ $r->created_at?->format('d M H:i') }} · {{ __('commerce::return.by.'.$r->asked_by) }}</span></td>
                                <td>
                                    @if ($r->order)
                                        <a href="{{ route('commerce.order.show', $r->order) }}" class="underline">{{ $r->order->salesOrder?->document_no ?? '#'.$r->order->id }}</a>
                                    @endif
                                </td>
                                <td>
                                    @foreach ($r->lines as $l)
                                        <span class="block">{{ $products->get($l['product_id'])?->name_en ?? '#'.$l['product_id'] }} × {{ \App\Core\Support\Money::quantity($l['qty'], 4) }}</span>
                                    @endforeach
                                </td>
                                <td>{{ $r->reason }}@if ($r->answer)<br><span class="text-xs text-(--color-ink-muted)">{{ $r->answer }}</span>@endif</td>
                                <td>{{ __('commerce::return.status.'.$r->status) }}</td>
                                <td>
                                    @if ($r->status === 'received' && $r->salesReturn)
                                        @if (Route::has('sales.return.show'))
                                            <a href="{{ route('sales.return.show', $r->salesReturn) }}" class="underline">{{ $r->salesReturn->document_no }}</a>
                                        @endif
                                        @if ($r->online_refund_id)
                                            <span class="block text-xs">{{ __('commerce::return.money_back') }}</span>
                                        @elseif (auth()->user()?->can('commerce.payment.refund'))
                                            <form method="POST" action="{{ route('commerce.return.refund', $r) }}" class="space-y-2">
                                                @csrf
                                                <x-ui.field name="refund_ref" :label="__('commerce::payment.refund_ref')" :hint="__('commerce::payment.refund_ref_hint')" maxlength="120" />
                                                <x-ui.button type="submit" tone="danger">{{ __('commerce::return.refund') }}</x-ui.button>
                                            </form>
                                        @endif
                                    @elseif ($canManage && $r->status === 'requested')
                                        <form method="POST" action="{{ route('commerce.return.decide', $r) }}" class="space-y-2">
                                            @csrf
                                            <x-ui.field name="answer" :label="__('commerce::return.answer')" maxlength="500" />
                                            <div class="flex flex-wrap gap-2">
                                                <x-ui.button type="submit" name="decision" value="approve" tone="primary">{{ __('commerce::return.approve') }}</x-ui.button>
                                                <x-ui.button type="submit" name="decision" value="reject" tone="danger">{{ __('commerce::return.reject') }}</x-ui.button>
                                            </div>
                                        </form>
                                    @elseif ($canManage && $r->status === 'approved')
                                        @if (($bills[$r->id] ?? []) === [])
                                            <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::return.no_bill') }}</span>
                                        @else
                                            <form method="POST" action="{{ route('commerce.return.receive', $r) }}" class="space-y-2">
                                                @csrf
                                                <x-ui.select name="sales_invoice_id" :label="__('commerce::return.bill')" :options="$bills[$r->id]" required />
                                                <x-ui.select name="reason_code_id" :label="__('commerce::return.reason_code')" :options="$reasons" required />
                                                <x-ui.button type="submit" tone="primary">{{ __('commerce::return.receive') }}</x-ui.button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-ui.pager :rows="$rows" />
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>
    </div>
</x-layouts.app>
