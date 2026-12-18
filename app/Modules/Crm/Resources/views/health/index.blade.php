{{-- ⭐ CRM তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য, কম স্কোর আগে ([[HealthController]], [[CustomerHealth]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::health.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::health.title')" :subtitle="__('crm::health.title_note')" />
    </x-slot:header>

    <section data-boxed data-health-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
        @foreach ($totals as $key => $count)
            <a href="{{ route('crm.health.index', ['band' => $key]) }}" class="block">
                <p class="text-xs text-(--color-ink-muted)">{{ __('crm::health.bands.' . $key) }}</p>
                <p class="font-semibold tabular-nums">{{ $count }}</p>
            </a>
        @endforeach
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::health.average') }}</p><p class="font-semibold tabular-nums">{{ $average }}</p></div>
    </section>

    @if ($band)
        <p class="mb-3 text-sm">{{ __('crm::health.showing', ['band' => __('crm::health.bands.' . $band)]) }}
            <a class="text-(--color-link) underline" href="{{ route('crm.health.index') }}">{{ __('crm::health.all') }}</a></p>
    @endif

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::health.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::health.customer') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::health.score') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::health.band') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::health.why') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::health.as_of') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr data-health="{{ $row->public_id }}">
                            <td><a class="text-(--color-link) underline" href="{{ route('customer.show', $row->customer_id) }}">{{ $row->customer?->name() }}</a></td>
                            <td class="text-right tabular-nums">{{ $row->score }}</td>
                            <td>
                                {{ __('crm::health.bands.' . $row->band) }}
                                @if ($row->band === 'at_risk' && $row->previous_band !== null && $row->band_changed_at?->greaterThan($fresh))
                                    <x-ui.badge>{{ __('crm::health.newly') }}</x-ui.badge>
                                @endif
                            </td>
                            <td class="text-xs">{{ collect($row->reasons)->map(fn ($r) => __('crm::health.reasons.' . $r['code']) . ' (' . ($r['points'] > 0 ? '+' : '') . $r['points'] . ')')->join(' · ') }}</td>
                            <td class="tabular-nums">{{ $row->computed_at?->format('d M Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>
