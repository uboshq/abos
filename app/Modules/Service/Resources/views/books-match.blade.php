{{-- ⭐ সার্ভিসের ফাঁক ২০৫, ২০৬ — সার্ভিসের দায় খাতার সাথে ([[BooksMatchController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.books_match_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.books_match_title')" :subtitle="__('service::field.books_match_hint')" />

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (['deposits' => $deposits, 'packages' => $packages] as $part => $m)
            <section data-boxed data-books-{{ $part }} data-gap="{{ bccomp($m['gap'], '0', 4) === 0 ? 'none' : 'some' }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 font-semibold">{{ __('service::field.books_match_is.'.$part) }}</h2>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.books_match_service') }}</dt>
                    <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($m['service']) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.books_match_ledger') }}</dt>
                    <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($m['ledger']) }}</dd>
                    <dt class="font-semibold">{{ __('service::field.books_match_gap') }}</dt>
                    <dd class="text-end">
                        <x-ui.badge :tone="bccomp($m['gap'], '0', 4) === 0 ? 'success' : 'danger'">{{ \App\Core\Support\Money::format($m['gap']) }}</x-ui.badge>
                    </dd>
                    @if ($part === 'packages' && bccomp($m['expired'], '0', 4) > 0)
                        <dt class="text-(--color-ink-muted)">{{ __('service::field.books_match_expired') }}</dt>
                        <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($m['expired']) }}</dd>
                    @endif
                </dl>
            </section>
        @endforeach
    </div>

    <section data-boxed data-books-deposit-rows class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.books_match_held') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('service::field.books_match_rows_branch') }}</p>
        @if ($deposits['rows']->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.books_match_since') }}</th>
                    <th class="text-end">{{ __('service::field.books_match_deposit') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($deposits['rows'] as $i)
                        <tr class="border-t border-(--color-border)" data-held-deposit="{{ $i->id }}">
                            <td>@if ($i->job)<a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $i->job->id]) }}">{{ $i->job->document_no }}</a>@endif</td>
                            <td>{{ $i->issued_at?->format('d/m/Y') }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $i->deposit_amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="2">{{ __('service::field.books_match_rows', ['n' => $deposits['rows']->count()]) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $deposits['rows']->reduce(fn (string $s, $i) => bcadd($s, (string) $i->deposit_amount, 4), '0')) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>
</x-layouts.app>
