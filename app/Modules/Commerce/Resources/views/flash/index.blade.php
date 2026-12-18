{{-- ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেল: অবস্থা, সময়, কতটা বিক্রি ([[FlashSaleController::index()]]) --}}
@php($canManage = auth()->user()?->can('commerce.flash.manage') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::flash.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        @if ($canManage)
            <div><x-ui.button :href="route('commerce.flash.create')" tone="primary">{{ __('commerce::flash.new') }}</x-ui.button></div>
        @endif

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::flash.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::flash.name') }}</th>
                            <th scope="col">{{ __('commerce::flash.shop') }}</th>
                            <th scope="col">{{ __('commerce::flash.window') }}</th>
                            <th scope="col">{{ __('commerce::flash.goods') }}</th>
                            <th scope="col">{{ __('commerce::flash.state') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::flash.actions') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $s)
                            <tr>
                                <td>FS-{{ $s->id }} · {{ $s->name }}</td>
                                <td>{{ $s->storefront?->code }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ $s->starts_at->format('d M H:i') }} – {{ $s->ends_at->format('d M H:i') }}</td>
                                <td class="text-xs">
                                    @foreach ($s->lines as $l)
                                        <span class="block">{{ $l->product?->name_en ?? '#'.$l->product_id }} · {{ \App\Core\Support\Money::format($l->price, 2) }} · {{ __('commerce::flash.sold', ['sold' => \App\Core\Support\Money::quantity($l->units_sold, 4), 'cap' => $l->units_cap === null ? '∞' : \App\Core\Support\Money::quantity($l->units_cap, 4)]) }}</span>
                                    @endforeach
                                </td>
                                <td>{{ __('commerce::flash.phase.'.$s->phase()) }}</td>
                                @if ($canManage)
                                    <td class="whitespace-nowrap">
                                        @if (in_array($s->status, ['draft', 'rejected'], true))
                                            <x-ui.button :href="route('commerce.flash.edit', $s)" tone="secondary">{{ __('commerce::flash.edit') }}</x-ui.button>
                                        @endif
                                        @if (in_array($s->status, ['draft', 'pending', 'approved'], true) && $s->phase() !== 'ended')
                                            <form method="POST" action="{{ route('commerce.flash.stop', $s) }}" class="inline">
                                                @csrf
                                                <x-ui.button type="submit" tone="danger">{{ __('commerce::flash.stop') }}</x-ui.button>
                                            </form>
                                        @endif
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
