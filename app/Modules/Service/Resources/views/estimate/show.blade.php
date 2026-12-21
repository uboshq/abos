{{-- ⭐ সার্ভিসের ফাঁক ৮৬ — একটা এস্টিমেট: সারি, মোট, মেয়াদ; ছাপা আর "যন্ত্র এসেছে" --}}
<x-layouts.app :menu="$menu">
    <x-ui.errors />
    <x-slot:title>{{ $estimate->document_no }}</x-slot:title>

    <x-ui.page-header :more="\App\Modules\Service\Support\ServiceRowMenu::more((string) $estimate->document_no, [['label' => __('service::field.estimate_print'), 'icon' => 'printer', 'url' => route('service.estimate.print', ['estimate' => $estimate->id]), 'blank' => true]])"
                      :title="$estimate->document_no" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <section data-boxed data-estimate="{{ $estimate->id }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="flex flex-wrap items-center gap-2">
            <span class="font-semibold">{{ $estimate->customer_name }}</span>
            @if ($estimate->customer_phone)<span class="text-(--color-ink-muted)">{{ $estimate->customer_phone }}</span>@endif
            @if ($estimate->job_card_id)
                <x-ui.badge tone="success">{{ __('service::field.estimate_converted') }}</x-ui.badge>
            @elseif ($estimate->expired())
                <x-ui.badge tone="danger">{{ __('service::field.estimate_expired') }}</x-ui.badge>
            @endif
        </p>
        <p class="text-sm">{{ $estimate->deviceName() }}@if ($estimate->problem) · {{ $estimate->problem }}@endif</p>

        <table class="ui-list mt-3 w-full text-sm">
            <tbody>
                @foreach ($estimate->lines as $line)
                    <tr class="border-t border-(--color-border)">
                        <td>{{ $line['description'] }}</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $line['amount']) }}</td>
                    </tr>
                @endforeach
                <tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.estimate_total') }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $estimate->total) }}</td>
                </tr>
            </tbody>
        </table>
        @if ($estimate->valid_until)
            <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('service::field.estimate_valid_until') }}: {{ $estimate->valid_until->format('d/m/Y') }}</p>
        @endif

        <div class="mt-4 flex flex-wrap gap-2">
            <x-ui.button tone="secondary" icon="printer" :href="route('service.estimate.print', ['estimate' => $estimate->id])" target="_blank">{{ __('service::field.estimate_print') }}</x-ui.button>
            @if ($estimate->job_card_id)
                <x-ui.button tone="secondary" :href="route('service.job.show', ['job' => $estimate->job_card_id])">{{ $estimate->job?->document_no }}</x-ui.button>
            @else
                @can('create', \App\Modules\Service\Models\JobCard::class)
                    <form method="POST" action="{{ route('service.estimate.convert', ['estimate' => $estimate->id]) }}" data-estimate-convert>
                        @csrf
                        <x-ui.button type="submit" tone="primary">{{ __('service::field.estimate_convert') }}</x-ui.button>
                    </form>
                @endcan
            @endif
        </div>
    </section>
</x-layouts.app>
