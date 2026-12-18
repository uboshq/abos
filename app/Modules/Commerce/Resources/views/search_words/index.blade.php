{{-- ⭐ গ্যাপ ১৫ — দোকানের খোঁজের সমার্থক শব্দ ([[SearchWordController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::search_words.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::search_words.intro') }}</p>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::search_words.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::search_words.col.shop') }}</th>
                            <th scope="col">{{ __('commerce::search_words.col.words') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::search_words.stop') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $w)
                            <tr>
                                <td>{{ $w->storefront?->code }}</td>
                                <td>{{ $w->words }}</td>
                                @if ($canManage)
                                    <td>
                                        <form method="POST" action="{{ route('commerce.search_word.destroy', $w) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-sm underline">{{ __('commerce::search_words.stop') }}</button>
                                        </form>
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

        @if ($canManage && $shops->isNotEmpty())
            <section data-boxed aria-labelledby="words-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="words-form-h" class="font-semibold">{{ __('commerce::search_words.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.search_word.store') }}" class="grid gap-3 md:grid-cols-3">
                    @csrf
                    <x-ui.select name="storefront_id" :label="__('commerce::search_words.col.shop')" :options="$shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()"
                                 :selected="old('storefront_id')" required />
                    <x-ui.field name="words" :label="__('commerce::search_words.col.words')" :value="old('words')" maxlength="500" required
                                :hint="__('commerce::search_words.hint')" />
                    <div class="flex items-end">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::search_words.save') }}</x-ui.button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
