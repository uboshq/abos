{{-- ⭐ CRM চতুর্থ ফাঁক ২৬ — ঘর-স্তরের অনুমতি ([[FieldAccessController]], [[FieldGuard]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::fields.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::fields.title')" :subtitle="__('crm::fields.title_note')" />
    </x-slot:header>

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="mb-2 text-sm" data-fields-state>
            <x-ui.badge :tone="$on ? 'success' : 'draft'">{{ $on ? __('crm::fields.on') : __('crm::fields.off') }}</x-ui.badge>
        </p>
        <ul class="mb-3 list-disc pl-5 text-sm">
            <li>{{ __('crm::fields.contact_rule') }}</li>
            <li>{{ __('crm::fields.value_rule') }}</li>
            <li>{{ __('crm::fields.where') }}</li>
        </ul>
        <form method="POST" action="{{ route('crm.fields.update') }}">
            @csrf
            <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
            <x-ui.button type="submit" :tone="$on ? 'secondary' : 'primary'">{{ $on ? __('crm::fields.turn_off') : __('crm::fields.turn_on') }}</x-ui.button>
        </form>
    </section>
</x-layouts.app>
