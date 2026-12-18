{{-- ⭐ CRM তৃতীয় ফাঁক ১৭ — সামনের মাসগুলোর আয়ের কিস্তি ([[RevenueController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::revenue.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::revenue.title')" :subtitle="__('crm::revenue.title_note')" />
    </x-slot:header>

    <x-ui.errors />

    <div class="mb-4 flex flex-wrap items-end gap-4">
        <form method="GET" action="{{ route('crm.revenue.index') }}" class="flex items-end gap-2">
            <label class="flex flex-col gap-1 text-sm">{{ __('crm::revenue.from') }}
                <x-ui.month name="from" :value="$from->format('Y-m')" :ahead="36" />
            </label>
            <x-ui.button type="submit">{{ __('crm::revenue.show') }}</x-ui.button>
        </form>
        @can('crm.revenue.manage')
            <form method="POST" action="{{ route('crm.revenue.find') }}" class="flex items-end gap-2">
                @csrf
                <x-ui.field name="document_no" :label="__('crm::revenue.deal_no')" :value="old('document_no')" />
                <x-ui.button type="submit">{{ __('crm::revenue.open_deal') }}</x-ui.button>
            </form>
        @endcan
    </div>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-grid w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::revenue.month') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::revenue.open') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::revenue.won') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($months as $ym => $m)
                    <tr>
                        <td>{{ \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $ym . '-01')->translatedFormat('M Y') }}</td>
                        <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($m['open']) }}</td>
                        <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($m['won']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><th scope="row" class="text-left">{{ __('crm::revenue.total') }}</th><td colspan="2" class="text-right font-semibold tabular-nums">{{ \App\Core\Support\Money::format($total) }}</td></tr>
            </tfoot>
        </table>
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::revenue.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::revenue.deal') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::revenue.state') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::revenue.in_window') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td><a class="text-(--color-link) underline" href="{{ route('crm.revenue.show', $row['id']) }}">{{ $row['document_no'] }}</a> · {{ $row['title'] }}</td>
                            <td><x-ui.badge :tone="$row['state'] === 'won' ? 'success' : 'pending'">{{ __('crm::revenue.states.' . $row['state']) }}</x-ui.badge></td>
                            <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>
