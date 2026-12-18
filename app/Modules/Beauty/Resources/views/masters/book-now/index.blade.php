{{-- Beauty digital (D6) — "Book Now" links for Facebook / Instagram / Google / WhatsApp / QR and the website widget line ([[BookNowController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::online.title') }}</x-slot:title>

    <div class="space-y-4">
        <p class="text-sm text-(--color-ink-muted)">{{ __('beauty::online.intro') }}</p>

        @forelse ($brands as $brand)
            <section data-boxed data-book-now="{{ $brand->booking_slug }}" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                <h2 class="text-base font-semibold">{{ $brand->name_en }}</h2>

                <div class="grid gap-2">
                    @foreach ($links[$brand->id] as $src => $url)
                        <label class="grid gap-1 sm:grid-cols-[10rem_1fr] sm:items-center">
                            <span>{{ __('beauty::online.source.'.$src) }}</span>
                            <input type="text" readonly value="{{ $url }}" data-book-now-link="{{ $src }}"
                                class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-sunken) px-2 py-1.5 font-mono text-xs">
                        </label>
                    @endforeach
                </div>

                <label class="grid gap-1">
                    <span class="font-medium">{{ __('beauty::online.widget') }}</span>
                    <textarea readonly rows="2" data-widget-snippet
                        class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-sunken) px-2 py-1.5 font-mono text-xs">{{ $snippets[$brand->id] }}</textarea>
                    <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::online.widget_note') }}</span>
                </label>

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
            <p class="text-sm text-(--color-ink-muted)" data-no-brand>{{ __('beauty::online.no_brand') }}</p>
        @endforelse
    </div>
</x-layouts.app>
