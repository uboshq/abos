{{-- ⭐ গ্যাপ ১১ — পণ্যের পাতার বাড়তি ছবি ([[ListingPhotoController]]); প্রধান ছবি গুদামের পণ্যেই --}}
@php
    $canManage = auth()->user()?->can('commerce.listing.manage') ?? false;
    $productName = app()->getLocale() === 'bn' && filled($product->name_bn) ? $product->name_bn : $product->name_en;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::listing_photos.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$product->code.' · '.$productName" :subtitle="__('commerce::listing_photos.title')" />
    </x-slot:header>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <section data-boxed aria-labelledby="photos-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="photos-h" class="font-semibold">{{ __('commerce::listing_photos.count', ['n' => $photos->count(), 'max' => $max]) }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::listing_photos.note') }}</p>

            @if ($photos->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::listing_photos.empty') }}</p>
            @else
                <ul class="flex flex-wrap gap-3">
                    @foreach ($photos as $photo)
                        <li class="space-y-1">
                            <img src="{{ route('commerce.listing.photos.show', [$product, $photo->id]) }}" alt="{{ $productName }} · {{ $loop->iteration }}"
                                 loading="lazy" class="size-28 rounded-(--radius-field) border border-(--color-border) object-cover">
                            @if ($canManage)
                                <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('commerce.listing.photos.destroy', [$product, $photo->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs underline">{{ __('commerce::listing_photos.remove') }}</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($canManage && $photos->count() < $max)
                <form method="POST" action="{{ route('commerce.listing.photos.store', $product) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <label class="block space-y-1 text-sm">
                        <span class="font-medium">{{ __('commerce::listing_photos.file') }}</span>
                        <x-ui.file-input name="photo" accept="image/jpeg,image/png,image/webp" required />
                    </label>
                    <x-ui.button type="submit" tone="primary">{{ __('commerce::listing_photos.add') }}</x-ui.button>
                </form>
            @endif

            <p><a href="{{ route('commerce.listing.page.edit', $product) }}" class="text-sm underline">{{ __('commerce::listing_photos.back') }}</a></p>
        </section>
    </div>
</x-layouts.app>
