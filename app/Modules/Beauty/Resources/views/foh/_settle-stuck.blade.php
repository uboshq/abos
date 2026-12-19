{{-- ⚠️ নিশ্চিত বিলে আটকে আছে — প্যাকেজ/ওয়ালেট কাটা হয়নি বা টিপের ভাউচার বসেনি, কারণসহ ([[BeautyCheckout::stuck()]]); "আবার চালাও" চাবির কারণে দুবার কাটে না --}}
@if (session('settle_error'))
    <p class="mb-3 text-sm text-(--color-danger)" role="alert" data-settle-error>{{ session('settle_error') }}</p>
@endif
@if (($stuck ?? []) !== [])
    <section data-boxed data-settle-stuck class="mb-3 rounded-(--radius-card) border border-(--color-danger) bg-(--color-surface-card) p-3 text-sm" role="alert">
        <b>{{ __('beauty::foh.settle.title') }}</b>
        <p class="text-2xs text-(--color-ink-muted)">{{ __('beauty::foh.settle.hint') }}</p>
        <ul class="mt-1 divide-y divide-(--color-border)">
            @foreach ($stuck as $bill)
                <li class="flex flex-wrap items-start justify-between gap-2 py-2" data-settle-bill="{{ $bill['invoice_id'] }}">
                    <div>
                        <span class="font-medium">{{ __('beauty::foh.settle.bill', ['no' => $bill['no']]) }}</span>
                        <ul>
                            @foreach ($bill['items'] as $item)
                                <li>{{ $item['what'] }} — {{ $item['reason'] }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @can('beauty.checkout')
                        <form method="POST" action="{{ route('beauty.checkout.settle', $bill['invoice_id']) }}">
                            @csrf
                            <x-ui.button type="submit" data-settle-retry>{{ __('beauty::foh.settle.retry') }}</x-ui.button>
                        </form>
                    @endcan
                </li>
            @endforeach
        </ul>
    </section>
@endif
