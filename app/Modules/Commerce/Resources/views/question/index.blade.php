{{-- ⭐ E8 (8 Jan 2028) — পণ্যের প্রশ্নের সারি: অপেক্ষায় আগে; উত্তর দেওয়া বা লুকানো ([[QuestionController::index()]]) --}}
@php($canAnswer = auth()->user()?->can('commerce.question.answer') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::question.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <form method="GET" action="{{ route('commerce.question.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="status" :label="__('commerce::question.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(['pending', 'answered', 'hidden'])->mapWithKeys(fn ($s) => [$s => __('commerce::question.status.'.$s)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::question.show') }}</x-ui.button>
        </form>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::question.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::question.product') }}</th>
                            <th scope="col">{{ __('commerce::question.question') }}</th>
                            <th scope="col">{{ __('commerce::question.customer') }}</th>
                            <th scope="col">{{ __('commerce::question.status_label') }}</th>
                            @if ($canAnswer)<th scope="col"><span class="sr-only">{{ __('commerce::question.actions') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $q)
                            <tr>
                                <td>{{ $q->product?->name_en ?? '#'.$q->product_id }}<br><span class="text-xs text-(--color-ink-muted)">{{ $q->storefront?->code }}</span></td>
                                <td class="text-sm">
                                    {{ $q->body }}
                                    @if ($q->answer)
                                        <span class="block text-xs text-(--color-ink-muted)">{{ __('commerce::question.answer') }}: {{ $q->answer }}</span>
                                    @endif
                                </td>
                                <td>{{ $q->customer?->nameWithPoint() }}<br><span class="text-xs text-(--color-ink-muted)">{{ $q->created_at?->format('d M Y') }}</span></td>
                                <td>{{ __('commerce::question.status.'.$q->status) }}</td>
                                @if ($canAnswer)
                                    <td>
                                        <form method="POST" action="{{ route('commerce.question.decide', $q) }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            <textarea name="answer" rows="2" maxlength="1000" aria-label="{{ __('commerce::question.answer') }}" placeholder="{{ __('commerce::question.answer') }}"
                                                      class="w-64 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ $q->answer }}</textarea>
                                            <x-ui.button type="submit" name="act" value="answer" tone="secondary">{{ __('commerce::question.act.answer') }}</x-ui.button>
                                            @if ($q->status !== 'hidden')
                                                <x-ui.button type="submit" name="act" value="hide" tone="danger">{{ __('commerce::question.act.hide') }}</x-ui.button>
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
