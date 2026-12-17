{{-- ওয়েবসাইটের চ্যাট-উইজেট — তালিকা, পাতা ভাগ, মোট ([[ChatWidgetController]]); বার্তা পড়া হয় ইনবক্সে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::chat.widgets') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::chat.widgets')" :subtitle="__('crm::chat.widgets_note')" />
    </x-slot:header>

    <section data-boxed data-chat-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::chat.total') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['all'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::chat.active') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['active'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::chat.chats') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['chats'] }}</p>
        </div>
    </section>

    <div class="mb-3 flex flex-wrap gap-2">
        <x-ui.button tone="primary" icon="plus" :href="route('crm.chat.create')">{{ __('crm::chat.new') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('crm.inbox.index')">{{ __('crm::chat.open_inbox') }}</x-ui.button>
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($widgets->isEmpty())
            <x-ui.empty-state :message="__('crm::chat.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::chat.name') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::chat.branch') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::chat.origins') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::chat.state') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($widgets as $widget)
                        <tr>
                            <td><a class="text-(--color-link) hover:underline" href="{{ route('crm.chat.show', $widget->id) }}">{{ $widget->name }}</a></td>
                            <td>{{ $widget->branch?->name() ?? '—' }}</td>
                            <td>{{ implode(', ', $widget->originList()) }}</td>
                            <td>
                                <x-ui.badge :tone="$widget->is_active ? 'success' : 'neutral'">{{ $widget->is_active ? __('crm::chat.on') : __('crm::chat.off') }}</x-ui.badge>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$widgets" />
        @endif
    </section>
</x-layouts.app>
