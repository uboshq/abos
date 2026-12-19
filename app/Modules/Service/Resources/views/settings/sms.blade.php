{{-- ⭐ সার্ভিসের ফাঁক ৫৯ — গ্রাহক-SMS-এর লেখা ([[SmsTemplateController]]); খালি ঘর = নিচের সাধারণ লেখা --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.sms_templates') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.sms_templates')" :subtitle="__('service::field.sms_templates_hint')" />

    @if (session('saved'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    @foreach ((array) session('setting_waits', []) as $wait)
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">{{ $wait }}</div>
    @endforeach

    <form method="POST" action="{{ route('service.sms.templates.update') }}" class="max-w-screen-lg space-y-3" data-sms-templates>
        @csrf
        @method('PUT')
        @foreach ($rows as $r)
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-sms-key="{{ $r['key'] }}">
                <h2 class="font-semibold">{{ $r['key'] }}</h2>
                <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.sms_placeholders') }}: {{ $r['placeholders'] === [] ? '—' : ':'.implode(' :', $r['placeholders']) }}</p>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    @foreach (['bn', 'en'] as $loc)
                        <label for="sms-{{ $loc }}-{{ $r['key'] }}" class="grid gap-1 text-sm">
                            <span>{{ $loc === 'bn' ? 'বাংলা' : 'English' }}</span>
                            <textarea id="sms-{{ $loc }}-{{ $r['key'] }}" name="templates[{{ $loc }}][{{ $r['key'] }}]" rows="2" maxlength="480" placeholder="{{ $r['default'][$loc] }}"
                                class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2">{{ old('templates.'.$loc.'.'.$r['key'], $custom[$loc][$r['key']] ?? '') }}</textarea>
                            @error('templates.'.$loc.'.'.$r['key'])<span class="text-xs text-(--color-danger)">{{ $message }}</span>@enderror
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach
        <x-ui.form-actions :cancel="route('service.settings')" />
    </form>
</x-layouts.app>
