{{-- ⭐ CRM তৃতীয় ফাঁক ১১ — একজন মানুষের ঘর বদল ([[ContactController::update()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $contact->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$contact->name" :subtitle="__('crm::contact.edit_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.contact.update', $contact->id) }}" class="grid max-w-2xl gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
        @csrf
        @method('PUT')
        @include('crm::contact.fields', ['contact' => $contact, 'prefix' => 'contact-edit', 'bosses' => $bosses])
        <div class="sm:col-span-2">
            <x-ui.button type="submit" tone="primary">{{ __('crm::contact.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
