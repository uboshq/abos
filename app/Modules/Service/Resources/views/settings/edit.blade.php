{{-- ⭐ S5 — সার্ভিসের সেটিংস ([[SettingsController]]); ঘরের ধরন ধরে আঁকা, অ্যাকাউন্টসের পাতার একই নিয়মে --}}

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.settings') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.settings')" :subtitle="__('service::field.settings_hint')" />

    @foreach ((array) session('setting_waits', []) as $wait)
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">{{ $wait }}</div>
    @endforeach

    <form method="POST" action="{{ route('service.settings.update') }}" class="max-w-screen-lg">
        @csrf
        @method('PUT')

        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @foreach ($rows as $s)
                @if ($s['type'] === 'boolean')
                    <label class="flex min-h-(--spacing-touch) items-start gap-2 text-sm">
                        <input type="hidden" name="settings[{{ $s['key'] }}]" value="0">
                        <input type="checkbox" name="settings[{{ $s['key'] }}]" value="1" @checked($s['value']) class="mt-1 size-4">
                        <span>{{ __($s['label']) }}</span>
                    </label>
                @elseif ($s['type'] === 'choice')
                    <div class="max-w-72">
                        <x-ui.select name="settings[{{ $s['key'] }}]" :id="'set-'.str_replace('.', '-', $s['key'])" :label="__($s['label'])" :selected="(string) $s['value']"
                                     :options="collect($s['options'] ?? [])->mapWithKeys(fn ($option) => [$option => isset($s['option_label']) ? __($s['option_label'].$option) : \App\Core\Engines\Print\PaperSize::of($option)->label()])->all()" />
                    </div>
                @elseif ($s['key'] === 'service.terms')
                    <label for="set-service-terms" class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __($s['label']) }}</span>
                        <textarea id="set-service-terms" name="settings[{{ $s['key'] }}]" rows="5" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ $s['value'] }}</textarea>
                    </label>
                @else
                    <div @class(['max-w-40' => $s['type'] === 'integer', 'max-w-md' => $s['type'] !== 'integer'])>
                        <x-ui.field :type="$s['type'] === 'integer' ? 'number' : 'text'" name="settings[{{ $s['key'] }}]" :id="'set-'.str_replace('.', '-', $s['key'])" :label="__($s['label'])" :value="$s['value']"
                                    :min="$s['type'] === 'integer' ? '0' : null" :inputmode="$s['type'] === 'integer' ? 'numeric' : null" :class="$s['type'] === 'integer' ? 'text-end' : null" />
                    </div>
                @endif
            @endforeach
        </section>

        <x-ui.form-actions />
    </form>
</x-layouts.app>
