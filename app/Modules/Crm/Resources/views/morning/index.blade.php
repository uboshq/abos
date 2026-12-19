{{-- ⭐ CRM পঞ্চম ফাঁক ৩৫ — মালিকের সকালের এক পাতা ([[MorningController]], [[MorningPage]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::morning.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::morning.title')" :subtitle="__('crm::morning.title_note', ['date' => $page['day']])" />
    </x-slot:header>

    <form method="GET" action="{{ route('crm.morning.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.field name="day" type="date" :max="$yesterday" :label="__('crm::morning.day')" :value="$page['day']" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::morning.show') }}</x-ui.button>
    </form>

    <section data-boxed data-morning-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
        <div data-morning="leads">
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::morning.leads') }}</p>
            <p class="font-semibold tabular-nums">{{ $page['leads']['new'] }}</p>
        </div>
        <div data-morning="deals">
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::morning.deals') }}</p>
            <p class="font-semibold tabular-nums">{{ __('crm::morning.deals_line', ['new' => $page['deals']['new'], 'won' => $page['deals']['won'], 'lost' => $page['deals']['lost']]) }}</p>
            <p class="text-xs tabular-nums">{{ __('crm::morning.won_value', ['amount' => \App\Core\Support\Money::format($page['deals']['won_value'])]) }}</p>
        </div>
        <div data-morning="tickets">
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::morning.tickets') }}</p>
            <p class="font-semibold tabular-nums">{{ __('crm::morning.tickets_line', ['new' => $page['tickets']['new'], 'resolved' => $page['tickets']['resolved'], 'escalated' => $page['tickets']['escalated']]) }}</p>
        </div>
        <div data-morning="returns">
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::morning.returns') }}</p>
            @if ($page['sales'] === null)
                <p class="text-sm">{{ __('crm::morning.sales_off') }}</p>
            @else
                <p class="font-semibold tabular-nums">{{ \App\Core\Support\Money::format($page['sales']['returned']) }}</p>
                <p class="text-xs tabular-nums">{{ __('crm::morning.sales_line', ['n' => $page['sales']['count'], 'amount' => \App\Core\Support\Money::format($page['sales']['net'])]) }}</p>
            @endif
        </div>
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::morning.problems') }}</h2>
        @if ($page['problems'] === [])
            <x-ui.empty-state :message="__('crm::morning.no_problems')" />
        @else
            <ul class="space-y-2 text-sm">
                @foreach ($page['problems'] as $p)
                    <li data-morning-problem="{{ $p['code'] }}" class="flex flex-wrap items-center gap-2">
                        <x-ui.badge tone="danger">{{ $p['n'] }}</x-ui.badge>
                        <span>{{ __('crm::morning.why.' . $p['code'], ['n' => $p['n']]) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
