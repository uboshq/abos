{{--
    ⭐ OEE — [[MaintenanceController::oee()]] / [[Maintenance::oee()]]; প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬।
    ⓘ প্রতিটা কাজের জায়গা: পরিকল্পিত ঘড়ি (সার্ভিস বাদে), বিকল, চলা; লেখা আর আদর্শ মিনিট; ভালো আর নষ্ট; তারপর সময় × গতি × মান।
    ⓘ GET ফর্ম — কিছু লেখে না।
--}}
@php
    use App\Core\Support\DateFormat;

    $pct = fn (?string $v) => $v === null ? '—' : bcmul($v, '100', 1).'%';
    $hours = fn ($m) => bcdiv((string) $m, '60', 1);
    $qty = fn ($v) => rtrim(rtrim(bcadd((string) $v, '0', 4), '0'), '.');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.oee') }}</x-slot:title>

    <x-ui.page-header :title="__('production::menu.oee')" :subtitle="__('production::message.oee_lead')">
        <x-slot:actions>
        <x-ui.button tone="secondary" icon="settings" :href="route('production.maintenance.index')">{{ __('production::menu.maintenance') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <form method="GET" action="{{ route('production.maintenance.oee') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field name="from" type="date" :label="__('production::field.from')" :value="$from->toDateString()" />
            <x-ui.field name="to" type="date" :label="__('production::field.to')" :value="$to->toDateString()" />
            <x-ui.button type="submit" tone="primary" icon="reports">{{ __('production::action.whatif_run') }}</x-ui.button>
        </form>
    </section>

    <section data-boxed class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-3 font-semibold">{{ DateFormat::format($from) }} – {{ DateFormat::format($to) }}</h2>
        @if ($rows === [])
            <p class="text-sm text-(--color-ink-muted)">{{ __('production::message.cap_no_centers') }}</p>
        @else
            <div role="table" aria-label="{{ __('production::menu.oee') }}" class="grid text-sm" style="grid-template-columns: minmax(10rem, 2fr) repeat(10, 5.5rem); min-width: 66rem">
                    <div role="row" class="contents">
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.work_center') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_planned_h') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_broken_h') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_logged_h') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_ideal_h') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_good') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_scrap') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_a') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_p') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.oee_q') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">OEE</div>
                    </div>
                    @foreach ($rows as $r)
                        <div role="row" class="contents" data-oee-row="{{ $r['center']->code }}" data-oee="{{ $r['oee'] === null ? '' : bcmul($r['oee'], '100', 1) }}"
                            data-oee-a="{{ $r['a'] === null ? '' : bcmul($r['a'], '100', 1) }}" data-oee-p="{{ $r['p'] === null ? '' : bcmul($r['p'], '100', 1) }}"
                            data-oee-q="{{ $r['q'] === null ? '' : bcmul($r['q'], '100', 1) }}">
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ $r['center']->code }} · {{ $r['center']->name() }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $hours($r['planned']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $hours($r['broken']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $hours($r['logged']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $hours($r['ideal']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $qty($r['good']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $qty($r['scrap']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $pct($r['a']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $pct($r['p']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $pct($r['q']) }}</div>
                            <div role="cell" class="num px-2 py-1 text-end font-semibold border-t border-(--color-border)">{{ $pct($r['oee']) }}</div>
                        </div>
                    @endforeach
            </div>
            <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('production::message.oee_note') }}</p>
        @endif
    </section>
</x-layouts.app>
