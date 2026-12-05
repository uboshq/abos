{{-- ⭐ নতুন API চাবি — পর্দা ১৯ (মালিক, ৫ ডিসেম্বর ২০২৬); চাবির লেখা জমার পরের পাতায় একবারই দেখায় --}}
@php
    use App\Modules\SalesIntel\Models\Connect\ApiKey;

    $kinds = collect(ApiKey::KINDS)->mapWithKeys(fn ($k) => [$k => __('sales_intel::connect.kind.'.$k)])->all();
    $picked = (array) old('scopes', ['read']);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::connect.new_key') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('sales_intel::connect.new_key')" :info="__('sales_intel::connect.new_key_info')" />
    </x-slot:header>

    <form method="POST" action="{{ route('sales_intel.connect.keys.store') }}" class="max-w-screen-2xl space-y-4">
        @csrf
        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="name" :label="__('sales_intel::field.name')" :value="old('name')" autocomplete="off" required />
                <x-ui.select name="kind" :label="__('sales_intel::connect.field.kind')" :options="$kinds" :selected="old('kind', in_array(request('kind'), ApiKey::KINDS, true) ? request('kind') : 'api')" required />
                <x-ui.select name="distributor_id" :label="__('sales_intel::connect.field.whose')" :options="$distributors"
                             :selected="old('distributor_id')" :placeholder="__('sales_intel::connect.head_office')" />
                <x-ui.field name="remote_url" type="url" inputmode="url" spellcheck="false" :label="__('sales_intel::connect.field.remote_url')"
                            :value="old('remote_url')" placeholder="https://rahman.abos.com.bd…" />
            </div>

            <fieldset class="mt-4">
                <legend class="text-sm font-medium">{{ __('sales_intel::connect.field.scopes') }}</legend>
                <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2">
                    @foreach (ApiKey::SCOPES as $scope)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="scopes[]" value="{{ $scope }}" class="size-4" @checked(in_array($scope, $picked, true))>
                            {{ __('sales_intel::connect.scope.'.$scope) }}
                        </label>
                    @endforeach
                </div>
                @error('scopes') <p class="mt-1 text-sm text-(--color-badge-danger-ink)">{{ $message }}</p> @enderror
            </fieldset>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('sales_intel::connect.make_key') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.connect.keys')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
