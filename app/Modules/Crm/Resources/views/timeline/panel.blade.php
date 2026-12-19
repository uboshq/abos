{{-- গ্রাহকের পাতায় ৩৬০° টাইমলাইন ([[CrmPanels]], [[CustomerTimeline]]) — নতুন আগে, শেষ ৫০টা --}}
<section data-customer-timeline class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="font-semibold">{{ __('crm::timeline.panel_title') }}</h2>
    <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::timeline.panel_note') }}
        @isset($customerId)
            · <a data-timeline-all class="text-(--color-link) hover:underline" href="{{ route('crm.timeline.show', $customerId) }}">{{ __('crm::timeline.see_all') }}</a>
        @endisset
    </p>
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
    @endif
</section>
