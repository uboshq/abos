{{-- ⭐ CRM চতুর্থ ফাঁক ২২ — স্পিড-টু-লিড ([[SpeedToLeadController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::speed.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::speed.title')" :subtitle="__('crm::speed.title_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="GET" action="{{ route('crm.speed.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <x-ui.field name="from" id="speed-from" type="date" :label="__('crm::speed.from')" :value="$from->toDateString()" />
        <x-ui.field name="to" id="speed-to" type="date" :label="__('crm::speed.to')" :value="$to->toDateString()" />
        <x-ui.select name="owner" id="speed-owner" :label="__('crm::speed.owner')" :options="['' => __('crm::speed.everyone')] + $people" :selected="$owner" />
        <x-ui.button type="submit" tone="primary">{{ __('crm::speed.show') }}</x-ui.button>
    </form>

    <p data-speed-totals class="mb-4 text-sm">{{ __('crm::speed.totals', [
        'leads' => $all['leads'], 'touched' => $all['touched'], 'waiting' => $all['waiting'],
        'median' => $all['median'] !== null ? __('crm::speed.minutes', ['n' => $all['median']]) : '—',
        'hour' => $all['hour'] ?? '—', 'day' => $all['day'] ?? '—',
    ]) }}</p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::speed.by_person') }}</h2>
        @if ($board === [])
            <x-ui.empty-state :message="__('crm::speed.no_leads')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::speed.owner') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::speed.leads') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::speed.touched') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::speed.waiting') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::speed.median') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::speed.in_hour') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::speed.in_day') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($board as $p)
                        <tr>
                            <td>{{ $p['owner'] ?? __('crm::speed.nobody') }}</td>
                            <td class="text-right tabular-nums">{{ $p['leads'] }}</td>
                            <td class="text-right tabular-nums">{{ $p['touched'] }}</td>
                            <td class="text-right tabular-nums">{{ $p['waiting'] }}</td>
                            <td class="text-right tabular-nums">{{ $p['median'] !== null ? __('crm::speed.minutes', ['n' => $p['median']]) : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $p['hour'] !== null ? $p['hour'] . '%' : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $p['day'] !== null ? $p['day'] . '%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::speed.untouched') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::speed.untouched_note') }}</p>
        @if ($waiting->isEmpty())
            <x-ui.empty-state :message="__('crm::speed.all_touched')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::speed.lead') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::speed.owner') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::speed.came_in') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($waiting as $r)
                        <tr data-lead="{{ $r['document_no'] }}">
                            <td>{{ $r['document_no'] }}<span class="block text-xs text-(--color-ink-muted)">{{ $r['name'] }}</span></td>
                            <td>{{ $r['owner'] ?? __('crm::speed.nobody') }}</td>
                            <td class="tabular-nums">{{ \Carbon\CarbonImmutable::parse($r['created_at'])->format('d M Y, H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$waiting" />
        @endif
    </section>
</x-layouts.app>
