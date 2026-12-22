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
        <x-ui.button tone="secondary" icon="settings" :href="route('production.maintenance.index')">{{ __('production::menu.maintenance') }}</x-ui.button>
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
            <table class="min-w-full border-collapse text-sm">
                <caption class="sr-only">{{ __('production::menu.oee') }}</caption>
                <thead class="text-2xs uppercase text-(--color-ink-muted)">
                    <tr>
                        <th scope="col" class="px-2 py-1 text-start">{{ __('production::field.work_center') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_planned_h') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_broken_h') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_logged_h') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_ideal_h') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_good') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_scrap') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_a') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_p') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">{{ __('production::field.oee_q') }}</th>
                        <th scope="col" class="px-2 py-1 text-end">OEE</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr class="border-t border-(--color-border)" data-oee-row="{{ $r['center']->code }}" data-oee="{{ $r['oee'] === null ? '' : bcmul($r['oee'], '100', 1) }}"
                            data-oee-a="{{ $r['a'] === null ? '' : bcmul($r['a'], '100', 1) }}" data-oee-p="{{ $r['p'] === null ? '' : bcmul($r['p'], '100', 1) }}"
                            data-oee-q="{{ $r['q'] === null ? '' : bcmul($r['q'], '100', 1) }}">
                            <td class="px-2 py-1">{{ $r['center']->code }} · {{ $r['center']->name() }}</td>
                            <td class="num px-2 py-1 text-end">{{ $hours($r['planned']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $hours($r['broken']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $hours($r['logged']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $hours($r['ideal']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $qty($r['good']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $qty($r['scrap']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $pct($r['a']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $pct($r['p']) }}</td>
                            <td class="num px-2 py-1 text-end">{{ $pct($r['q']) }}</td>
                            <td class="num px-2 py-1 text-end font-semibold">{{ $pct($r['oee']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('production::message.oee_note') }}</p>
        @endif
    </section>
</x-layouts.app>
