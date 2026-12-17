{{-- একটা চ্যাট-উইজেট — সাইটে বসানোর লেখা, সাইটগুলো, বন্ধ করা ([[ChatWidgetController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $widget->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$widget->name" :subtitle="__('crm::chat.show_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <section data-boxed class="mb-4 space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="text-sm">
            <x-ui.badge :tone="$widget->is_active ? 'success' : 'neutral'">{{ $widget->is_active ? __('crm::chat.on') : __('crm::chat.off') }}</x-ui.badge>
            · {{ $widget->branch?->name() }} · {{ implode(', ', $widget->originList()) }}
        </p>
        @if ($widget->is_active)
            <div>
                <p class="mb-1 text-sm font-medium">{{ __('crm::chat.snippet') }}</p>
                <pre data-chat-snippet class="overflow-x-auto rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) p-2 text-xs">{{ $snippet }}</pre>
                <p class="mt-1 text-2xs text-(--color-ink-muted)">{{ __('crm::chat.snippet_hint') }}</p>
            </div>
        @endif
    </section>

    <div class="flex flex-wrap gap-2">
        <x-ui.button tone="secondary" :href="route('crm.chat.index')">{{ __('crm::chat.widgets') }}</x-ui.button>
        @if ($widget->is_active)
            <form method="POST" action="{{ route('crm.chat.close', $widget->id) }}">
                @csrf
                <x-ui.button type="submit" tone="danger">{{ __('crm::chat.close') }}</x-ui.button>
            </form>
        @endif
    </div>
</x-layouts.app>
