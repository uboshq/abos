{{-- ⭐ ৪৮ — গ্রাহকের পুরো টাইমলাইন: ধরন আর তারিখে ছাঁকা, পাতায় পাতায় ([[CustomerTimelineController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::timeline.panel_title') }} — {{ $customer->name() }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::timeline.panel_title')" :subtitle="$customer->name()" />
    </x-slot:header>

    <form method="GET" action="{{ route('crm.timeline.show', $customer->id) }}" data-timeline-filter
          class="mb-4 space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <fieldset class="flex flex-wrap gap-3 text-sm">
            <legend class="mb-1 font-medium">{{ __('crm::timeline.filter_kinds') }}</legend>
            @foreach (\App\Modules\Crm\Services\CustomerTimeline::KINDS as $k)
                <label class="flex items-center gap-1">
                    <input type="checkbox" name="kinds[]" value="{{ $k }}" @checked(in_array($k, $kinds, true))>
                    {{ __('crm::timeline.kind.' . $k) }}
                </label>
            @endforeach
        </fieldset>
        <div class="flex flex-wrap items-end gap-3">
            <x-ui.field name="from" type="date" :label="__('crm::timeline.from')" :value="$from" />
            <x-ui.field name="to" type="date" :label="__('crm::timeline.to')" :value="$to" />
            <x-ui.button type="submit" tone="primary">{{ __('crm::timeline.apply') }}</x-ui.button>
        </div>
    </form>

    <p data-timeline-totals class="mb-2 text-sm">{{ __('crm::timeline.total_rows', ['n' => $totals['rows']]) }}</p>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($entries->isEmpty())
            <x-ui.empty-state :message="__('crm::timeline.panel_none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::timeline.when') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::timeline.what') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::timeline.paper') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::timeline.amount') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::timeline.about') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $e)
                        <tr data-timeline-kind="{{ $e->kind }}">
                            <td class="tabular-nums">{{ $e->at->format('d M Y, H:i') }}</td>
                            <td>
                                {{ __('crm::timeline.kind.' . $e->kind) }}
                                @if ($e->status === 'cancelled')
                                    <x-ui.badge tone="draft">{{ __('crm::timeline.cancelled') }}</x-ui.badge>
                                @endif
                            </td>
                            <td class="tabular-nums">{{ $e->documentNo ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $e->amount === null ? '—' : rtrim(rtrim($e->amount, '0'), '.') }}</td>
                            <td><span class="block max-w-md truncate" title="{{ $e->note }}">{{ $e->note ?? '' }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$entries" />
        @endif
    </section>
</x-layouts.app>
