{{--
    ⭐ গ্রাহকের মতামত — রিটেইল › লয়্যালটি (মালিক, ১৭ ডিসেম্বর ২০২৬)। বিল নম্বর দিয়ে ১–৫ তারা আর কথা; গত ৩০ দিনের গড় ([[FeedbackController]])।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.feedback') }}</x-slot:title>

    <div class="space-y-4" data-pos-feedback>
        <div>
            <h1 data-page-title class="text-xl font-semibold">{{ __('pos::menu.feedback') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ __('pos::feedback.lead') }}</p>
        </div>

        <x-ui.errors />

        <section class="grid gap-3 sm:grid-cols-6" aria-label="{{ __('pos::feedback.summary') }}">
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:col-span-1">
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::feedback.average') }}</p>
                <p class="text-3xl font-bold tabular-nums">{{ $count > 0 ? $average : '—' }} <span class="text-amber-500">★</span></p>
                <p class="text-xs text-(--color-ink-muted)">{{ __('pos::feedback.count', ['n' => $count]) }}</p>
            </div>
            @foreach ([5, 4, 3, 2, 1] as $star)
                <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <p class="text-sm text-(--color-ink-muted)">{{ str_repeat('★', $star) }}</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ $stars[$star] ?? 0 }}</p>
                </div>
            @endforeach
        </section>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-base font-semibold">{{ __('pos::feedback.add') }}</h2>
            <form method="POST" action="{{ route('pos.feedback.store') }}" class="grid items-end gap-3 sm:grid-cols-6" data-feedback-add>
                @csrf
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::feedback.bill_no') }}
                    <input name="bill_no" value="{{ old('bill_no') }}" autocomplete="off" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::feedback.rating') }}
                    <select name="rating" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                        @foreach ([5, 4, 3, 2, 1] as $star)
                            <option value="{{ $star }}" @selected((int) old('rating', 5) === $star)>{{ str_repeat('★', $star) }} ({{ $star }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium sm:col-span-3">{{ __('pos::feedback.comment') }}
                    <input name="comment" value="{{ old('comment') }}" maxlength="500" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                </label>
                <x-ui.button type="submit" tone="primary">{{ __('pos::feedback.save') }}</x-ui.button>
            </form>
        </section>

        <section class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            @if ($rows->isEmpty())
                <p class="p-6 text-center text-sm text-(--color-ink-muted)" data-feedback-empty>{{ __('pos::feedback.empty') }}</p>
            @else
                <table class="w-full text-sm">
                    <thead class="bg-(--color-surface-sunken)">
                        <tr>
                            @foreach (['when', 'bill_no', 'customer', 'rating', 'comment', 'by'] as $col)
                                <th scope="col" class="px-3 py-2 text-start font-semibold">{{ __('pos::feedback.col.'.$col) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-t border-(--color-border)">
                                <td class="px-3 py-2 tabular-nums">{{ $row->created_at?->format('d-m-Y H:i') }}</td>
                                <td class="px-3 py-2">
                                    @if ($row->invoice)
                                        <a href="{{ route('sales.invoice.show', $row->invoice_id) }}" class="text-(--color-brand) underline">{{ $row->invoice->document_no }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-3 py-2">{{ $row->customer?->name() ?? '—' }}</td>
                                <td class="px-3 py-2 text-amber-500" aria-label="{{ $row->rating }}/5">{{ str_repeat('★', $row->rating) }}<span class="text-(--color-ink-muted)">{{ str_repeat('☆', 5 - $row->rating) }}</span></td>
                                <td class="px-3 py-2">{{ $row->comment ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $row->creator?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        <x-ui.list-totals :rows="$rows" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
