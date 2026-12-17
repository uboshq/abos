{{-- ⭐ D6ক (26 Dec 2026) — রিভিউয়ের সারি: অপেক্ষায় আগে; প্রকাশ/লুকানো আর উত্তর ([[ReviewController::index()]]) --}}
@php($canModerate = auth()->user()?->can('commerce.review.moderate') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::review.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <form method="GET" action="{{ route('commerce.review.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="status" :label="__('commerce::review.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(['pending', 'published', 'hidden'])->mapWithKeys(fn ($s) => [$s => __('commerce::review.status.'.$s)])->all()" />
            <x-ui.select name="rating" :label="__('commerce::review.rating')" placeholder="—" :selected="$filters['rating'] ?? null"
                         :options="collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($r) => [$r => str_repeat('★', $r)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.show') }}</x-ui.button>
        </form>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::review.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::review.product') }}</th>
                            <th scope="col">{{ __('commerce::review.rating') }}</th>
                            <th scope="col">{{ __('commerce::review.body') }}</th>
                            <th scope="col">{{ __('commerce::review.customer') }}</th>
                            <th scope="col">{{ __('commerce::review.status_label') }}</th>
                            @if ($canModerate)<th scope="col"><span class="sr-only">{{ __('commerce::review.actions') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr>
                                <td>{{ $r->product?->name_en ?? '#'.$r->product_id }}<br><span class="text-xs text-(--color-ink-muted)">{{ $r->storefront?->code }}</span></td>
                                <td class="whitespace-nowrap" aria-label="{{ __('commerce::review.stars', ['n' => $r->rating]) }}">{{ str_repeat('★', $r->rating) }}{{ str_repeat('☆', 5 - $r->rating) }}</td>
                                <td class="text-sm">
                                    {{ $r->body ?? '—' }}
                                    @if ($r->reply)
                                        <span class="block text-xs text-(--color-ink-muted)">{{ __('commerce::review.reply') }}: {{ $r->reply }}</span>
                                    @endif
                                </td>
                                <td>{{ $r->customer?->nameWithPoint() }}<br><span class="text-xs text-(--color-ink-muted)">{{ $r->created_at?->format('d M Y') }}</span></td>
                                <td>{{ __('commerce::review.status.'.$r->status) }}</td>
                                @if ($canModerate)
                                    <td>
                                        <form method="POST" action="{{ route('commerce.review.decide', $r) }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            <input type="text" name="reply" maxlength="1000" aria-label="{{ __('commerce::review.reply') }}" placeholder="{{ __('commerce::review.reply') }}"
                                                   class="w-48 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
                                            @if ($r->status !== 'published')
                                                <x-ui.button type="submit" name="status" value="published" tone="secondary">{{ __('commerce::review.act.publish') }}</x-ui.button>
                                            @endif
                                            @if ($r->status !== 'hidden')
                                                <x-ui.button type="submit" name="status" value="hidden" tone="danger">{{ __('commerce::review.act.hide') }}</x-ui.button>
                                            @endif
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="mt-3">{{ $rows->links() }}</div>
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>
    </div>
</x-layouts.app>
