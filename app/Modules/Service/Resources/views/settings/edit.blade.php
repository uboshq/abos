{{-- ⭐ S5 — সার্ভিসের সেটিংস ([[SettingsController]]); ঘরের ধরন ধরে আঁকা, অ্যাকাউন্টসের পাতার একই নিয়মে --}}
@php
    $input = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
@endphp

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
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __($s['label']) }}</span>
                        <select name="settings[{{ $s['key'] }}]" class="{{ $input }} max-w-72">
                            @foreach ($s['options'] ?? [] as $option)
                                <option value="{{ $option }}" @selected((string) $s['value'] === (string) $option)>
                                    {{ isset($s['option_label']) ? __($s['option_label'].$option) : \App\Core\Engines\Print\PaperSize::of($option)->label() }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                @elseif ($s['key'] === 'service.terms')
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __($s['label']) }}</span>
                        <textarea name="settings[{{ $s['key'] }}]" rows="5" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ $s['value'] }}</textarea>
                    </label>
                @else
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __($s['label']) }}</span>
                        <input type="{{ $s['type'] === 'integer' ? 'number' : 'text' }}" name="settings[{{ $s['key'] }}]" value="{{ $s['value'] }}"
                               @if ($s['type'] === 'integer') min="0" inputmode="numeric" @endif
                               class="{{ $input }} {{ $s['type'] === 'integer' ? 'max-w-40 text-end' : 'max-w-md' }}">
                    </label>
                @endif
            @endforeach
        </section>

        <div class="mt-4"><x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button></div>
    </form>
</x-layouts.app>
