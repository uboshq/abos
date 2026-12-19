{{--
    ⭐ পণ্যের পাতা — অনলাইনে ক্রেতা যা পড়বেন (ডিজিটাল কমার্স D1, নমুনার পর্দা ৫, মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)।

    ⓘ ঠিকানা (slug), শিরোনাম আর বিবরণ দুই ভাষায়, সার্চের শিরোনাম (৭০ অক্ষর) আর বিবরণ (১৬০ অক্ষর)।
    ⓘ ছবি আসবে নথি-ইঞ্জিন দিয়ে, পরের ধাপে; পণ্যের নাম, দাম, মজুদ এখানে বদলায় না — সেগুলো নিজের মডিউলে।
--}}
@php
    $canManage = auth()->user()?->can('commerce.listing.manage') ?? false;
    $productName = app()->getLocale() === 'bn' && filled($product->name_bn) ? $product->name_bn : $product->name_en;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $productName }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$product->code.' · '.$productName" :subtitle="__('commerce::listing.page_title')" />
    </x-slot:header>

    <form method="POST" action="{{ route('commerce.listing.page.update', $product) }}" class="max-w-screen-2xl space-y-4">
        @csrf
        @method('PUT')

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
                {{ session('saved') }}
            </div>
        @endif

        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.field name="slug" spellcheck="false" autocomplete="off" :label="__('commerce::listing.field.slug')"
                            :value="old('slug', $page->slug)" :hint="__('commerce::listing.hint.slug')" required />
                <div></div>
                <x-ui.field name="title_en" :label="__('commerce::listing.field.title_en')" :value="old('title_en', $page->title_en)" required />
                <x-ui.field name="title_bn" :label="__('commerce::listing.field.title_bn')" :value="old('title_bn', $page->title_bn)" />
                <label for="ta-descriptionen" class="block text-sm">
                    <span class="mb-1 block font-medium">{{ __('commerce::listing.field.description_en') }}</span>
                    <textarea id="ta-descriptionen" name="description_en" rows="6" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2">{{ old('description_en', $page->description_en) }}</textarea>
                </label>
                <label for="ta-descriptionbn" class="block text-sm">
                    <span class="mb-1 block font-medium">{{ __('commerce::listing.field.description_bn') }}</span>
                    <textarea id="ta-descriptionbn" name="description_bn" rows="6" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2">{{ old('description_bn', $page->description_bn) }}</textarea>
                </label>
                <x-ui.field name="seo_title" maxlength="70" :label="__('commerce::listing.field.seo_title')" :value="old('seo_title', $page->seo_title)" />
                <x-ui.field name="seo_description" maxlength="160" :label="__('commerce::listing.field.seo_description')" :value="old('seo_description', $page->seo_description)" />
                <x-ui.field name="video_url" type="url" maxlength="300" :label="__('commerce::listing.video_url')" :hint="__('commerce::listing.video_hint')" :value="old('video_url', $page->video_url)" />
            </div>
        </section>

        @if ($canManage)
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
                <x-ui.button tone="secondary" :href="route('commerce.listing.index')">{{ __('core.action.cancel') }}</x-ui.button>
                {{-- ⭐ গ্যাপ ১১ — বাড়তি ছবি --}}
                <x-ui.button tone="secondary" :href="route('commerce.listing.photos', $product)">{{ __('commerce::listing_photos.open') }}</x-ui.button>
            </div>
        @endif
    </form>
</x-layouts.app>
