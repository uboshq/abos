{{--
    ⭐ ডিস্ট্রিবিউটর — নতুন বা বদল (সেলস ইন্টেলিজেন্স ধাপ ২, মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ টেরিটরির তালিকায় কেবল চালু টেরিটরি-স্তরের ঘর; সেবাও আবার যাচাই করে ([[DistributorController::validated()]])।
    ⓘ বাকির সীমা খালি = সীমা নেই; শূন্য = এক টাকাও বাকি নয়।
--}}
@php $isNew = ! $distributor->exists; @endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('sales_intel::action.new_distributor') : $distributor->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$isNew ? __('sales_intel::action.new_distributor') : $distributor->code.' · '.$distributor->name" />
    </x-slot:header>

    <form method="POST"
          action="{{ $isNew ? route('sales_intel.distributors.store') : route('sales_intel.distributors.update', $distributor) }}"
          class="max-w-screen-2xl space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="code" spellcheck="false" autocomplete="off" :label="__('sales_intel::field.code')" :value="old('code', $distributor->code)" required />
                <x-ui.field name="name" :label="__('sales_intel::field.name')" :value="old('name', $distributor->name)" required />
                <x-ui.field name="owner_name" :label="__('sales_intel::field.owner_name')" :value="old('owner_name', $distributor->owner_name)" />
                <x-ui.field name="phone" type="tel" :label="__('sales_intel::field.phone')" :value="old('phone', $distributor->phone)" />
                <x-ui.select name="territory_id" :label="__('sales_intel::field.territory')" :options="$territories"
                             :selected="old('territory_id', $distributor->territory_id)" placeholder="—" required />
                <x-ui.field name="credit_limit" type="number" numeric :label="__('sales_intel::field.credit_limit')"
                            :value="old('credit_limit', $distributor->credit_limit)" :hint="__('sales_intel::message.credit_limit_hint')" />
                <x-ui.field name="opening_due" type="number" numeric :label="__('sales_intel::field.opening_due')"
                            :value="old('opening_due', $distributor->opening_due ?? '0')" />
                <x-ui.field name="address" :label="__('sales_intel::field.address')" :value="old('address', $distributor->address)" />
            </div>

            <div class="mt-3 flex flex-wrap gap-6">
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="abos_linked" value="0">
                    <input type="checkbox" name="abos_linked" value="1" class="size-4" @checked(old('abos_linked', $distributor->abos_linked))>
                    {{ __('sales_intel::field.abos_linked') }}
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $distributor->is_active ?? true))>
                    {{ __('sales_intel::message.active') }}
                </label>
            </div>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.distributors.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
