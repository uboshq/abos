{{-- ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনারের দরজা: প্রথমবার পাসওয়ার্ড বসানো, নয়তো প্রবেশ ([[PartnerPortalController::door()]]) --}}
<x-auth.plain :title="__('crm::partners.portal')" :lead="$company?->name() ?? ''">
    <x-ui.errors />

    @if ($mode === 'set')
        <h2 class="mb-1 font-semibold">{{ __('crm::partners.set_password') }}</h2>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('crm::partners.set_password_note') }}</p>
        <form method="POST" action="{{ route('crm.partner.password', $door) }}" class="grid gap-3">
            @csrf
            <x-ui.field name="password" id="partner-password" type="password" :label="__('crm::partners.password')" autocomplete="new-password" required />
            <x-ui.field name="password_confirmation" id="partner-password-again" type="password" :label="__('crm::partners.password_again')" autocomplete="new-password" required />
            <x-ui.button type="submit" tone="primary">{{ __('crm::partners.save_password') }}</x-ui.button>
        </form>
    @elseif ($mode === 'expired')
        <p role="status" class="text-sm">{{ __('crm::partners.expired') }}</p>
    @else
        <p class="mb-3 text-sm">{{ $partner->name }}</p>
        <form method="POST" action="{{ route('crm.partner.login', $door) }}" class="grid gap-3">
            @csrf
            <x-ui.field name="password" id="partner-password" type="password" :label="__('crm::partners.password')" autocomplete="current-password" required />
            <x-ui.button type="submit" tone="primary">{{ __('crm::partners.sign_in') }}</x-ui.button>
        </form>
    @endif
</x-auth.plain>
