{{-- ⭐ CRM পঞ্চম ফাঁক ৩১ — আজকের কাজ ([[TodayController]], [[TodayList]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::today.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::today.title')" :subtitle="__('crm::today.title_note')" />
    </x-slot:header>

    @if ($all)
        <form method="GET" action="{{ route('crm.today.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
            <x-ui.select name="who" id="today-who" :label="__('crm::today.who')" :options="$team" :selected="$who" />
            <x-ui.button type="submit" tone="primary">{{ __('crm::today.show') }}</x-ui.button>
        </form>
    @endif

    <p data-today-totals class="mb-4 text-sm">{{ __('crm::today.totals', $counts) }}</p>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::today.nothing')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::today.kind') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::today.what') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::today.why') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr data-today-row="{{ $row['kind'] }}">
                            <td><x-ui.badge :tone="$row['kind'] === 'task' ? 'info' : ($row['kind'] === 'deal' ? 'pending' : 'danger')">{{ __('crm::today.kinds.' . $row['kind']) }}</x-ui.badge></td>
                            <td>
                                @if ($row['url'] !== null)
                                    <a class="text-(--color-link) hover:underline" href="{{ $row['url'] }}">{{ $row['title'] }}</a>
                                @else
                                    {{ $row['title'] }}
                                @endif
                                <span class="block text-xs text-(--color-ink-muted)">{{ $row['sub'] }}</span>
                            </td>
                            <td class="text-xs" data-today-why>
                                {{ collect($row['why'])->map(fn ($w) => str_starts_with($w['code'], 'health:')
                                    ? __('crm::health.reasons.' . substr($w['code'], 7))
                                    : __('crm::today.why_' . $w['code'], ['n' => $w['n'] ?? '']))->join(' · ') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>
