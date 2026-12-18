{{-- ⭐ D5ক (21 Dec 2026) — ক্রেতার ফেরত চাওয়া; ⓘ ঘর কেবল সীমার ভিতরে, পরিমাণ সার্ভার মেলায় ([[OnlineReturns::request()]]) --}}
@if (session('saved'))
    <p role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)">{{ session('saved') }}</p>
@endif

@foreach ($returnRows as $r)
    <p class="text-(--color-ink-muted)">RMA-{{ $r->id }} · {{ __('commerce::return.status.'.$r->status) }}@if ($r->answer) — {{ $r->answer }}@endif</p>
@endforeach

@if ($returnRoom !== [])
    @php($names = ($order->salesOrder?->lines ?? collect())->mapWithKeys(fn ($l) => [$l->product_id => $l->product?->name_en ?? '#'.$l->product_id]))
    <details id="return" class="border-t border-(--color-border) pt-3">
        <summary class="cursor-pointer font-medium">{{ __('commerce::return.ask_title') }}</summary>
        <form method="POST" action="{{ route('commerce.return.request', $order->pay_token) }}" class="mt-2 space-y-2">
            @csrf
            <x-ui.errors />
            {{-- ⭐ পুরো কিট ফেরত — উপাদানে ভাঙে, একই সীমা --}}
            @foreach (($returnKits ?? []) as $kitId => $kit)
                <x-ui.field name="kit[{{ $kitId }}]" error-key="kit.{{ $kitId }}" type="number" min="0" :max="$kit['max']" step="1" inputmode="numeric"
                            :label="__('commerce::return.whole_kit', ['name' => $kit['name'], 'max' => $kit['max']])" />
            @endforeach
            @foreach ($returnRoom as $productId => $max)
                <x-ui.field name="qty[{{ $productId }}]" error-key="qty.{{ $productId }}" type="number" min="0" :max="$max" step="1" inputmode="numeric"
                            :label="($names[$productId] ?? '#'.$productId).' · '.__('commerce::return.up_to', ['qty' => \App\Core\Support\Money::quantity($max, 4)])" />
            @endforeach
            <x-ui.field name="reason" :label="__('commerce::return.reason')" required maxlength="500" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::return.ask') }}</x-ui.button>
        </form>
    </details>
@endif
