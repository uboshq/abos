{{-- নিজের ধরনের একটা রেকর্ড বদল ([[CustomObjectController::edit()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $row->title }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$row->title" :subtitle="$kind->name()" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.object.update', [$kind->id, $row->id]) }}" data-boxed data-edit-record
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <x-ui.field name="title" :label="__('crm::object.record_title')" :value="old('title', $row->title)" required />
        @if ($kind->links_to === 'customer')
            <x-ui.select name="customer_id" :label="__('crm::object.links.customer')" :options="$customers" :placeholder="__('crm::object.none_picked')" :selected="old('customer_id', $row->customer_id)" />
        @elseif ($kind->links_to === 'lead')
            <x-ui.select name="lead_id" :label="__('crm::object.links.lead')" :options="$leads" :placeholder="__('crm::object.none_picked')" :selected="old('lead_id', $row->lead_id)" />
        @endif
        @if ($people !== [])
            <x-ui.select name="owner_user_id" :label="__('crm::object.give_to')" :options="$people" :selected="old('owner_user_id', $row->owner_user_id)" />
        @endif
        @include('crm::object.fields', ['fields' => $fields, 'current' => $values])
        <div class="flex gap-2 sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button :href="route('crm.object.show', $kind->id)" tone="secondary">{{ __('crm::object.back') }}</x-ui.button>
        </div>
    </form>

    <form method="POST" action="{{ route('crm.object.destroy', [$kind->id, $row->id]) }}" class="mt-4" data-delete-record>
        @csrf
        <x-ui.button type="submit" tone="secondary">{{ __('crm::object.delete') }}</x-ui.button>
    </form>
</x-layouts.app>
