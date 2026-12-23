{{--
    ⭐ মেঝের পর্দা — কাজের জায়গা বাছা (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ১, ২৩ ডিসেম্বর ২০২৬; [[ShopFloorController::index()]])।
    ⓘ ট্যাবলেট/ফোনে আঙুলে চাপার মতো বড় টালি; প্রতিটায় এখন কটা ঘড়ি চলছে। বাইরের কারিগর আর বন্ধ জায়গা এখানে নেই।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.floor') }}</x-slot:title>

    <x-ui.page-header :title="__('production::menu.floor')" :subtitle="__('production::message.floor_lead')" />

    @if ($centers->isEmpty())
        <p class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-sm text-(--color-ink-muted)" data-floor-empty>
            {{ __('production::message.floor_no_centers') }}
        </p>
    @else
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-floor-centers>
            @foreach ($centers as $center)
                @php($n = (int) ($running[$center->id] ?? 0))
                <a href="{{ route('production.floor.show', $center) }}" data-floor-center="{{ $center->code }}"
                   class="flex min-h-24 flex-col justify-center rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-5 hover:border-(--color-link) focus-visible:outline-2">
                    <span class="text-lg font-semibold">{{ $center->code }} · {{ $center->name() }}</span>
                    <span class="mt-1 text-sm text-(--color-ink-muted)">{{ __('production::field.wc_kind_'.$center->kind) }}</span>
                    <span class="mt-2 text-sm {{ $n > 0 ? 'font-semibold text-(--color-badge-success-ink)' : 'text-(--color-ink-muted)' }}">
                        {{ trans_choice('production::message.floor_running_count', $n, ['count' => $n]) }}
                    </span>
                </a>
            @endforeach
        </div>
        <x-ui.pager :rows="$centers" />
        <x-ui.list-totals :rows="$centers" />
    @endif
</x-layouts.app>
