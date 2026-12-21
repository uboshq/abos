{{-- একটা চ্যাট-উইজেট — সাইটে বসানোর লেখা, সাইটগুলো, বন্ধ করা ([[ChatWidgetController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $widget->name }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.chat.index'), 'icon' => 'list'],
        ]" :title="$widget->name" :subtitle="__('crm::chat.show_note')" />
    </x-slot:header>
    <x-ui.errors />
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <section data-boxed class="mb-4 space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="text-sm">
            <x-ui.badge :tone="$widget->is_active ? 'success' : 'draft'">{{ $widget->is_active ? __('crm::chat.on') : __('crm::chat.off') }}</x-ui.badge>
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

    {{-- ⭐ তৃতীয় ফাঁক ১৮ — পাতা-দেখা, কেবল দর্শকের সম্মতিতে ([[SiteTracker]]) --}}
    <section data-boxed data-chat-track class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::visits.track_title') }}</h2>
        <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::visits.track_note') }}</p>
        <form method="POST" action="{{ route('crm.chat.track', $widget->id) }}" class="grid gap-3">
            @csrf
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="track_on" value="0">
                <input type="checkbox" name="track_on" value="1" class="size-4" @checked(old('track_on', $widget->track_on))>
                {{ __('crm::visits.track_on') }}
            </label>
            <x-ui.field name="track_consent_text" id="track-consent-text" :label="__('crm::visits.consent_text')" :value="old('track_consent_text', $widget->track_consent_text)" :hint="__('crm::visits.default_consent')" />
            <div><x-ui.button type="submit" tone="primary">{{ __('crm::visits.save') }}</x-ui.button></div>
        </form>
        @if ($widget->is_active && $widget->track_on)
            <p class="mb-1 mt-3 text-sm font-medium">{{ __('crm::visits.snippet') }}</p>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::visits.stop_note') }}</p>
            <pre data-track-snippet class="overflow-x-auto rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) p-2 text-xs">{{ $trackSnippet }}</pre>
        @endif
    </section>

    {{-- ⭐ তৃতীয় ফাঁক ১৪ — নিয়মের বট ([[ChatBot]]) --}}
    <section data-boxed data-chat-bot class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::chat.bot_title') }}</h2>
        <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::chat.bot_note') }}</p>
        <form method="POST" action="{{ route('crm.chat.bot', $widget->id) }}" class="grid gap-3 sm:grid-cols-2">
            @csrf
            @foreach (['bot_on', 'bot_kb', 'bot_asks_phone'] as $flag)
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="{{ $flag }}" value="0">
                    <input type="checkbox" name="{{ $flag }}" value="1" class="size-4" @checked(old($flag, $widget->{$flag}))>
                    {{ __('crm::chat.' . $flag) }}
                </label>
            @endforeach
            <x-ui.field name="open_from" id="bot-open-from" type="time" :label="__('crm::chat.open_from')" :value="old('open_from', $widget->open_from ? substr((string) $widget->open_from, 0, 5) : null)" />
            <x-ui.field name="open_to" id="bot-open-to" type="time" :label="__('crm::chat.open_to')" :value="old('open_to', $widget->open_to ? substr((string) $widget->open_to, 0, 5) : null)" />
            <fieldset class="sm:col-span-2">
                <legend class="mb-1 text-sm font-medium">{{ __('crm::chat.open_days') }}</legend>
                <div class="flex flex-wrap gap-3">
                    @foreach (range(1, 7) as $day)
                        <label class="flex items-center gap-1 text-sm">
                            <input type="checkbox" name="open_days[]" value="{{ $day }}" class="size-4" @checked(in_array($day, array_map('intval', $widget->open_days ?? []), true))>
                            {{ __('crm::chat.days.' . $day) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="sm:col-span-2">
                <x-ui.field name="away_text" id="bot-away" :label="__('crm::chat.away_text')" maxlength="500" :value="old('away_text', $widget->away_text)" :hint="__('crm::chat.away_hint')" />
            </div>
            <div class="sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('crm::chat.bot_save') }}</x-ui.button>
            </div>
        </form>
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
