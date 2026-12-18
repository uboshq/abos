{{-- ⭐ C7 — পোর্টাল থেকে নতুন অভিযোগ ([[PortalSupportController::store()]]) --}}
<x-sales::portal.layout :customer="$customer" :title="__('crm::portal.new')">
    <h1 class="mb-3 text-lg font-semibold">{{ __('crm::portal.new') }}</h1>
    <form method="POST" action="{{ route('crm.portal.store') }}" class="grid gap-3">
        @csrf
        <x-ui.field name="subject" :label="__('crm::portal.subject')" required :value="old('subject')" />
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('crm::portal.description') }}</span>
            <textarea name="description" rows="5" maxlength="5000" required
                      class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('description') }}</textarea>
        </label>
        <div class="flex gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('crm::portal.send') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.portal.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-sales::portal.layout>
