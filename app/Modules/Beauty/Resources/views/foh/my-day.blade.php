{{-- ⭐ বিউটি — কর্মীর ফোন "আমার দিন" ([[MyDayController]]); কেবল নিজের বুকিং আর নিজের টিপ --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::foh.my_day.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::foh.my_day.title').($me ? ' · '.$me->display_name : '')" :subtitle="__('beauty::foh.my_day.hint')" />

    @if ($me === null)
        <p data-not-a-professional class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">{{ __('beauty::foh.my_day.not_linked') }}</p>
    @else
    @error('state') <p class="mb-3 text-sm text-(--color-danger)">{{ $message }}</p> @enderror

    <section data-boxed data-my-day class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($rows as $r)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-my-booking="{{ $r['booking']?->id }}">
                    <span><b class="tabular-nums">{{ $r['at']->format('H:i') }}</b> {{ $r['customer'] ?? '—' }} · {{ $r['service'] }}</span>
                    <span class="flex items-center gap-1">
                        <x-ui.badge>{{ __('beauty::foh.today.state_is.'.$r['booking']?->state) }}</x-ui.badge>
                        @if ($r['booking']?->state === 'arrived')
                            <form method="POST" action="{{ route('beauty.my_day.start', $r['booking']->id) }}">
                                @csrf <x-ui.button type="submit">{{ __('beauty::foh.today.start') }}</x-ui.button>
                            </form>
                        @endif
                    </span>
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::foh.my_day.empty') }}</li>
            @endforelse
        </ul>
    </section>

    <section data-boxed data-my-tips class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <span>{{ __('beauty::foh.my_day.tips') }}</span> <b class="tabular-nums">৳{{ \App\Core\Support\Money::format($tips) }}</b>
    </section>

    <section data-boxed data-my-commission class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::foh.my_day.month') }}</h2>
        <p><span>{{ __('beauty::foh.my_day.commission') }}</span> <b class="tabular-nums" data-my-commission-amount>৳{{ \App\Core\Support\Money::format($month['commission']) }}</b></p>
        <p><span>{{ __('beauty::foh.my_day.pool_tips') }}</span> <b class="tabular-nums" data-my-pool-tips>৳{{ \App\Core\Support\Money::format($month['tips']) }}</b></p>
    </section>
    @endif
</x-layouts.app>
