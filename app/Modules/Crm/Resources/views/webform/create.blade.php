{{--
    নতুন ওয়েব-ফর্ম — এক শাখায়, লিড একজনের নামে ([[WebFormController::store()]])।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::webform.new') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::webform.new')" :subtitle="__('crm::webform.forms_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.webform.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-ui.field name="name" :label="__('crm::webform.name')" required :value="old('name')" />
            @if ($branches->isNotEmpty())
                <x-ui.select name="branch_id" id="webform-branch" :label="__('crm::webform.branch')" required
                             :options="$branches->all()" :selected="old('branch_id')" />
            @endif
            <x-ui.select name="owner_user_id" id="webform-owner" :label="__('crm::webform.owner')" required
                         :options="$people->all()" :selected="old('owner_user_id')" />
            <x-ui.field name="per_hour_limit" type="number" min="1" max="500" :label="__('crm::webform.per_hour_limit')"
                        :value="old('per_hour_limit', 10)" />
            <x-ui.field name="consent_text" :label="__('crm::webform.consent_text')" :hint="__('crm::webform.consent_hint')"
                        :value="old('consent_text')" />
            <x-ui.field name="thank_you" :label="__('crm::webform.thank_you')" :value="old('thank_you')" />
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.webform.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
