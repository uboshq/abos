{{-- ⭐ ফ্রি ডেলিভারির নিয়ম ([[FreeDeliveryController]]) — নতুন নিয়ম সইয়ে যায়, সই না হওয়া পর্যন্ত চালু নয় --}}
@php($canManage = auth()->user()?->can('commerce.free_delivery.manage') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::free_delivery.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::free_delivery.intro') }}</p>

        @if ($canManage && $shops->isNotEmpty())
            <form method="POST" action="{{ route('commerce.free_delivery.store') }}" data-boxed data-free-delivery-form
                  class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <label class="space-y-1 text-sm">
                    <span class="block">{{ __('commerce::free_delivery.shop') }}</span>
                    <select name="storefront_id" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                        @foreach ($shops as $s)
                            <option value="{{ $s->id }}" @selected((int) old('storefront_id') === (int) $s->id)>{{ $s->code }} · {{ $s->name() }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.field name="min_goods" type="number" min="1" step="any" :label="__('commerce::free_delivery.min_goods')" :value="old('min_goods')" required />
                <x-ui.button type="submit" tone="primary">{{ __('commerce::free_delivery.send') }}</x-ui.button>
            </form>
        @endif

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::free_delivery.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::free_delivery.doc') }}</th>
                            <th scope="col">{{ __('commerce::free_delivery.shop') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::free_delivery.min_goods') }}</th>
                            <th scope="col">{{ __('commerce::free_delivery.state') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::free_delivery.actions') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr data-rule="{{ $r->status }}">
                                <td>{{ $r->code() }}</td>
                                <td>{{ $r->storefront?->code }}</td>
                                <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $r->min_goods, 2) }}</td>
                                <td>{{ __('commerce::free_delivery.status.'.$r->status) }}</td>
                                @if ($canManage)
                                    <td class="whitespace-nowrap">
                                        @if (in_array($r->status, ['draft', 'pending', 'approved'], true))
                                            <form method="POST" action="{{ route('commerce.free_delivery.stop', $r) }}" class="inline">
                                                @csrf
                                                <x-ui.button type="submit" tone="danger">{{ __('commerce::free_delivery.stop') }}</x-ui.button>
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
