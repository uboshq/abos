{{--
    ⭐ পণ্য মেলানো — নমুনা v5 পর্দা ২৪ (৫ ডিসেম্বর ২০২৬)।
    ⓘ মাথা (শিরোনাম + ⓘ + ট্যাব + "তালিকা আবার আনুন"), তিন টাইল (নিজে মিলেছে · হাতে · মেলেনি), সারণি, নিচে "মিলেছে m / t" + "রাখুন"।
    ⓘ মেলেনি আর হাতে বসানো সারিতে ঘর খোলা; কোড-এক সারিতে কেবল লেখা।
--}}
@php
    use App\Modules\Purchase\Http\Controllers\CompanyLinkController;

    $tiles = [
        ['same_code', $counts['same_code'], 'var(--color-badge-success-ink)'],
        ['by_hand', $counts['by_hand'], 'var(--color-brand-500)'],
        ['unmatched', $counts['unmatched'], 'var(--color-badge-danger-ink)'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('purchase::company_link.products_title') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="flex items-center gap-2 text-xl font-bold text-(--color-page-title,var(--color-ink))">
                {{ __('purchase::company_link.products_title') }}
                <x-ui.page-info :text="__('purchase::company_link.products_info')" />
            </h1>
            @include('purchase::company_link._tabs', ['tabs' => CompanyLinkController::PRODUCT_TABS, 'route' => 'purchase.company_link.products',
                'label' => __('purchase::company_link.products_title'), 'names' => __('purchase::company_link.product_tab')])
            <form method="POST" action="{{ route('purchase.company_link.products.refresh', $link) }}" class="ms-auto">
                @csrf
                <x-ui.button type="submit" tone="secondary">{{ __('purchase::company_link.refresh_products') }}</x-ui.button>
            </form>
        </div>

        @include('purchase::company_link._flash')

        <div class="grid gap-3 sm:grid-cols-3">
            @foreach ($tiles as [$key, $n, $colour])
                {{-- ⛔ রঙিন পাশের দাগ নয় (মালিক, ২ ডিসেম্বর) — রং কেবল সংখ্যায় আর ছোট বিন্দুতে --}}
                <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
                    <p class="text-2xl font-bold tabular-nums" style="color: {{ $colour }}">{{ $n }}</p>
                    <p class="flex items-center gap-2 text-sm text-(--color-ink-muted)">
                        <span aria-hidden="true" class="size-2 flex-none rounded-full" style="background: {{ $colour }}"></span>
                        {{ __('purchase::company_link.tile.'.$key) }}
                    </p>
                </div>
            @endforeach
        </div>

        <form method="POST" action="{{ route('purchase.company_link.products.save', ['link' => $link->id, 'tab' => $tab]) }}" class="space-y-4">
            @csrf
            @method('PUT')

            <div data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <table class="w-full text-sm">
                    <thead class="bg-(--color-surface-muted) text-xs text-(--color-ink-muted)">
                        <tr>
                            @foreach (['my_code', 'my_product', 'their_code', 'their_product', 'how'] as $c)
                                <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.col.'.$c) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $r)
                            @php
                                $p = $r['product'];
                                $m = $r['map'];
                                $how = $m?->how ?? 'none';
                            @endphp
                            <tr class="border-t border-(--color-border) hover:bg-(--color-surface-hover)">
                                <td class="px-3 py-2 tabular-nums">{{ $p->code }}</td>
                                <td class="px-3 py-2">{{ $p->name_bn ?: $p->name_en }}</td>
                                <td class="px-3 py-2">
                                    @if ($how === 'same_code')
                                        <span class="tabular-nums">{{ $m->remote_code }}</span>
                                    @else
                                        <input type="text" name="codes[{{ $p->id }}]" value="{{ old('codes.'.$p->id, $m?->remote_code) }}" maxlength="64"
                                               spellcheck="false" autocomplete="off" placeholder="{{ __('purchase::company_link.code_placeholder') }}"
                                               aria-label="{{ __('purchase::company_link.code_for', ['code' => $p->code]) }}"
                                               class="h-9 w-44 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 tabular-nums">
                                    @endif
                                </td>
                                <td class="px-3 py-2">{{ $m?->remote_name ?? '—' }}</td>
                                <td class="px-3 py-2">
                                    <x-ui.badge :tone="match ($how) { 'same_code' => 'success', 'by_hand' => 'info', default => 'danger' }">{{ __('purchase::company_link.how.'.$how) }}</x-ui.badge>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-(--color-ink-muted)">{{ __('purchase::company_link.no_products') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div data-boxed class="flex items-center justify-between gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
                <div>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('purchase::company_link.matched_total') }}</p>
                    <p class="text-2xl font-bold tabular-nums">{{ $counts['all'] - $counts['unmatched'] }} / {{ $counts['all'] }}</p>
                </div>
                <x-ui.button type="submit" tone="primary">{{ __('purchase::company_link.save') }}</x-ui.button>
            </div>
        </form>
    </div>
</x-layouts.app>
