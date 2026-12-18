{{-- ⭐ সার্ভিসের ফাঁক ১৯১ — বেঞ্চের যন্ত্রাংশ তোলার তালিকা ([[PickListController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.picklist_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.picklist_title')" :subtitle="now()->format('d/m/Y H:i')" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2 print:hidden">
        <div class="w-56"><x-ui.select name="technician" :label="__('service::field.technician')" :options="$technicians" :selected="$technician" placeholder="—" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed data-picklist class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rows->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.picklist_empty') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.picklist_store') }}</th>
                    <th class="text-start">{{ __('service::field.picklist_place') }}</th>
                    <th class="text-start">{{ __('service::field.picklist_part') }}</th>
                    <th class="text-end">{{ __('service::field.qty') }}</th>
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.technician') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr class="border-t border-(--color-border)" data-pick-row="{{ $r['job']->id }}-{{ $r['product']?->id }}">
                            <td>{{ $r['warehouse'] }}</td>
                            <td>{{ $r['place'] }}</td>
                            <td>{{ $r['product']?->code }} · {{ $r['product']?->name() }}</td>
                            <td class="text-end tabular-nums">{{ $r['qty'] }}</td>
                            <td><a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $r['job']->id]) }}">{{ $r['job']->document_no }}</a>{{ $r['job']->bin ? ' · '.$r['job']->bin : '' }}</td>
                            <td>{{ $r['job']->technician?->name() ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="3">{{ __('service::field.picklist_lines', ['n' => $rows->count(), 'jobs' => $rows->pluck('job.id')->unique()->count()]) }}</td>
                    <td></td><td></td><td></td>
                </tr></tfoot>
            </table>
        @endif
    </section>
</x-layouts.app>
