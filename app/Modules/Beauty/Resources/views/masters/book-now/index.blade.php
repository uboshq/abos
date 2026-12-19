{{-- Beauty digital (D6) — "Book Now" links for Facebook / Instagram / Google / WhatsApp / QR and the website widget line ([[BookNowController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::online.title') }}</x-slot:title>
    <x-slot:header>
        <x-ui.page-header :title="__('beauty::online.title')" :subtitle="__('beauty::online.intro')" />
    </x-slot:header>

    <div class="space-y-4">

        @forelse ($brands as $brand)
            <section data-boxed data-book-now="{{ $brand->booking_slug }}" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                <h2 class="text-base font-semibold">{{ $brand->name_en }}</h2>

                <div class="grid gap-2">
                    @foreach ($links[$brand->id] as $src => $url)
                        <x-ui.field :name="'link_'.$src" :id="'book-now-'.$brand->id.'-'.$src" :label="__('beauty::online.source.'.$src)" :value="$url" readonly
                            :data-book-now-link="$src" class="font-mono text-xs" />
                    @endforeach
                </div>

                <div class="grid gap-1">
                    <label for="widget-{{ $brand->id }}" class="font-medium">{{ __('beauty::online.widget') }}</label>
                    <textarea id="widget-{{ $brand->id }}" readonly rows="2" data-widget-snippet aria-describedby="widget-{{ $brand->id }}-hint"
                        class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-sunken) px-2 py-1.5 font-mono text-xs">{{ $snippets[$brand->id] }}</textarea>
                    <p id="widget-{{ $brand->id }}-hint" class="text-xs text-(--color-ink-muted)">{{ __('beauty::online.widget_note') }}</p>
                </div>

                <div>
                    <h3 class="font-medium">{{ __('beauty::online.last_days') }}</h3>
                    @if ($counts[$brand->id] === [])
                        <p class="text-(--color-ink-muted)">{{ __('beauty::online.none_yet') }}</p>
                    @else
                        <ul class="flex flex-wrap gap-x-5 gap-y-1">
                            @foreach ($counts[$brand->id] as $src => $n)
                                <li data-book-now-count="{{ $src }}">{{ __('beauty::online.source.'.$src) }}: <span class="tabular-nums font-semibold">{{ $n }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        @empty
            <p class="text-sm text-(--color-ink-muted)" data-no-brand>{{ __('beauty::online.no_brand') }}
                @can('beauty.settings') <a class="text-(--color-link) hover:underline" href="{{ route('beauty.brand.create') }}">{{ __('beauty::master.brands.new') }}</a> @endcan</p>
        @endforelse
    </div>
</x-layouts.app>
