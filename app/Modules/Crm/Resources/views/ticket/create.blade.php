{{--
    নতুন অভিযোগ — গ্রাহক বাছলে শাখা গ্রাহকের; না বাছলে মোবাইল লাগে।
    সময়ের ঘড়ি, চুক্তির সিদ্ধান্ত আর কার হাতে যাবে, সব [[TicketDesk::open()]]-এ।
--}}
@php
    $channels = collect(\App\Modules\Crm\Services\TicketDesk::CHANNELS)
        ->mapWithKeys(fn ($c) => [$c => __('crm::desk.channel.' . $c)]);
    $priorities = collect(\App\Modules\Crm\Services\TicketDesk::PRIORITIES)
        ->mapWithKeys(fn ($p) => [$p => __('crm::desk.priority.' . $p)]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::desk.new_ticket') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::desk.new_ticket')" :subtitle="__('crm::desk.tickets_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.ticket.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-ui.party-search name="customer_id" :label="__('crm::desk.customer')" :options="$customers"
                               :selected="old('customer_id')" clearable />

            @if ($branches->isNotEmpty())
                <x-ui.select name="branch_id" :label="__('crm::desk.branch')" :options="$branches"
                             :placeholder="__('core.form.choose')" :selected="old('branch_id')" />
            @endif

            <x-ui.field name="contact_name" :label="__('crm::desk.contact_name')" :value="old('contact_name')" />

            <x-ui.field name="contact_mobile" :label="__('crm::desk.contact_mobile')" :hint="__('crm::desk.contact_hint')"
                        :value="old('contact_mobile')" />

            <div class="sm:col-span-2 xl:col-span-3">
                <x-ui.field name="subject" :label="__('crm::desk.subject')" required :value="old('subject')" />
            </div>

            <x-ui.select name="channel" :label="__('crm::desk.channel_label')" required :options="$channels"
                         :selected="old('channel', $ticket->channel)" />

            <x-ui.select name="priority" :label="__('crm::desk.priority_label')" required :options="$priorities"
                         :selected="old('priority', $ticket->priority)" />

            <x-ui.field name="category" :label="__('crm::desk.category')" :value="old('category')" />

            <label class="block sm:col-span-2 xl:col-span-3">
                <span class="mb-1 block text-sm font-medium">{{ __('crm::desk.description') }}</span>
                <textarea name="description" rows="4" maxlength="5000"
                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('description') }}</textarea>
            </label>

            <div class="sm:col-span-2 xl:col-span-3">
                <x-ui.field name="outside_contract_reason" :label="__('crm::desk.outside_contract_reason')"
                            :hint="__('crm::desk.outside_contract_hint')" :value="old('outside_contract_reason')" />
            </div>
        </section>

        <x-ui.custom-fields :record="$ticket" />

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.ticket.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
