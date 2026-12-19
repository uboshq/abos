{{-- ⭐ শাখার হোটেল-PMS সংযোগ ([[PmsController::edit()]], পরিকল্পনার সারি 95) — শাখা ধরে, ডিফল্ট বন্ধ --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::pms.settings') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::pms.settings')" :subtitle="$branches[$branch] ?? ''" />
    <x-ui.errors />
    @if (session('status'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('status') }}</div>
    @endif

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2" data-pms-branch>
        <div class="w-64"><x-ui.select name="branch" id="pms-branch-pick" :label="__('beauty::pms.branch')" :options="$branches" :selected="$branch" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('core.action.show') }}</x-ui.button>
    </form>

    <form method="POST" action="{{ route('beauty.pms.settings.update') }}" class="max-w-screen-md" data-pms-settings>
        @csrf
        <input type="hidden" name="branch" value="{{ $branch }}">
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <p class="text-(--color-ink-muted)">{{ __('beauty::pms.settings_hint') }}</p>
            <label class="flex min-h-(--spacing-touch) items-center gap-2">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" class="size-4" @checked(old('enabled', $link?->enabled ?? false))>
                <span>{{ __('beauty::pms.enabled') }}</span>
            </label>
            <x-ui.select name="driver" :label="__('beauty::pms.driver')" :options="__('beauty::pms.drivers')" :selected="old('driver', $link?->driver ?? 'manual')" />
            <x-ui.field name="hotel_code" :label="__('beauty::pms.hotel_code')" maxlength="40" :value="old('hotel_code', $hotel?->code)" :hint="$hotel?->nameWithPoint()" />
            <x-ui.field name="endpoint" type="url" :label="__('beauty::pms.endpoint')" maxlength="255" :value="old('endpoint', $link?->endpoint)" />
            <x-ui.field name="secret" type="password" :label="__('beauty::pms.secret')" maxlength="200" autocomplete="new-password" :hint="__('beauty::pms.secret_hint')" />
            @if ($callback !== null)
                <x-ui.field readonly name="callback_url" :label="__('beauty::pms.callback')" :value="$callback" class="font-mono text-xs" />
            @endif
        </section>
        <x-ui.form-actions :cancel="route('beauty.pms.charges', ['branch' => $branch])" />
    </form>
</x-layouts.app>
