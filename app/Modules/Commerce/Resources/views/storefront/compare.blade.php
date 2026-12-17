{{-- ⭐ গ্যাপ ৯ — পণ্য পাশাপাশি তুলনা (ক্রেতার নিজের সেশনের তালিকা; দাম দোকানে যেমন দেখানো) --}}
@extends('commerce::storefront.layout')

@section('page')
    <section data-boxed aria-labelledby="compare-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 id="compare-h" class="font-semibold">{{ __('commerce::checkout.compare.title') }}</h2>
        @if (session('saved'))
            <p role="status" class="text-sm">{{ session('saved') }}</p>
        @endif
        @if ($lines === [])
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::checkout.compare.empty') }}</p>
        @else
            @php($bn = app()->getLocale() === 'bn')
            @php($has = fn (string $field) => collect($lines)->contains(fn ($l) => filled($l['product']->{$field})))
            <div class="overflow-x-auto">
                <table class="ui-grid text-sm">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">{{ __('commerce::checkout.compare.what') }}</span></th>
                            @foreach ($lines as $l)
                                @php($p = $l['product'])
                                <th scope="col">
                                    @if (isset($pages[$p->id]))
                                        <a href="{{ route('commerce.storefront.product', [$shop->public_id, $pages[$p->id]]) }}" class="underline">{{ $bn && filled($p->name_bn) ? $p->name_bn : $p->name_en }}</a>
                                    @else
                                        {{ $bn && filled($p->name_bn) ? $p->name_bn : $p->name_en }}
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row">{{ __('commerce::checkout.compare.price') }}</th>
                            @foreach ($lines as $l)
                                <td class="tabular-nums">{{ $shop->currency }} {{ \App\Core\Support\Money::format($l['price'], 2) }}@if ($shop->showsVatInside()) <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::checkout.vat_tag') }}</span>@endif</td>
                            @endforeach
                        </tr>
                        <tr>
                            <th scope="row">{{ __('commerce::checkout.compare.state') }}</th>
                            @foreach ($lines as $l)
                                <td>{{ $l['state']->value === 'sold_out' ? __('commerce::checkout.sold_out') : ($l['state']->value === 'low' ? __('commerce::checkout.low') : __('commerce::checkout.compare.in_stock')) }}</td>
                            @endforeach
                        </tr>
                        @if (collect($brands)->filter()->isNotEmpty())
                            <tr>
                                <th scope="row">{{ __('commerce::checkout.find.brand') }}</th>
                                @foreach ($lines as $l)
                                    <td>{{ $brands[$l['product']->id] ?? '—' }}</td>
                                @endforeach
                            </tr>
                        @endif
                        @if (collect($lines)->contains(fn ($l) => $l['product']->categoryRow !== null || filled($l['product']->category)))
                            <tr>
                                <th scope="row">{{ __('commerce::checkout.compare.category') }}</th>
                                @foreach ($lines as $l)
                                    <td>{{ $l['product']->categoryRow?->name_en ?? ($l['product']->category ?: '—') }}</td>
                                @endforeach
                            </tr>
                        @endif
                        @foreach (['variant_label', 'generic_name', 'strength', 'pack_size'] as $field)
                            @if ($has($field))
                                <tr>
                                    <th scope="row">{{ __('commerce::checkout.compare.'.$field) }}</th>
                                    @foreach ($lines as $l)
                                        <td>{{ filled($l['product']->{$field}) ? $l['product']->{$field} : '—' }}</td>
                                    @endforeach
                                </tr>
                            @endif
                        @endforeach
                        <tr>
                            <th scope="row">{{ __('commerce::checkout.compare.rating') }}</th>
                            @foreach ($lines as $l)
                                <td>{{ isset($ratings[$l['product']->id]) ? __('commerce::review.line', ['avg' => number_format($ratings[$l['product']->id]['avg'], 1), 'n' => $ratings[$l['product']->id]['count']]) : '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <th scope="row"><span class="sr-only">{{ __('commerce::checkout.compare.remove') }}</span></th>
                            @foreach ($lines as $l)
                                <td>
                                    <form method="POST" action="{{ route('commerce.storefront.compare.toggle', [$shop->public_id, $l['product']->id]) }}">
                                        @csrf
                                        <button type="submit" class="text-xs underline">{{ __('commerce::checkout.compare.remove') }}</button>
                                    </form>
                                </td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
        <p><a href="{{ route('commerce.storefront.show', $shop->public_id) }}" class="text-sm underline">{{ __('commerce::review.back') }}</a></p>
    </section>
@endsection
