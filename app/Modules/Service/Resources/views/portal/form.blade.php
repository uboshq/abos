{{-- ⭐ ফাঁক ৯৩ — গ্রাহকের নিজের পাতা: ফোন, তারপর এককালীন কোড ([[PortalController]]) --}}
<x-auth.plain :title="__('service::field.portal_title')" :lead="($company?->name() ?? '').' — '.__('service::field.portal_lead')">
    @error('code')
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2.5 text-sm text-(--color-badge-danger-ink)">{{ $message }}</div>
    @enderror
    @if ($sent === null)
        <form method="POST" action="{{ route('service.portal.send', ['company' => $code]) }}" class="grid gap-3">
            @csrf
            <x-ui.field name="phone" type="tel" :label="__('service::field.customer_phone')" required />
            <x-ui.button type="submit" tone="primary" class="w-full">{{ __('service::field.portal_send') }}</x-ui.button>
        </form>
    @else
        <p class="mb-3 text-sm" data-portal-sent>{{ __('service::field.portal_sent') }}</p>
        <form method="POST" action="{{ route('service.portal.verify', ['company' => $code]) }}" class="grid gap-3">
            @csrf
            <input type="hidden" name="phone" value="{{ $sent }}">
            <x-ui.field name="code" inputmode="numeric" autocomplete="one-time-code" :label="__('service::field.portal_code')" required />
            <x-ui.button type="submit" tone="primary" class="w-full">{{ __('service::field.portal_enter') }}</x-ui.button>
        </form>
    @endif
</x-auth.plain>
