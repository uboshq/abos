{{-- ⭐ রুট — নতুন বা বদল (সেলস ইন্টেলিজেন্স ধাপ ২, মালিক "ok", ১ ডিসেম্বর ২০২৬) --}}
@php $isNew = ! $salesRoute->exists; @endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('sales_intel::action.new_route') : $salesRoute->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$isNew ? __('sales_intel::action.new_route') : $salesRoute->code.' · '.$salesRoute->name" />
    </x-slot:header>

    <form method="POST" action="{{ $isNew ? route('sales_intel.routes.store') : route('sales_intel.routes.update', $salesRoute) }}" class="max-w-screen-2xl space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <x-ui.field name="code" spellcheck="false" autocomplete="off" :label="__('sales_intel::field.code')" :value="old('code', $salesRoute->code)" required />
                <x-ui.field name="name" :label="__('sales_intel::field.name')" :value="old('name', $salesRoute->name)" required />
                <x-ui.select name="distributor_id" :label="__('sales_intel::field.distributor')" :options="$distributors"
                             :selected="old('distributor_id', $salesRoute->distributor_id)" placeholder="—" required />
                <x-ui.select name="sr_member_id" :label="__('sales_intel::field.sr')" :options="$srs"
                             :selected="old('sr_member_id', $salesRoute->sr_member_id)" placeholder="—" />
                <x-ui.select name="weekday" :label="__('sales_intel::field.weekday')" :options="\App\Modules\SalesIntel\Http\Controllers\SalesRouteController::weekdays()"
                             :selected="old('weekday', $salesRoute->weekday)" placeholder="—" />
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $salesRoute->is_active ?? true))>
                {{ __('sales_intel::message.active') }}
            </label>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.routes.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
