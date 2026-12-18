{{-- ⭐ গ্যাপ ৪৯ — ছেড়ে যাওয়া চেকআউট ([[AbandonedCartController]]); কেবল দেখা --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::menu.abandoned') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        <p class="text-sm text-(--color-ink-muted)" data-recovery>{{ __('commerce::abandoned.recovery', ['converted' => $recent['converted'], 'all' => $recent['all'], 'days' => 30]) }}</p>

        <form method="GET" class="flex flex-wrap items-center gap-2 text-sm">
            <label for="abandoned-status">{{ __('commerce::abandoned.status_label') }}</label>
            <select id="abandoned-status" name="status" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                @foreach (\App\Modules\Commerce\Http\Controllers\AbandonedCartController::STATUSES as $s)
                    <option value="{{ $s }}" @selected($status === $s)>{{ __('commerce::abandoned.status.'.$s) }}</option>
                @endforeach
            </select>
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::abandoned.show') }}</x-ui.button>
        </form>

        <section data-boxed data-abandoned class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::abandoned.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::abandoned.when') }}</th>
                            <th scope="col">{{ __('commerce::abandoned.shop') }}</th>
                            <th scope="col">{{ __('commerce::abandoned.buyer') }}</th>
                            <th scope="col">{{ __('commerce::abandoned.phone') }}</th>
                            <th scope="col">{{ __('commerce::abandoned.items') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::abandoned.reminders') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $c)
                            <tr data-cart="{{ $c->public_id }}">
                                <td class="whitespace-nowrap tabular-nums">{{ $c->updated_at?->format('d M Y H:i') }}</td>
                                <td>{{ $c->storefront?->code }}</td>
                                <td>{{ $c->customer ? $c->customer->code.' · '.$c->customer->nameWithPoint() : ($c->name ?? '—') }}</td>
                                <td class="tabular-nums">
                                    @if ($c->consent)
                                        <a href="tel:{{ $c->phone }}" class="text-(--color-link) underline-offset-2 hover:underline">{{ $c->phone }}</a>
                                    @else
                                        <span title="{{ __('commerce::abandoned.no_consent') }}">{{ \App\Modules\Commerce\Http\Controllers\AbandonedCartController::masked($c->phone) }}</span>
                                    @endif
                                </td>
                                <td class="text-xs">
                                    @foreach ((array) $c->lines as $l)
                                        <span class="block">{{ $names[(int) ($l['product_id'] ?? 0)] ?? '#'.($l['product_id'] ?? '') }} × {{ rtrim(rtrim((string) ($l['qty'] ?? ''), '0'), '.') }}</span>
                                    @endforeach
                                </td>
                                <td class="text-end tabular-nums">{{ (int) $c->reminders }}</td>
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
