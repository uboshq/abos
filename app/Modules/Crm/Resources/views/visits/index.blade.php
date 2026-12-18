{{-- ⭐ CRM তৃতীয় ফাঁক ১৮ — সম্মতি দেওয়া দর্শকেরা ([[VisitController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::visits.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::visits.title')" :subtitle="__('crm::visits.title_note', ['days' => \App\Modules\Crm\Services\SiteTracker::KEEP_DAYS])" />
    </x-slot:header>

    <section data-boxed data-visits-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::visits.visitors') }}</p><p class="font-semibold tabular-nums">{{ $totals['visitors'] }}</p></div>
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::visits.chatted') }}</p><p class="font-semibold tabular-nums">{{ $totals['chatted'] }}</p></div>
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::visits.views_30') }}</p><p class="font-semibold tabular-nums">{{ $totals['views_30'] }}</p></div>
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::visits.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::visits.visitor') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::visits.site') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::visits.views') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::visits.last_seen') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::visits.chat') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr data-visitor="{{ $row->public_id }}">
                            <td><a class="text-(--color-link) underline" href="{{ route('crm.visits.show', $row->id) }}">{{ __('crm::visits.visitor_no', ['no' => $row->id]) }}</a></td>
                            <td>{{ $row->widget?->name }}</td>
                            <td class="text-right tabular-nums">{{ $row->views }}</td>
                            <td class="tabular-nums">{{ $row->last_seen_at?->format('d M Y H:i') }}</td>
                            <td>
                                @if ($row->conversation_id)
                                    <a class="text-(--color-link) underline" href="{{ route('crm.inbox.show', $row->conversation_id) }}">{{ __('crm::visits.open_chat') }}</a>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>
