{{--
    ⭐ রিটেইলের খাতা-দেখার এক ছাঁচ — রসিদ, রাখা বিল, বাতিল, ক্যাশের গরমিল, ক্যাশ ইন/আউট, ক্যাশিয়ার, কাউন্টার, রিঅর্ডার
    (মালিক, ১৭ ডিসেম্বর ২০২৬; [[RetailBooksController]])। ⓘ কেবল পড়া; ঘরের লেখা কন্ট্রোলার বানায়।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.'.$page) }}</x-slot:title>

    <div class="space-y-4" data-retail-book="{{ $page }}">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1">
                <h1 data-page-title class="text-xl font-semibold">{{ __('pos::menu.'.$page) }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::books.lead.'.$page) }}</p>
            </div>
            @if ($from !== null)
                <form method="GET" class="flex flex-wrap items-end gap-2" data-book-range>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::books.from') }}
                        <input type="date" name="from" value="{{ $from }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::books.to') }}
                        <input type="date" name="to" value="{{ $to }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    </label>
                    <x-ui.button type="submit">{{ __('pos::books.show') }}</x-ui.button>
                </form>
            @endif
            @if ($search !== null)
                <form method="GET" class="flex items-end gap-2" data-book-search role="search">
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::books.search') }}
                        <input type="search" name="q" value="{{ $search }}" autocomplete="off" spellcheck="false" class="w-72 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    </label>
                    <x-ui.button type="submit">{{ __('pos::books.show') }}</x-ui.button>
                </form>
            @endif
            @if ($action !== null)
                <x-ui.button :href="$action['href']" tone="primary" data-book-action>{{ $action['text'] }}</x-ui.button>
            @endif
        </div>

        <section class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            @if ($rows->isEmpty())
                <p class="p-6 text-center text-sm text-(--color-ink-muted)" data-book-empty>{{ __('pos::books.empty') }}</p>
            @else
                <table class="w-full text-sm">
                    <thead class="bg-(--color-surface-sunken) text-(--color-ink-muted)">
                        <tr>
                            @foreach ($columns as $column)
                                <th scope="col" class="px-3 py-2 text-start font-semibold">{{ $column === '' ? '' : __('pos::books.col.'.$column) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--color-border)">
                        @foreach ($rows as $row)
                            <tr data-book-row>
                                @foreach ($row as $cell)
                                    @php($c = is_array($cell) ? $cell : ['text' => $cell])
                                    @php($tone = match ($c['tone'] ?? null) { 'ok' => 'text-(--color-success)', 'bad' => 'text-(--color-danger) font-semibold', 'warn' => 'text-(--color-warning)', 'muted' => 'text-(--color-ink-muted)', default => '' })
                                    <td class="px-3 py-2 {{ ($c['num'] ?? false) ? 'text-end tabular-nums' : '' }} {{ $tone }}">
                                        @if (isset($c['href']))
                                            <a href="{{ $c['href'] }}" class="font-medium text-(--color-link) hover:underline" @if ($c['blank'] ?? false) target="_blank" rel="noopener" @endif>{{ $c['text'] }}</a>
                                        @else
                                            {{ $c['text'] ?? '' }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($limit !== null && $rows->count() >= $limit)
                    <p class="border-t border-(--color-border) px-3 py-2 text-xs text-(--color-ink-muted)">{{ __('pos::books.limited', ['n' => $limit]) }}</p>
                @endif
                @if (($pager ?? null) !== null)
                    <x-ui.list-totals :rows="$pager" />
                    <x-ui.pager :rows="$pager" />
                @endif
            @endif
        </section>
    </div>
</x-layouts.app>
