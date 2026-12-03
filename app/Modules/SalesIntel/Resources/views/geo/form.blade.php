{{--
    ⭐ ভূগোল ও এলাকা — নতুন ঘর বা বদল (সেলস ইন্টেলিজেন্স ধাপ ২; নমুনা "এলাকা ও দল" পর্দা ২, মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ মাথায় "গাছে জায়গা" — উপরের ঘরগুলোর পথ, প্রতিটা লিংক। ⓘ উপরের ঘর ঠিক এক ধাপ উপরের হতে হবে; সেবা যাচাই করে।
    ⓘ নিচে ঘর বা ডিস্ট্রিবিউটর থাকলে স্তর বদলানো যায় না — ঘরটা বন্ধ দেখায়, কারণসহ।
--}}
@php $isNew = ! $unit->exists; @endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('sales_intel::geo.new') : $unit->name_bn }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$isNew ? __('sales_intel::geo.new_title') : $unit->code.' · '.$unit->name_bn" />
    </x-slot:header>

    <form method="POST" action="{{ $isNew ? route('sales_intel.geography.store') : route('sales_intel.geography.update', $unit) }}" class="max-w-screen-2xl space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($path !== [])
                <p class="mb-3 text-sm" data-geo-path>
                    <span class="text-(--color-ink-muted)">{{ __('sales_intel::geo.place') }}:</span>
                    @foreach ($path as $step)
                        <a class="text-(--color-link) underline-offset-2 hover:underline" href="{{ route('sales_intel.geography.edit', $step) }}">{{ $step->name_bn }}</a> ›
                    @endforeach
                    <b>{{ $isNew ? __('sales_intel::geo.this_new') : $unit->name_bn }}</b>
                </p>
            @endif

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @if ($locked)
                    <div>
                        <x-ui.field name="level_shown" :label="__('sales_intel::geo.level')" :value="__('sales_intel::geo.level_'.$unit->level)" readonly :hint="__('sales_intel::geo.level_locked')" />
                        <input type="hidden" name="level" value="{{ $unit->level }}">
                    </div>
                @else
                    <x-ui.select name="level" :label="__('sales_intel::geo.level')" :options="\App\Modules\SalesIntel\Http\Controllers\GeoUnitController::levels()"
                                 :selected="old('level', $unit->level)" required />
                @endif
                <div class="sm:col-span-2">
                    <x-ui.select name="parent_id" :label="__('sales_intel::geo.parent')" :options="$parents"
                                 :selected="old('parent_id', $unit->parent_id)" :placeholder="__('sales_intel::geo.no_parent')"
                                 :hint="__('sales_intel::geo.parent_hint')" />
                </div>
                <x-ui.field name="code" :label="__('sales_intel::field.code')" :value="old('code', $unit->code)" required :hint="__('sales_intel::geo.code_hint')" spellcheck="false" autocomplete="off" translate="no" />
                <x-ui.field name="name_bn" :label="__('sales_intel::geo.name_bn')" :value="old('name_bn', $unit->name_bn)" required autocomplete="off" />
                <x-ui.field name="name_en" :label="__('sales_intel::geo.name_en')" :value="old('name_en', $unit->name_en)" autocomplete="off" />
                <x-ui.select name="manager_user_id" :label="__('sales_intel::geo.manager')" :options="$managers"
                             :selected="old('manager_user_id', $unit->manager_user_id)" :placeholder="__('sales_intel::geo.no_manager')"
                             :hint="__('sales_intel::geo.manager_hint')" />
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $unit->is_active ?? true))>
                {{ __('sales_intel::message.active') }}
            </label>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.geography.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
