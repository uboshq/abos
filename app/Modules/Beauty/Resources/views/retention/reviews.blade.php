{{-- ⭐ বিউটি B4 — ভিজিটের পরের মতামত ([[RetentionController::reviews()]]); শাখার দেয়াল মডেলের স্কোপে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::retention.reviews_title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::retention.reviews_title')" :subtitle="__('beauty::retention.reviews_hint')" />

    <section data-boxed data-reviews class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <div class="mb-3 flex flex-wrap items-center gap-3">
            <span data-review-average>{{ __('beauty::retention.average') }}: <b>{{ $average !== null ? bcadd((string) $average, '0.05', 1) : '—' }}</b> ★</span>
            <span class="text-(--color-ink-muted)">{{ __('beauty::retention.asked', ['n' => $asked]) }}</span>
            <x-ui.button :href="route('beauty.review.index', $bad ? [] : ['bad' => 1])" tone="ghost">{{ $bad ? __('beauty::retention.all') : __('beauty::retention.only_bad') }}</x-ui.button>
        </div>

        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('beauty::retention.no_reviews')" />
        @else
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-left">{{ __('beauty::retention.when') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::guest.name') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::retention.stars') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::retention.comment') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr data-review-row="{{ $r->public_id }}">
                            <td>{{ $r->answered_at?->format('d/m/Y H:i') }}</td>
                            <td>
                                @if ($names->has($r->customer_id))
                                    <a href="{{ route('beauty.customer.show', $names->get($r->customer_id)) }}" class="text-(--color-link) hover:underline">{{ $names->get($r->customer_id)->name() }}</a>
                                @endif
                            </td>
                            <td><x-ui.badge :tone="$r->rating <= \App\Modules\Beauty\Models\Review::BAD_AT_MOST ? 'danger' : 'success'">{{ str_repeat('★', (int) $r->rating) }}</x-ui.badge></td>
                            <td>{{ $r->comment ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>
