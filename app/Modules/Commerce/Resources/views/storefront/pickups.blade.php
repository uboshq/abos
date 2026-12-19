{{-- ⭐ E10 — পিকআপের জায়গা: এই দোকানের শাখা, খোলার সময়, ম্যাপের লিংক (কেবল লিংক, বাইরের কিছু চলে না); নিচে কোম্পানির অন্য দোকান --}}
@extends('commerce::storefront.layout')

@section('title', __('commerce::pickup.title').' · '.$shop->name())

@section('page')
    <article data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h1 data-page-title class="text-xl font-semibold">{{ __('commerce::pickup.title') }}</h1>
        <h2 class="text-lg font-semibold">{{ $shop->name() }}</h2>
        <dl class="grid grid-cols-3 gap-2 text-sm">
            @php($address = app()->getLocale() === 'bn' && filled($branch?->address_bn) ? $branch?->address_bn : $branch?->address_en)
            <dt class="text-(--color-ink-muted)">{{ __('commerce::pickup.address') }}</dt>
            <dd class="col-span-2 whitespace-pre-line">{{ filled($address) ? $address : '—' }}</dd>
            @if (filled($branch?->phone))
                <dt class="text-(--color-ink-muted)">{{ __('commerce::pickup.phone') }}</dt>
                <dd class="col-span-2"><a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $branch->phone) }}" class="underline">{{ $branch->phone }}</a></dd>
            @endif
            @if (filled($shop->pickup_hours))
                <dt class="text-(--color-ink-muted)">{{ __('commerce::pickup.hours') }}</dt>
                <dd class="col-span-2">{{ $shop->pickup_hours }}</dd>
            @endif
            @if (filled($shop->pickup_note))
                <dt class="text-(--color-ink-muted)">{{ __('commerce::pickup.note') }}</dt>
                <dd class="col-span-2 whitespace-pre-line">{{ $shop->pickup_note }}</dd>
            @endif
        </dl>
        @if ($shop->mapLink())
            <p><a href="{{ $shop->mapLink() }}" rel="noopener noreferrer" target="_blank" class="text-sm underline">{{ __('commerce::pickup.map') }}</a></p>
        @endif
        <p><a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="text-sm underline">{{ __('commerce::review.back') }}</a></p>
    </article>

    @if ($others->isNotEmpty())
        <section data-boxed aria-labelledby="other-shops" class="mt-4 space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="other-shops" class="text-lg font-semibold">{{ __('commerce::pickup.others') }}</h2>
            <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::pickup.others_hint') }}</p>
            <ul class="space-y-2 text-sm">
                @foreach ($others as $o)
                    @php($oAddress = app()->getLocale() === 'bn' && filled($o['branch']?->address_bn) ? $o['branch']?->address_bn : $o['branch']?->address_en)
                    <li class="border-t border-(--color-border) pt-2">
                        <a href="{{ route('commerce.storefront.pickups', $o['shop']->public_id) }}" class="font-medium underline">{{ $o['shop']->name() }}</a>
                        @if (filled($oAddress))
                            <span class="block text-(--color-ink-muted)">{{ $oAddress }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
