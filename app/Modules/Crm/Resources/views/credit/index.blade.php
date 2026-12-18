{{--
    ⭐ C7 — জেতা চুক্তির কৃতিত্ব, মাসে ([[DealCreditController]])। ⛔ কমিশনের টাকা নয় — কেবল কার নামে কত বিক্রি।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::credit.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::credit.title')" :subtitle="__('crm::credit.note')" />
    </x-slot:header>

    <form method="GET" action="{{ route('crm.credit.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.month name="month" :value="$ym" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::credit.show') }}</x-ui.button>
    </form>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-list w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::credit.person') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::credit.deals') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::credit.credit') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td class="text-right tabular-nums">{{ $row['deals'] }}</td>
                        <td class="text-right"><x-ui.amount :value="$row['credit']" /></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-(--color-ink-muted)">{{ __('crm::credit.none') }}</td></tr>
                @endforelse
            </tbody>
            @if ($canManage)
                <tfoot>
                    <tr>
                        <th scope="row" colspan="2" class="text-right font-normal">{{ __('crm::credit.unassigned') }}</th>
                        <td class="text-right"><x-ui.amount :value="$unassigned" /></td>
                    </tr>
                    <tr>
                        <th scope="row" colspan="2" class="text-right">{{ __('crm::credit.total') }}</th>
                        <td class="text-right font-semibold"><x-ui.amount :value="$total" /></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </section>
</x-layouts.app>
