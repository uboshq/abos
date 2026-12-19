{{-- ⭐ কর্পোরেট বাকি (পরিকল্পনার সারি ৫৭) — প্রতিষ্ঠানের খাতাগুলো আর নতুন খাতা খোলা ([[\App\Modules\Beauty\Http\Controllers\CorporateController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::corporate.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::corporate.title')" :subtitle="__('beauty::corporate.hint')" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-corporate-status>{{ session('status') }}</p> @endif
    <x-ui.errors />

    <form method="POST" action="{{ route('beauty.corporate.store') }}" class="print-hide mb-4 flex flex-wrap items-end gap-2" data-corporate-open>
        @csrf
        <x-ui.field name="customer" id="corporate-customer" :label="__('beauty::corporate.customer')" />
        <x-ui.field name="member_monthly_limit" id="corporate-limit" inputmode="decimal" :label="__('beauty::corporate.limit')" />
        <x-ui.button type="submit">{{ __('beauty::corporate.open') }}</x-ui.button>
    </form>

    <section data-boxed data-corporate-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        @if ($rows === [])
            <x-ui.empty-state :message="__('beauty::corporate.none')" />
        @else
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-left">{{ __('beauty::corporate.company') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::corporate.members') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::corporate.limit') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::corporate.this_month') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::corporate.state') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr data-corporate-row="{{ $r['public_id'] }}">
                            <td><a href="{{ route('beauty.corporate.show', $r['public_id']) }}" class="text-(--color-link) hover:underline">{{ $r['company'] }}</a></td>
                            <td class="text-right tabular-nums">{{ $r['members'] }}</td>
                            <td class="text-right tabular-nums">{{ $r['limit'] !== null ? \App\Core\Support\Money::format($r['limit']) : '—' }}</td>
                            <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($r['month']) }}</td>
                            <td>{{ $r['active'] ? __('beauty::corporate.active') : __('beauty::corporate.closed') }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="font-semibold">
                    <td>{{ __('beauty::corporate.total') }}</td>
                    <td class="text-right tabular-nums">{{ array_sum(array_column($rows, 'members')) }}</td>
                    <td></td>
                    <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($total) }}</td>
                    <td></td>
                </tr></tfoot>
            </table>
            <x-ui.list-totals :rows="count($rows)" :totals="[['label' => __('beauty::corporate.this_month'), 'value' => \App\Core\Support\Money::format($total)]]" />
        @endif
    </section>
</x-layouts.app>
