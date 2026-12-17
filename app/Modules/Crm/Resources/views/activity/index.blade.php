{{-- ⭐ "আমার দিন" — আজকের আর পড়ে থাকা কাজ, সামনের সাত দিন, আজ শেষ হওয়া; নতুন কাজ বা কলের খাতা ([[ActivityController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::activity.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::activity.title')" :subtitle="__('crm::activity.note')" />
    </x-slot:header>

    @if (session('failed'))
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">{{ session('failed') }}</div>
    @endif
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    @if ($all)
        <form method="GET" action="{{ route('crm.activity.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
            <x-ui.select name="who" :label="__('crm::activity.whose')" :options="$team" :selected="$who" />
            <x-ui.button type="submit" tone="secondary">{{ __('crm::activity.show') }}</x-ui.button>
        </form>
    @endif

    @include('crm::activity.table', ['heading' => __('crm::activity.due'), 'list' => $due])
    @include('crm::activity.table', ['heading' => __('crm::activity.coming'), 'list' => $coming])
    @include('crm::activity.table', ['heading' => __('crm::activity.done_today'), 'list' => $done])

    <section data-boxed data-calendar class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 text-sm font-semibold">{{ __('crm::activity.feed') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::activity.feed_note') }}</p>
        @if (session('feed_url'))
            <input type="text" readonly value="{{ session('feed_url') }}" aria-label="{{ __('crm::activity.feed') }}"
                   class="mb-2 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-xs">
            <p class="mb-2 text-xs">{{ __('crm::activity.feed_once') }}</p>
        @elseif ($feed)
            <p class="mb-2 text-xs">{{ __('crm::activity.feed_on', ['when' => $feed->last_read_at?->diffForHumans() ?? __('crm::activity.feed_never')]) }}</p>
        @endif
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('crm.calendar.make') }}">
                @csrf
                <x-ui.button type="submit" tone="secondary">{{ $feed ? __('crm::activity.feed_new') : __('crm::activity.feed_make') }}</x-ui.button>
            </form>
            @if ($feed)
                <form method="POST" action="{{ route('crm.calendar.stop') }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('crm::activity.feed_stop') }}</x-ui.button>
                </form>
            @endif
        </div>
    </section>

    @if ($all ?? false)
        <form method="POST" action="{{ route('crm.activity.recording.rules') }}" data-boxed data-recording-rules
              class="mb-4 flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @csrf
            <div class="basis-full">
                <h2 class="text-sm font-semibold">{{ __('crm::activity.rec_rules') }}</h2>
                <p class="text-xs text-(--color-ink-muted)">{{ __('crm::activity.rec_rules_note') }}</p>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="on" value="0">
                <input type="checkbox" name="on" value="1" @checked($recordingOn)>
                {{ __('crm::activity.rec_on') }}
            </label>
            <div class="w-40"><x-ui.field name="days" type="number" min="1" max="3650" :label="__('crm::activity.rec_days')" :value="$recordingDays" required /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('core.action.save') }}</x-ui.button>
        </form>
    @endif

    <section data-boxed data-calendar-sync class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 text-sm font-semibold">{{ __('crm::activity.sync') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::activity.sync_note') }}</p>
        <ul class="space-y-2 text-sm">
            @foreach (\App\Modules\Crm\Services\CalendarSync::PROVIDERS as $p)
                @php($link = $calendarLinks->get($p))
                <li class="flex flex-wrap items-center gap-2" data-sync-provider="{{ $p }}">
                    <span class="font-medium">{{ __('crm::activity.sync_with.' . $p) }}</span>
                    @if ($link && $link->enabled)
                        <x-ui.badge tone="success">{{ __('crm::activity.sync_on') }}</x-ui.badge>
                        <span class="text-xs text-(--color-ink-muted)">{{ __('crm::activity.sync_last', ['when' => $link->last_synced_at?->diffForHumans() ?? __('crm::activity.feed_never')]) }}</span>
                    @elseif ($link)
                        <x-ui.badge tone="danger">{{ __('crm::activity.sync_off') }}</x-ui.badge>
                    @endif
                    @if ($link?->last_error)
                        <span class="basis-full text-xs text-(--color-badge-danger-ink)">{{ $link->last_error }}</span>
                    @endif
                    @if ($calendarReady[$p] && ! ($link && $link->enabled))
                        <a href="{{ route('crm.calendar_sync.go', $p) }}" class="text-xs underline">{{ __('crm::activity.sync_join') }}</a>
                    @elseif (! $calendarReady[$p] && ! $link)
                        <span class="text-xs text-(--color-ink-muted)">{{ __('crm::activity.sync_not_set') }}</span>
                    @endif
                    @if ($link)
                        <form method="POST" action="{{ route('crm.calendar_sync.stop', $p) }}">
                            @csrf
                            <x-ui.button type="submit" tone="secondary">{{ __('crm::activity.sync_stop') }}</x-ui.button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    <form method="POST" action="{{ route('crm.activity.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::activity.new') }}</h2>
        <x-ui.select name="kind" :label="__('crm::activity.what')" :options="collect($kinds)->mapWithKeys(fn ($k) => [$k => __('crm::activity.kind.' . $k)])->all()" :selected="old('kind', 'call')" required />
        <x-ui.field name="subject" :label="__('crm::activity.subject')" :value="old('subject')" required />
        <x-ui.select name="lead_id" :label="__('crm::activity.lead')" :options="$myLeads" :placeholder="__('crm::activity.pick_lead')" :selected="old('lead_id')" required />
        <x-ui.field name="due_at" type="datetime-local" :label="__('crm::activity.when')" :value="old('due_at', now()->format('Y-m-d\TH:i'))" required />
        <x-ui.field name="duration_minutes" type="number" min="1" max="1440" :label="__('crm::activity.minutes')" :value="old('duration_minutes')" />
        <x-ui.select name="call_direction" :label="__('crm::activity.direction')" :options="['out' => __('crm::activity.out'), 'in' => __('crm::activity.in')]" :selected="old('call_direction', 'out')" />
        @if (count($team) > 1)
            <x-ui.select name="owner_user_id" :label="__('crm::activity.whose')" :options="$team" :selected="old('owner_user_id', auth()->id())" />
        @endif
        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="happened" value="0">
            <input type="checkbox" name="happened" value="1" @checked(old('happened'))>
            {{ __('crm::activity.happened') }}
        </label>
        <x-ui.field name="outcome" :label="__('crm::activity.outcome')" :value="old('outcome')" />
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
