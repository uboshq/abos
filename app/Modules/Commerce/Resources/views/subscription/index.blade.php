{{-- ⭐ D5ঙ (24 Dec 2026) — সাবস্ক্রিপশন: পরের তারিখ, পণ্য, শেষ অর্ডার, কেন বসেনি ([[SubscriptionController::index()]]) --}}
@php($canManage = auth()->user()?->can('commerce.order.manage') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::subscription.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <form method="GET" action="{{ route('commerce.subscription.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="status" :label="__('commerce::subscription.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(['active', 'paused', 'cancelled'])->mapWithKeys(fn ($s) => [$s => __('commerce::subscription.status.'.$s)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.show') }}</x-ui.button>
        </form>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::subscription.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::subscription.customer') }}</th>
                            <th scope="col">{{ __('commerce::subscription.goods') }}</th>
                            <th scope="col">{{ __('commerce::subscription.every_label') }}</th>
                            <th scope="col">{{ __('commerce::subscription.next') }}</th>
                            <th scope="col">{{ __('commerce::subscription.last_order') }}</th>
                            <th scope="col">{{ __('commerce::subscription.status_label') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::subscription.actions') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $s)
                            <tr>
                                <td>{{ $s->customer?->nameWithPoint() }}<br><span class="text-xs text-(--color-ink-muted)">{{ $s->storefront?->code }} · {{ $s->customer?->phone }}</span></td>
                                <td class="text-xs">{{ $s->lines->map(fn ($l) => ($l->product?->name_en ?? '#'.$l->product_id).' × '.\App\Core\Support\Money::quantity($l->qty, 4))->implode(', ') }}</td>
                                <td class="whitespace-nowrap">{{ __('commerce::subscription.every', ['days' => $s->every_days]) }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ $s->status === 'cancelled' ? '—' : $s->next_on->format('d M Y') }}</td>
                                <td>
                                    @if ($s->lastOrder)
                                        <a href="{{ route('commerce.order.show', $s->lastOrder) }}" class="underline">{{ $s->lastOrder->salesOrder?->document_no ?? '#'.$s->lastOrder->id }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>
                                    {{ __('commerce::subscription.status.'.$s->status) }}
                                    @if ($s->last_error)
                                        <span class="block text-xs text-(--color-badge-danger-ink)">{{ __('commerce::subscription.missed', ['n' => $s->fails]) }}: {{ $s->last_error }}</span>
                                    @endif
                                </td>
                                @if ($canManage)
                                    <td class="whitespace-nowrap">
                                        @foreach (['active' => ['pause', 'cancel'], 'paused' => ['resume', 'cancel'], 'cancelled' => []][$s->status] ?? [] as $act)
                                            <form method="POST" action="{{ route('commerce.subscription.act', [$s, $act]) }}" class="inline">
                                                @csrf
                                                <x-ui.button type="submit" :tone="$act === 'cancel' ? 'danger' : 'secondary'">{{ __('commerce::subscription.act.'.$act) }}</x-ui.button>
                                            </form>
                                        @endforeach
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $rows->links() }}
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>
    </div>
</x-layouts.app>
