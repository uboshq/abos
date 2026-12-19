{{-- ⭐ রেস্টুরেন্টের সেটিংস ([[RestaurantSettingsController]]); ঘরের ধরন ধরে আঁকা, অ্যাকাউন্টসের পাতার একই নিয়মে --}}

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.settings') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.settings')" :subtitle="__('restaurant::screen.settings_hint')" />

    @foreach ((array) session('setting_waits', []) as $wait)
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">{{ $wait }}</div>
    @endforeach

    <form method="POST" action="{{ route('restaurant.settings.update') }}" class="max-w-screen-lg">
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
                        <x-ui.select :name="'settings['.$s['key'].']'" :label="__($s['label'])" :selected="(string) $s['value']"
                            :options="collect($s['options'] ?? [])->mapWithKeys(fn ($option) => [(string) $option => isset($s['option_label']) ? __($s['option_label'].$option) : \App\Core\Engines\Print\PaperSize::of($option)->label()])->all()" />
                    </div>
                @else
                    <div class="{{ $s['type'] === 'integer' ? 'max-w-40' : 'max-w-md' }}">
                        @if ($s['type'] === 'integer')
                            <x-ui.field :name="'settings['.$s['key'].']'" type="number" min="0" inputmode="numeric" numeric :value="$s['value']" :label="__($s['label'])" />
                        @else
                            <x-ui.field :name="'settings['.$s['key'].']'" :value="$s['value']" :label="__($s['label'])" />
                        @endif
                    </div>
                @endif
            @endforeach
        </section>

        <x-ui.form-actions />
    </form>
</x-layouts.app>
