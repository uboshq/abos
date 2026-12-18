{{--
    বিক্রির পূর্বাভাস — এক মাস, জন প্রতি। কেবল-দেখার মানুষ নিজের সারি; manage চাবিতে সবার, বদল, তালা।
    নিয়ম [[Forecasts]]-এ; এখানে কেবল চেহারা।
--}}
@php
    $ym = $month->format('Y-m');
    $kinds = ['commit' => __('crm::forecast.kinds.commit'), 'best_case' => __('crm::forecast.kinds.best_case')];
    $cols = ['won', 'commit', 'best_case', 'pipeline', 'weighted'];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::forecast.forecast') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::forecast.forecast') . ' · ' . $month->format('M Y')" :subtitle="__('crm::forecast.forecast_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <form method="GET" action="{{ route('crm.forecast.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.month name="month" :value="$ym" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::forecast.show') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('crm.forecast.products', ['month' => $ym])">{{ __('crm::forecast.by_product') }}</x-ui.button>
        @if ($canManage)
            <x-ui.button tone="secondary" :href="route('crm.forecast.categories')">{{ __('crm::forecast.categories') }}</x-ui.button>
        @endif
    </form>

    @if ($locked)
        <p class="mb-4 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm" data-forecast-locked>
            {{ __('crm::forecast.locked') }}
        </p>
    @endif

    <section data-boxed class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <table class="ui-list w-full text-sm">
            <thead>
                <tr class="text-start text-(--color-ink-muted)">
                    <th scope="col" class="text-start">{{ __('crm::forecast.person') }}</th>
                    @foreach ($cols as $col)
                        <th scope="col" class="text-end">{{ __('crm::forecast.col.' . $col) }}</th>
                    @endforeach
                    <th scope="col" class="text-end">{{ __('crm::forecast.own_call') }}</th>
                    <th scope="col" class="text-end">{{ __('crm::forecast.adjusted') }}</th>
                    <th scope="col" class="text-end">{{ __('crm::forecast.final') }}</th>
                    @if ($hasQuotas)
                        <th scope="col" class="text-end">{{ __('crm::forecast.quota') }}</th>
                        <th scope="col" class="text-end">{{ __('crm::forecast.achieved') }}</th>
                        <th scope="col" class="text-end">{{ __('crm::forecast.reach') }}</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-(--color-border)" data-forecast-row="{{ $row['user_id'] }}">
                        <td>{{ $row['name'] }}</td>
                        @foreach ($cols as $col)
                            <td class="text-end"><x-ui.amount :value="$row['figures'][$col]" dash-on-zero /></td>
                        @endforeach
                        <td class="text-end">
                            @if ($row['own'])
                                <x-ui.amount :value="$row['own']->amount" />
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-end">
                            @if ($row['adjusted'])
                                <span title="{{ $row['adjusted']->reason }}"><x-ui.amount :value="$row['adjusted']->amount" /></span>
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-end font-semibold">
                            @if ($row['final'])
                                <x-ui.amount :value="$row['final']->final_amount" />
                            @else
                                -
                            @endif
                        </td>
                        @if ($hasQuotas)
                            <td class="text-end" data-quota>
                                @if ($row['quota'] !== null)
                                    <x-ui.amount :value="$row['quota']" />
                                @else
                                    -
                                @endif
                            </td>
                            <td class="text-end" data-achieved><x-ui.amount :value="$row['achieved']" dash-on-zero /></td>
                            <td class="text-end tabular-nums" data-reach>{{ $row['reach_pct'] !== null ? $row['reach_pct'] . '%' : '-' }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $hasQuotas ? 12 : 9 }}" class="text-(--color-ink-muted)">{{ __('crm::forecast.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @unless ($locked)
        <div class="grid gap-4 lg:grid-cols-2">
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('crm::forecast.my_call') }}</h2>
                <form method="POST" action="{{ route('crm.forecast.call') }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="month" value="{{ $ym }}">
                    <x-ui.field name="amount" inputmode="decimal" :label="__('crm::forecast.amount')" required :value="old('amount')" />
                    <x-ui.select name="category" :label="__('crm::forecast.kind')" :options="$kinds" :selected="old('category', 'commit')" />
                    <x-ui.button type="submit" tone="primary">{{ __('crm::forecast.give_call') }}</x-ui.button>
                </form>
            </section>

            @if ($canManage)
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-3 font-semibold">{{ __('crm::forecast.adjust') }}</h2>
                    <form method="POST" action="{{ route('crm.forecast.call') }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="month" value="{{ $ym }}">
                        <x-ui.select name="subject_user_id" :label="__('crm::forecast.person')" :options="$team" required
                                     :placeholder="__('core.form.choose')" :selected="old('subject_user_id')" />
                        <x-ui.field name="amount" inputmode="decimal" :label="__('crm::forecast.amount')" required :value="old('amount')" />
                        <x-ui.select name="category" :label="__('crm::forecast.kind')" :options="$kinds" :selected="old('category', 'commit')" />
                        <x-ui.field name="reason" :label="__('crm::forecast.reason')" :hint="__('crm::forecast.adjust_hint')" :value="old('reason')" />
                        <x-ui.button type="submit" tone="secondary">{{ __('crm::forecast.give_call') }}</x-ui.button>
                    </form>

                    <form method="POST" action="{{ route('crm.forecast.lock') }}" class="mt-4 space-y-2 border-t border-(--color-border) pt-4">
                        @csrf
                        <input type="hidden" name="month" value="{{ $ym }}">
                        <p class="text-xs text-(--color-ink-muted)">{{ __('crm::forecast.lock_hint') }}</p>
                        <x-ui.button type="submit" tone="danger">{{ __('crm::forecast.lock') }}</x-ui.button>
                    </form>
                </section>
            @endif
        </div>
    @endunless
</x-layouts.app>
