{{-- ⭐ D5ক (21 Dec 2026) — অর্ডারের ফেরতের অনুরোধ; কর্মী ক্রেতার হয়ে চাইতে পারেন (একই সীমা, [[OnlineReturns::request()]]) --}}
@if ($returnRows->isNotEmpty() || $returnRoom !== [])
    <div class="space-y-2 border-t border-(--color-border) pt-3">
        <h3 class="text-sm font-semibold">{{ __('commerce::return.title') }}</h3>
        @foreach ($returnRows as $r)
            <p class="text-xs">
                <a href="{{ route('commerce.return.index', ['status' => $r->status]) }}" class="underline">RMA-{{ $r->id }}</a>
                · {{ __('commerce::return.status.'.$r->status) }} · {{ $r->reason }}
            </p>
        @endforeach
        @if ($returnRoom !== [] && (auth()->user()?->can('commerce.return.manage') ?? false))
            <form method="POST" action="{{ route('commerce.return.store', $order) }}" class="space-y-2">
                @csrf
                @foreach ($returnRoom as $productId => $max)
                    <x-ui.field name="qty[{{ $productId }}]" error-key="qty.{{ $productId }}" type="number" min="0" :max="$max" step="1"
                                :label="($so?->lines->firstWhere('product_id', $productId)?->product?->name_en ?? '#'.$productId).' · '.__('commerce::return.up_to', ['qty' => (float) $max])" />
                @endforeach
                <x-ui.field name="reason" :label="__('commerce::return.reason')" required maxlength="500" />
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::return.ask') }}</x-ui.button>
            </form>
        @endif
    </div>
@endif
